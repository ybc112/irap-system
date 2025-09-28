<?php
session_start();
require_once '../config/database.php';

// 检查登录状态
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$message = '';
$error = '';

// 获取当前查看的问卷ID
$questionnaire_id = intval($_GET['questionnaire_id'] ?? 0);

// 处理AJAX请求
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'export_questionnaire_data':
            $questionnaire_id = intval($_POST['questionnaire_id'] ?? 0);
            
            try {
                $export_data = exportQuestionnaireData($db, $questionnaire_id);
                echo json_encode(['success' => true, 'data' => $export_data]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '导出失败: ' . $e->getMessage()]);
            }
            exit;
    }
}

/**
 * 获取所有问卷的统计信息
 */
function getQuestionnairesStats($db) {
    // 先获取所有问卷的基本信息
    $sql = "
        SELECT 
            q.id,
            q.name,
            q.description,
            q.value_type_id,
            vt.name as value_type_name,
            q.stage_number,
            q.stage_type,
            q.task_type,
            q.total_questions,
            q.status,
            q.created_at
        FROM questionnaires q
        LEFT JOIN value_types vt ON q.value_type_id = vt.id
        WHERE q.status = 2
        ORDER BY q.created_at DESC
    ";
    
    $stmt = $db->query($sql);
    $questionnaires = $stmt->fetchAll();
    
    // 为每个问卷计算统计数据
    foreach ($questionnaires as &$questionnaire) {
        // 查找匹配的测试会话
        $session_sql = "
            SELECT 
                COUNT(DISTINCT ts.user_id) as participant_count,
                COUNT(ts.id) as completed_sessions,
                AVG(CASE WHEN tr.is_correct = 1 THEN 1 ELSE 0 END) * 100 as avg_accuracy,
                AVG(tr.reaction_time) as avg_reaction_time
            FROM test_sessions ts
            LEFT JOIN test_records tr ON ts.id = tr.session_id
            WHERE ts.value_type_id = ? 
                AND ts.stage_number = ? 
                AND ts.session_type = ? 
                AND ts.task_type = ? 
                AND ts.status = 'completed'
        ";
        
        $session_stmt = $db->prepare($session_sql);
        $session_stmt->execute([
            $questionnaire['value_type_id'],
            $questionnaire['stage_number'],
            $questionnaire['stage_type'],
            $questionnaire['task_type']
        ]);
        
        $stats = $session_stmt->fetch();
        
        // 合并统计数据
        $questionnaire['participant_count'] = $stats['participant_count'] ?? 0;
        $questionnaire['completed_sessions'] = $stats['completed_sessions'] ?? 0;
        $questionnaire['avg_accuracy'] = $stats['avg_accuracy'] ?? 0;
        $questionnaire['avg_reaction_time'] = $stats['avg_reaction_time'] ?? 0;
    }
    
    return $questionnaires;
}

/**
 * 获取特定问卷的详细数据
 */
