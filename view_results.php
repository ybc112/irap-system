<?php
session_start();
require_once 'config/database.php';

// 检查用户登录状态
if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];
$student_id = $_SESSION['student_id'];
$value_type_id = intval($_GET['value_type_id'] ?? 0);

if ($value_type_id <= 0) {
    header('Location: stage_manager.php');
    exit;
}

try {
    $db = Database::getInstance()->getConnection();
    
    // 获取价值观信息
    $stmt = $db->prepare("SELECT * FROM value_types WHERE id = ?");
    $stmt->execute([$value_type_id]);
    $value_type = $stmt->fetch();
    
    if (!$value_type) {
        header('Location: stage_manager.php');
        exit;
    }
    
    // 获取用户的测试结果
    $results = getUserTestResults($db, $user_id, $value_type_id);
    
} catch (Exception $e) {
    $error_message = '获取测试结果失败: ' . $e->getMessage();
}

/**
 * 获取用户测试结果
 */
function getUserTestResults($db, $user_id, $value_type_id) {
    // 获取测试会话
    $stmt = $db->prepare("
        SELECT ts.*, q.name as questionnaire_name, q.stage_type, q.task_type, q.stage_number
        FROM test_sessions ts
        JOIN questionnaires q ON ts.value_type_id = q.value_type_id AND ts.stage_number = q.stage_number
        WHERE ts.user_id = ? AND ts.value_type_id = ? AND ts.status = 'completed'
        ORDER BY q.stage_number
    ");
    $stmt->execute([$user_id, $value_type_id]);
    $sessions = $stmt->fetchAll();
    
    $results = [];
    
    foreach ($sessions as $session) {
        // 获取该会话的详细记录
        $stmt = $db->prepare("
            SELECT tr.*
            FROM test_records tr
            WHERE tr.session_id = ?
            ORDER BY tr.trial_number
        ");
        $stmt->execute([$session['id']]);
        $records = $stmt->fetchAll();
        
        // 计算统计数据
        $total_questions = count($records);
        $correct_answers = 0;
        $total_reaction_time = 0;
        $valid_reaction_times = [];
        
        foreach ($records as $record) {
            if ($record['is_correct']) {
                $correct_answers++;
            }
            
            // 只统计正确答案的反应时间
            if ($record['is_correct'] && $record['reaction_time'] >= 300 && $record['reaction_time'] <= 3000) {
                $valid_reaction_times[] = $record['reaction_time'];
                $total_reaction_time += $record['reaction_time'];
            }
        }
        
        $accuracy = $total_questions > 0 ? round(($correct_answers / $total_questions) * 100, 2) : 0;
        $avg_reaction_time = count($valid_reaction_times) > 0 ? round($total_reaction_time / count($valid_reaction_times), 2) : 0;
        
        $results[] = [
            'session' => $session,
            'records' => $records,
            'statistics' => [
                'total_questions' => $total_questions,
                'correct_answers' => $correct_answers,
                'accuracy' => $accuracy,
                'avg_reaction_time' => $avg_reaction_time,
                'valid_reaction_count' => count($valid_reaction_times)
            ]
        ];
    }
    
    return $results;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>测试结果 - <?php echo htmlspecialchars($value_type['name']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Microsoft YaHei', Arial, sans-serif;
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            min-height: 100vh;
            color: #333;
        }
        
        /* 顶部导航 */
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 15px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .navbar-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .navbar-brand {
            font-size: 20px;
            font-weight: bold;
            color: #4CAF50;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
            color: #333;
        }
        
        .back-btn {
            background: #6c757d;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            transition: background 0.3s;
        }
        
        .back-btn:hover {
            background: #5a6268;
        }
        
        /* 主要内容 */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .header-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            margin-bottom: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .header-section h1 {
            color: #333;
            margin-bottom: 15px;
            font-size: 32px;
        }
        
        .header-section p {
            color: #666;
            font-size: 16px;
        }
        
        .results-grid {
            display: grid;
            gap: 30px;
        }
        
        .stage-result-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        
        .stage-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e9ecef;
        }
        
        .stage-title {
            font-size: 20px;
            font-weight: bold;
            color: #333;
        }
        
        .stage-badges {
            display: flex;
            gap: 10px;
        }
        
        .stage-badge {
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .stage-practice {
            background: #fff3cd;
            color: #856404;
        }
        
        .stage-formal {
            background: #d4edda;
            color: #155724;
        }
        
        .task-consistent {
            background: #cce5ff;
            color: #004085;
        }
        
        .task-inconsistent {
            background: #ffe6cc;
            color: #8b4513;
        }
        
        .statistics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            border-left: 4px solid #4CAF50;
        }
        
        .stat-value {
            font-size: 28px;
            font-weight: bold;
            color: #4CAF50;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #6c757d;
            font-size: 14px;
        }
        
        .details-section {
            margin-top: 30px;
        }
        
        .details-toggle {
            background: #4CAF50;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            margin-bottom: 20px;
        }
        
        .details-content {
            display: none;
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
        }
        
        .details-content.show {
            display: block;
        }
        
        .question-item {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid #dee2e6;
        }
        
        .question-item.correct {
            border-left-color: #28a745;
        }
        
        .question-item.incorrect {
            border-left-color: #dc3545;
        }
        
        .question-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .question-number {
            font-weight: bold;
            color: #495057;
        }
        
        .question-result {
            font-size: 12px;
            padding: 4px 8px;
            border-radius: 4px;
        }
        
        .result-correct {
            background: #d4edda;
            color: #155724;
        }
        
        .result-incorrect {
            background: #f8d7da;
            color: #721c24;
        }
        
        .question-content {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            gap: 15px;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .word-item {
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 14px;
            text-align: center;
        }
        
        .target-word {
            background: #e7f3ff;
            color: #004085;
        }
        
        .background-word {
            background: #ffe6f3;
            color: #6f1a4a;
        }
        
        .attribute-word {
            background: #f0f8f0;
            color: #155724;
            grid-column: 1 / -1;
            margin-top: 10px;
        }
        
        .vs-text {
            font-weight: bold;
            color: #6c757d;
        }
        
        .question-meta {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: #6c757d;
        }
        
        .summary-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            margin-top: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        
        .summary-title {
            font-size: 24px;
            font-weight: bold;
            color: #333;
            margin-bottom: 20px;
            text-align: center;
        }
        
        .overall-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .overall-stat-card {
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            color: white;
            border-radius: 12px;
            padding: 25px;
            text-align: center;
        }
        
        .overall-stat-value {
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 8px;
        }
        
        .overall-stat-label {
            font-size: 14px;
            opacity: 0.9;
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="navbar-container">
            <div class="navbar-brand">📊 测试结果</div>
            <div class="user-info">
                <span><?php echo htmlspecialchars($user_name); ?></span>
                <span>学号：<?php echo htmlspecialchars($student_id); ?></span>
                <a href="stage_manager.php" class="back-btn">返回进度管理</a>
            </div>
        </div>
    </nav>
    
    <div class="container">
        <div class="header-section">
            <h1>📈 <?php echo htmlspecialchars($value_type['name']); ?></h1>
            <p>以下是您在该价值观测试中的详细结果和统计数据</p>
        </div>
        
        <?php if (isset($error_message)): ?>
            <div style="background: #f8d7da; color: #721c24; padding: 20px; border-radius: 12px; margin-bottom: 30px;">
                ❌ <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if (empty($results)): ?>
            <div style="background: #fff3cd; color: #856404; padding: 40px; border-radius: 20px; text-align: center;">
                ⚠️ 暂无测试结果数据
            </div>
        <?php else: ?>
            <div class="results-grid">
                <?php foreach ($results as $result): ?>
                    <div class="stage-result-card">
                        <div class="stage-header">
                            <div class="stage-title">
                                第<?php echo $result['session']['stage_number']; ?>阶段 - <?php echo htmlspecialchars($result['session']['questionnaire_name']); ?>
                            </div>
                            <div class="stage-badges">
                                <span class="stage-badge <?php echo $result['session']['stage_type'] === 'practice' ? 'stage-practice' : 'stage-formal'; ?>">
                                    <?php echo $result['session']['stage_type'] === 'practice' ? '练习阶段' : '正式测试'; ?>
                                </span>
                                <span class="stage-badge <?php echo $result['session']['task_type'] === 'consistent' ? 'task-consistent' : 'task-inconsistent'; ?>">
                                    <?php echo $result['session']['task_type'] === 'consistent' ? '一致任务' : '不一致任务'; ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="statistics-grid">
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $result['statistics']['total_questions']; ?></div>
                                <div class="stat-label">总题数</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $result['statistics']['correct_answers']; ?></div>
                                <div class="stat-label">正确题数</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $result['statistics']['accuracy']; ?>%</div>
                                <div class="stat-label">正确率</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $result['statistics']['avg_reaction_time']; ?>ms</div>
                                <div class="stat-label">平均反应时间</div>
                            </div>
                        </div>
                        
                        <div class="details-section">
                            <button class="details-toggle" onclick="toggleDetails(<?php echo $result['session']['id']; ?>)">
                                📋 查看详细答题记录
                            </button>
                            <div id="details_<?php echo $result['session']['id']; ?>" class="details-content">
                                <?php foreach ($result['records'] as $index => $record): ?>
                                    <div class="question-item <?php echo $record['is_correct'] ? 'correct' : 'incorrect'; ?>">
                                        <div class="question-header">
                                            <span class="question-number">第 <?php echo $index + 1; ?> 题</span>
                                            <span class="question-result <?php echo $record['is_correct'] ? 'result-correct' : 'result-incorrect'; ?>">
                                                <?php echo $record['is_correct'] ? '✅ 正确' : '❌ 错误'; ?>
                                            </span>
                                        </div>
                                        <div class="question-content">
                                            <div class="word-item target-word">🎯 <?php echo htmlspecialchars($record['target_word']); ?></div>
                                            <div class="vs-text">VS</div>
                                            <div class="word-item background-word">🏞️ <?php echo htmlspecialchars($record['background_word']); ?></div>
                                            <div class="word-item attribute-word">
                                                👍 <?php echo htmlspecialchars($record['attribute_word']); ?>
                                            </div>
                                        </div>
                                        <div class="question-meta">
                                            <span>正确答案: <?php 
                                                if ($record['correct_choice'] === 'true' || $record['correct_choice'] === 'similar') {
                                                    echo '正确';
                                                } else {
                                                    echo '错误';
                                                }
                                            ?></span>
                                            <span>您的答案: <?php 
                                                if ($record['user_choice'] === 'true' || $record['user_choice'] === 'similar') {
                                                    echo '正确';
                                                } else {
                                                    echo '错误';
                                                }
                                            ?></span>
                                            <span>反应时间: <?php echo $record['reaction_time']; ?>ms</span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <?php
            // 计算总体统计
            $total_questions = 0;
            $total_correct = 0;
            $total_reaction_time = 0;
            $valid_reaction_count = 0;
            
            foreach ($results as $result) {
                $total_questions += $result['statistics']['total_questions'];
                $total_correct += $result['statistics']['correct_answers'];
                $total_reaction_time += $result['statistics']['avg_reaction_time'] * $result['statistics']['valid_reaction_count'];
                $valid_reaction_count += $result['statistics']['valid_reaction_count'];
            }
            
            $overall_accuracy = $total_questions > 0 ? round(($total_correct / $total_questions) * 100, 2) : 0;
            $overall_avg_reaction_time = $valid_reaction_count > 0 ? round($total_reaction_time / $valid_reaction_count, 2) : 0;
            ?>
            
            <div class="summary-section">
                <h2 class="summary-title">📊 总体统计</h2>
                <div class="overall-stats">
                    <div class="overall-stat-card">
                        <div class="overall-stat-value"><?php echo count($results); ?></div>
                        <div class="overall-stat-label">已完成阶段</div>
                    </div>
                    <div class="overall-stat-card">
                        <div class="overall-stat-value"><?php echo $total_questions; ?></div>
                        <div class="overall-stat-label">总答题数</div>
                    </div>
                    <div class="overall-stat-card">
                        <div class="overall-stat-value"><?php echo $overall_accuracy; ?>%</div>
                        <div class="overall-stat-label">总体正确率</div>
                    </div>
                    <div class="overall-stat-card">
                        <div class="overall-stat-value"><?php echo $overall_avg_reaction_time; ?>ms</div>
                        <div class="overall-stat-label">平均反应时间</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        function toggleDetails(sessionId) {
            const details = document.getElementById('details_' + sessionId);
            const button = details.previousElementSibling;
            
            if (details.classList.contains('show')) {
                details.classList.remove('show');
                button.textContent = '📋 查看详细答题记录';
            } else {
                details.classList.add('show');
                button.textContent = '📋 隐藏详细答题记录';
            }
        }
    </script>
</body>
</html>