function getQuestionnaireDetails($db, $questionnaire_id) {
    // 获取问卷基本信息
    $stmt = $db->prepare("
        SELECT q.*, vt.name as value_type_name
        FROM questionnaires q
        LEFT JOIN value_types vt ON q.value_type_id = vt.id
        WHERE q.id = ?
    ");
    $stmt->execute([$questionnaire_id]);
    $questionnaire = $stmt->fetch();
    
    if (!$questionnaire) {
        return null;
    }
    
    // 获取该问卷对应的所有测试会话
    $stmt = $db->prepare("
        SELECT ts.*, u.name as user_name, u.student_id
        FROM test_sessions ts
        LEFT JOIN users u ON ts.user_id = u.id
        WHERE ts.value_type_id = ? 
            AND ts.stage_number = ? 
            AND ts.session_type = ? 
            AND ts.task_type = ? 
            AND ts.status = 'completed'
        ORDER BY u.name
    ");
    $stmt->execute([
        $questionnaire['value_type_id'], 
        $questionnaire['stage_number'], 
        $questionnaire['stage_type'], 
        $questionnaire['task_type']
    ]);
    $sessions = $stmt->fetchAll();
    
    $students_data = [];
    
    foreach ($sessions as $session) {
        // 获取该会话的测试记录
        $records_stmt = $db->prepare("
            SELECT tr.*
            FROM test_records tr
            WHERE tr.session_id = ?
            ORDER BY tr.trial_number
        ");
        $records_stmt->execute([$session['id']]);
        $records = $records_stmt->fetchAll();
        
        // 计算统计数据
        $statistics = calculateStatistics($records);
        
        $students_data[] = [
            'session' => $session,
            'records' => $records,
            'statistics' => $statistics
        ];
    }
    
    return [
        'questionnaire' => $questionnaire,
        'students_data' => $students_data
    ];
}

/**
 * 计算统计数据
 */
function calculateStatistics($records) {
    $total_trials = count($records);
    $correct_trials = 0;
    $reaction_times = [];
    $error_trials = 0;
    
    foreach ($records as $record) {
        if ($record['is_correct']) {
            $correct_trials++;
            // 只统计正确反应的时间
            if ($record['reaction_time'] !== null && $record['reaction_time'] >= 300 && $record['reaction_time'] <= 3000) {
                $reaction_times[] = $record['reaction_time'];
            }
        } else {
            $error_trials++;
        }
    }
    
    $accuracy = $total_trials > 0 ? round(($correct_trials / $total_trials) * 100, 2) : 0;
    $avg_reaction_time = !empty($reaction_times) ? round(array_sum($reaction_times) / count($reaction_times), 2) : 0;
    $median_reaction_time = !empty($reaction_times) ? calculateMedian($reaction_times) : 0;
    $std_reaction_time = !empty($reaction_times) ? calculateStandardDeviation($reaction_times) : 0;
    
    return [
        'total_trials' => $total_trials,
        'correct_trials' => $correct_trials,
        'error_trials' => $error_trials,
        'accuracy' => $accuracy,
        'avg_reaction_time' => $avg_reaction_time,
        'median_reaction_time' => $median_reaction_time,
        'std_reaction_time' => $std_reaction_time,
        'valid_reaction_count' => count($reaction_times),
        'min_reaction_time' => !empty($reaction_times) ? min($reaction_times) : 0,
        'max_reaction_time' => !empty($reaction_times) ? max($reaction_times) : 0
    ];
}

/**
 * 计算中位数
 */
function calculateMedian($numbers) {
    sort($numbers);
    $count = count($numbers);
    $middle = floor($count / 2);
    
    if ($count % 2 == 0) {
        return ($numbers[$middle - 1] + $numbers[$middle]) / 2;
    } else {
        return $numbers[$middle];
    }
}

/**
 * 计算标准差
 */
function calculateStandardDeviation($numbers) {
    $mean = array_sum($numbers) / count($numbers);
    $sum_squares = 0;
    
    foreach ($numbers as $number) {
        $sum_squares += pow($number - $mean, 2);
    }
    
    return round(sqrt($sum_squares / count($numbers)), 2);
}

/**
 * 导出问卷数据
 */
function exportQuestionnaireData($db, $questionnaire_id) {
    $details = getQuestionnaireDetails($db, $questionnaire_id);
    
    if (!$details) {
        throw new Exception('问卷不存在');
    }
    
    $questionnaire = $details['questionnaire'];
    $students_data = $details['students_data'];
    
    $export_rows = [];
    $export_rows[] = [
        '问卷名称', '学生姓名', '学号', '价值观类型', '阶段编号', '阶段类型', '任务类型',
        '总试次', '正确试次', '错误试次', '正确率(%)', 
        '平均反应时间(ms)', '中位数反应时间(ms)', '反应时间标准差', 
        '最小反应时间(ms)', '最大反应时间(ms)', '有效反应时间数量',
        '测试开始时间', '测试结束时间'
    ];
    
    foreach ($students_data as $item) {
        $session = $item['session'];
        $stats = $item['statistics'];
        
        $export_rows[] = [
            $questionnaire['name'],
            $session['user_name'],
            $session['student_id'],
            $questionnaire['value_type_name'],
            $questionnaire['stage_number'],
            $questionnaire['stage_type'] === 'practice' ? '练习' : '正式',
            $questionnaire['task_type'] === 'consistent' ? '一致' : '不一致',
            $stats['total_trials'],
            $stats['correct_trials'],
            $stats['error_trials'],
            $stats['accuracy'],
            $stats['avg_reaction_time'],
            $stats['median_reaction_time'],
            $stats['std_reaction_time'],
            $stats['min_reaction_time'],
            $stats['max_reaction_time'],
            $stats['valid_reaction_count'],
            $session['start_time'],
            $session['end_time']
        ];
    }
    
    return $export_rows;
}

// 根据是否有questionnaire_id参数决定显示内容
if ($questionnaire_id > 0) {
    // 显示特定问卷的详细数据
    $questionnaire_details = getQuestionnaireDetails($db, $questionnaire_id);
    if (!$questionnaire_details) {
        $error = '问卷不存在或无权访问';
        $questionnaire_id = 0;
    }
} else {
    // 显示所有问卷的列表
    $questionnaires_stats = getQuestionnairesStats($db);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>数据分析 - IRAP管理后台</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Microsoft YaHei', Arial, sans-serif;
            background: linear-gradient(135deg, #f0f8f0 0%, #e8f5e8 100%);
            min-height: 100vh;
            line-height: 1.6;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }
        
        .header h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .header p {
            color: #666;
            font-size: 16px;
            margin-bottom: 15px;
        }
        
        .questionnaire-meta {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .meta-item {
            background: #f8f9fa;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 14px;
            color: #495057;
        }
        
        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: #2c5530;
            margin-bottom: 8px;
        }
        
        .stat-label {
            color: #666;
            font-size: 14px;
        }
        
        .data-panel {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .data-header {
            background: #f8f9fa;
            padding: 20px 30px;
            border-bottom: 1px solid #e9ecef;
        }
        
        .data-header h2 {
            color: #333;
            margin-bottom: 5px;
        }
        
        .data-content {
            padding: 30px;
        }
        
        /* 问卷列表样式 */
        .questionnaires-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 20px;
        }
        
        .questionnaire-card {
            border: 1px solid #e9ecef;
            border-radius: 12px;
            overflow: hidden;
            cursor: pointer;
            transition: all 0.3s ease;
            background: white;
        }
        
        .questionnaire-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .card-header {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-header h3 {
            margin: 0;
            font-size: 18px;
        }
        
        .stage-badge {
            background: rgba(255,255,255,0.2);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
        }
        
        .card-body {
            padding: 20px;
        }
        
        .description {
            color: #666;
            margin-bottom: 15px;
            font-size: 14px;
        }
        
        .meta-info {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .meta-info .meta-item {
            display: flex;
            justify-content: space-between;
        }
        
        .meta-info .label {
            color: #666;
            font-size: 14px;
        }
        
        .meta-info .value {
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }
        
        .card-stats {
            background: #f8f9fa;
            padding: 15px 20px;
            display: flex;
            justify-content: space-around;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-number {
            font-size: 20px;
            font-weight: bold;
            color: #2c5530;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 12px;
            color: #666;
        }
        
        /* 学生数据表格样式 */
        .students-table {
            overflow-x: auto;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        .table th,
        .table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e9ecef;
        }
        
        .table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }
        
        .table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .accuracy-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .accuracy-badge.high {
            background: #d4edda;
            color: #155724;
        }
        
        .accuracy-badge.medium {
            background: #fff3cd;
            color: #856404;
        }
        
        .accuracy-badge.low {
            background: #f8d7da;
            color: #721c24;
        }
        
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(44, 85, 48, 0.4);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.4);
        }
        
        .message {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            animation: slideIn 0.3s ease;
        }
        
        .message.success {
            background: #28a745;
        }
        
        .message.error {
            background: #dc3545;
        }
        
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        @media (max-width: 768px) {
            .questionnaires-grid {
                grid-template-columns: 1fr;
            }
            
            .header-content {
                flex-direction: column;
                gap: 20px;
            }
            
            .header-actions {
                align-self: stretch;
            }
            
            .students-table {
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
    <!-- 统一导航栏 -->
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container">
        <?php if ($questionnaire_id > 0 && $questionnaire_details): ?>
            <!-- 问卷详情页面 -->
            <?php 
                $questionnaire = $questionnaire_details['questionnaire'];
                $students_data = $questionnaire_details['students_data'];
            ?>
            
            <div class="header">
                <div class="header-content">
                    <div>
                        <h1>📊 <?php echo htmlspecialchars($questionnaire['name']); ?></h1>
                        <p><?php echo htmlspecialchars($questionnaire['description']); ?></p>
                        <div class="questionnaire-meta">
                            <span class="meta-item">价值观：<?php echo htmlspecialchars($questionnaire['value_type_name']); ?></span>
                            <span class="meta-item">阶段：<?php echo $questionnaire['stage_number']; ?></span>
                            <span class="meta-item">类型：<?php echo $questionnaire['stage_type'] === 'practice' ? '练习' : '正式'; ?></span>
                            <span class="meta-item">任务：<?php echo $questionnaire['task_type'] === 'consistent' ? '一致' : '不一致'; ?></span>
                        </div>
                    </div>
                    <div class="header-actions">
                        <a href="data_analysis.php" class="btn btn-secondary">← 返回问卷列表</a>
                        <button class="btn btn-success" onclick="exportQuestionnaireData(<?php echo $questionnaire_id; ?>)">📥 导出数据</button>
                    </div>
                </div>
            </div>
            
            <div class="stats-overview">
                <?php
                    $total_participants = count($students_data);
                    $total_accuracy = 0;
                    $total_avg_time = 0;
                    $completed_count = 0;
                    
                    foreach ($students_data as $data) {
                        if ($data['statistics']['total_trials'] > 0) {
                            $total_accuracy += $data['statistics']['accuracy'];
                            $total_avg_time += $data['statistics']['avg_reaction_time'];
                            $completed_count++;
                        }
                    }
                    
                    $class_avg_accuracy = $completed_count > 0 ? round($total_accuracy / $completed_count, 1) : 0;
                    $class_avg_time = $completed_count > 0 ? round($total_avg_time / $completed_count, 0) : 0;
                ?>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $total_participants; ?></div>
                    <div class="stat-label">参与学生数</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $completed_count; ?></div>
                    <div class="stat-label">完成测试数</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $class_avg_accuracy; ?>%</div>
                    <div class="stat-label">班级平均正确率</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $class_avg_time; ?>ms</div>
                    <div class="stat-label">班级平均反应时间</div>
                </div>
            </div>
            
            <div class="data-panel">
                <div class="data-header">
                    <h2>学生答题详情</h2>
                    <p>显示所有参与该问卷测试的学生数据</p>
                </div>
                <div class="data-content">
                    <?php if (empty($students_data)): ?>
                        <div style="text-align: center; padding: 40px; color: #666;">
                            暂无学生参与此问卷测试
                        </div>
                    <?php else: ?>
                        <div class="students-table">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>学生姓名</th>
                                        <th>学号</th>
                                        <th>总试次</th>
                                        <th>正确试次</th>
                                        <th>正确率</th>
                                        <th>平均反应时间</th>
                                        <th>测试时间</th>
                                        <th>操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students_data as $data): ?>
                                        <?php 
                                            $session = $data['session'];
                                            $stats = $data['statistics'];
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($session['user_name']); ?></td>
                                            <td><?php echo htmlspecialchars($session['student_id']); ?></td>
                                            <td><?php echo $stats['total_trials']; ?></td>
                                            <td><?php echo $stats['correct_trials']; ?></td>
                                            <td>
                                                <span class="accuracy-badge <?php echo $stats['accuracy'] >= 80 ? 'high' : ($stats['accuracy'] >= 60 ? 'medium' : 'low'); ?>">
                                                    <?php echo $stats['accuracy']; ?>%
                                                </span>
                                            </td>
                                            <td><?php echo $stats['avg_reaction_time']; ?>ms</td>
                                            <td><?php echo date('Y-m-d H:i', strtotime($session['start_time'])); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-primary" onclick="viewStudentDetails(<?php echo $session['id']; ?>)">
                                                    查看详情
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
        <?php else: ?>
            <!-- 问卷列表页面 -->
            <div class="header">
                <h1>📊 IRAP测试数据分析</h1>
                <p>按问卷查看和分析学生的测试结果，点击具体问卷查看班级数据</p>
            </div>
            
            <?php if ($error): ?>
                <div class="message error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <div class="data-panel">
                <div class="data-header">
                    <h2>问卷列表</h2>
                    <p>显示所有已发布的问卷及其参与情况</p>
                </div>
                <div class="data-content">
                    <?php if (empty($questionnaires_stats)): ?>
                        <div style="text-align: center; padding: 40px; color: #666;">
                            暂无已发布的问卷
                        </div>
                    <?php else: ?>
                        <div class="questionnaires-grid">
                            <?php foreach ($questionnaires_stats as $q): ?>
                                <div class="questionnaire-card" onclick="viewQuestionnaire(<?php echo $q['id']; ?>)">
                                    <div class="card-header">
                                        <h3><?php echo htmlspecialchars($q['name']); ?></h3>
                                        <span class="stage-badge"><?php echo $q['stage_type'] === 'practice' ? '练习' : '正式'; ?></span>
                                    </div>
                                    <div class="card-body">
                                        <p class="description"><?php echo htmlspecialchars($q['description']); ?></p>
                                        <div class="meta-info">
                                            <div class="meta-item">
                                                <span class="label">价值观：</span>
                                                <span class="value"><?php echo htmlspecialchars($q['value_type_name']); ?></span>
                                            </div>
                                            <div class="meta-item">
                                                <span class="label">阶段：</span>
                                                <span class="value"><?php echo $q['stage_number']; ?></span>
                                            </div>
                                            <div class="meta-item">
                                                <span class="label">题目数：</span>
                                                <span class="value"><?php echo $q['total_questions']; ?></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-stats">
                                        <div class="stat-item">
                                            <div class="stat-number"><?php echo $q['participant_count'] ?? 0; ?></div>
                                            <div class="stat-label">参与人数</div>
                                        </div>
                                        <div class="stat-item">
                                            <div class="stat-number"><?php echo $q['completed_sessions'] ?? 0; ?></div>
                                            <div class="stat-label">完成次数</div>
                                        </div>
                                        <div class="stat-item">
                                            <div class="stat-number"><?php echo round($q['avg_accuracy'] ?? 0, 1); ?>%</div>
                                            <div class="stat-label">平均正确率</div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // 查看问卷详情
        function viewQuestionnaire(questionnaireId) {
            window.location.href = `data_analysis.php?questionnaire_id=${questionnaireId}`;
        }
        
        // 导出问卷数据
        function exportQuestionnaireData(questionnaireId) {
            fetch('data_analysis.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=export_questionnaire_data&questionnaire_id=${questionnaireId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    downloadCSV(data.data, `问卷数据_${questionnaireId}_${new Date().toISOString().split('T')[0]}.csv`);
                    showMessage('数据导出成功', 'success');
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('导出失败', 'error');
            });
        }
        
        // 查看学生详情
        function viewStudentDetails(sessionId) {
            // 这里可以实现查看学生详细答题记录的功能
            showMessage('学生详情功能开发中', 'success');
        }
        
        // 下载CSV文件
        function downloadCSV(data, filename) {
            const csvContent = data.map(row => 
                row.map(cell => `"${cell}"`).join(',')
            ).join('\n');
            
            const blob = new Blob(['\ufeff' + csvContent], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            
            link.setAttribute('href', url);
            link.setAttribute('download', filename);
            link.style.visibility = 'hidden';
            
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
        
        // 显示消息
        function showMessage(message, type) {
            const existingMessage = document.querySelector('.message');
            if (existingMessage) {
                existingMessage.remove();
            }
            
            const messageDiv = document.createElement('div');
            messageDiv.className = `message ${type}`;
            messageDiv.textContent = message;
            document.body.appendChild(messageDiv);
            
            setTimeout(() => {
                messageDiv.remove();
            }, 3000);
        }
    </script>
</body>
</html>