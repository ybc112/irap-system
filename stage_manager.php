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

try {
    $db = Database::getInstance()->getConnection();
    
    // 获取所有价值观类型
    $stmt = $db->query("SELECT * FROM value_types WHERE status = 1 ORDER BY sort_order");
    $value_types = $stmt->fetchAll();
    
    // 获取用户的测试进度
    $user_progress = getUserProgress($db, $user_id);
    
} catch (Exception $e) {
    $error_message = '获取数据失败: ' . $e->getMessage();
}

/**
 * 获取用户测试进度
 */
function getUserProgress($db, $user_id) {
    $progress = [];
    
    // 获取所有价值观类型
    $stmt = $db->query("SELECT * FROM value_types WHERE status = 1 ORDER BY sort_order");
    $value_types = $stmt->fetchAll();
    
    foreach ($value_types as $value_type) {
        $value_type_id = $value_type['id'];
        
        // 获取该价值观的所有问卷
        $stmt = $db->prepare("
            SELECT * FROM questionnaires 
            WHERE value_type_id = ? AND status = 2 
            ORDER BY stage_number
        ");
        $stmt->execute([$value_type_id]);
        $questionnaires = $stmt->fetchAll();
        
        // 获取用户完成的测试会话
        $stmt = $db->prepare("
            SELECT ts.*, q.stage_number, q.stage_type, q.task_type
            FROM test_sessions ts
            JOIN questionnaires q ON ts.value_type_id = q.value_type_id AND ts.stage_number = q.stage_number
            WHERE ts.user_id = ? AND ts.value_type_id = ? AND ts.status = 'completed'
            ORDER BY q.stage_number
        ");
        $stmt->execute([$user_id, $value_type_id]);
        $completed_sessions = $stmt->fetchAll();
        
        // 计算进度
        $total_stages = 8;
        $completed_stages = count($completed_sessions);
        $next_stage = $completed_stages + 1;
        
        // 获取下一个可用的问卷
        $next_questionnaire = null;
        if ($next_stage <= $total_stages) {
            foreach ($questionnaires as $q) {
                if ($q['stage_number'] == $next_stage) {
                    $next_questionnaire = $q;
                    break;
                }
            }
        }
        
        $progress[$value_type_id] = [
            'value_type' => $value_type,
            'total_stages' => $total_stages,
            'completed_stages' => $completed_stages,
            'next_stage' => $next_stage,
            'next_questionnaire' => $next_questionnaire,
            'completed_sessions' => $completed_sessions,
            'is_completed' => $completed_stages >= $total_stages,
            'progress_percentage' => round(($completed_stages / $total_stages) * 100)
        ];
    }
    
    return $progress;
}

/**
 * 获取用户分组（A组或B组）
 */
function getUserGroup($user_id) {
    // 基于用户ID的奇偶性分组
    // A组（偶数ID）: 一致任务开始
    // B组（奇数ID）: 不一致任务开始
    return ($user_id % 2 === 0) ? 'A' : 'B';
}

/**
 * 获取任务顺序说明
 */
function getTaskOrderDescription($group) {
    if ($group === 'A') {
        return '您被分配到A组：练习阶段（一致→不一致），正式测试（一致→不一致→一致→不一致→一致→不一致）';
    } else {
        return '您被分配到B组：练习阶段（不一致→一致），正式测试（不一致→一致→不一致→一致→不一致→一致）';
    }
}

$user_group = getUserGroup($user_id);
$task_order_description = getTaskOrderDescription($user_group);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRAP测试系统 - 测试进度管理</title>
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
        
        .user-group {
            background: #4CAF50;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .logout-btn {
            background: #dc3545;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            transition: background 0.3s;
        }
        
        .logout-btn:hover {
            background: #c82333;
        }
        
        /* 主要内容 */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .welcome-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            margin-bottom: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .welcome-section h1 {
            color: #333;
            margin-bottom: 15px;
            font-size: 32px;
        }
        
        .welcome-section p {
            color: #666;
            font-size: 16px;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        
        .group-info {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
            border-left: 4px solid #4CAF50;
        }
        
        .group-info h3 {
            color: #4CAF50;
            margin-bottom: 10px;
        }
        
        .group-info p {
            color: #555;
            font-size: 14px;
            margin: 0;
        }
        
        /* 进度卡片 */
        .progress-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
            gap: 30px;
        }
        
        .value-type-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .value-type-card:hover {
            transform: translateY(-5px);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .card-title {
            font-size: 20px;
            font-weight: bold;
            color: #333;
        }
        
        .progress-badge {
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .progress-badge.completed {
            background: #d4edda;
            color: #155724;
        }
        
        .progress-badge.in-progress {
            background: #fff3cd;
            color: #856404;
        }
        
        .progress-badge.not-started {
            background: #f8d7da;
            color: #721c24;
        }
        
        .progress-bar-container {
            background: #e9ecef;
            border-radius: 10px;
            height: 20px;
            margin-bottom: 20px;
            overflow: hidden;
        }
        
        .progress-bar {
            height: 100%;
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border-radius: 10px;
            transition: width 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 12px;
            font-weight: 500;
        }
        
        .stage-info {
            margin-bottom: 20px;
        }
        
        .stage-info h4 {
            color: #495057;
            margin-bottom: 10px;
            font-size: 16px;
        }
        
        .stage-list {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            margin-bottom: 20px;
        }
        
        .stage-item {
            padding: 8px;
            border-radius: 6px;
            text-align: center;
            font-size: 11px;
            font-weight: 500;
            border: 2px solid transparent;
        }
        
        .stage-item.completed {
            background: #d4edda;
            color: #155724;
            border-color: #28a745;
        }
        
        .stage-item.current {
            background: #fff3cd;
            color: #856404;
            border-color: #ffc107;
            animation: pulse 2s infinite;
        }
        
        .stage-item.pending {
            background: #f8f9fa;
            color: #6c757d;
            border-color: #dee2e6;
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255, 193, 7, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(255, 193, 7, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 193, 7, 0); }
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
        }
        
        .start-btn {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }
        
        .start-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.4);
        }
        
        .start-btn:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .view-results-btn {
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }
        
        .view-results-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(76, 175, 80, 0.4);
        }
        
        .completed-message {
            text-align: center;
            color: #28a745;
            font-weight: 500;
            margin-bottom: 15px;
        }
        
        .next-stage-info {
            background: #e8f5e8;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid #4CAF50;
        }
        
        .next-stage-info h5 {
            color: #4CAF50;
            margin-bottom: 8px;
        }
        
        .next-stage-info p {
            color: #495057;
            font-size: 14px;
            margin: 0;
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="navbar-container">
            <div class="navbar-brand">🧠 IRAP测试系统</div>
            <div class="user-info">
                <span>欢迎，<?php echo htmlspecialchars($user_name); ?></span>
                <span class="user-group"><?php echo $user_group; ?>组</span>
                <span>学号：<?php echo htmlspecialchars($student_id); ?></span>
                <a href="logout.php" class="logout-btn">退出登录</a>
            </div>
        </div>
    </nav>
    
    <div class="container">
        <div class="welcome-section">
            <h1>🎯 测试进度管理</h1>
            <p>欢迎参加过程流体机械课程思政教学效果评价测试。本系统采用IRAP（内隐关系评估程序）方法，通过8个阶段的测试来评估您对四个核心价值观的内隐态度。</p>
            
            <div class="group-info">
                <h3>📋 您的测试分组信息</h3>
                <p><?php echo $task_order_description; ?></p>
            </div>
        </div>
        
        <?php if (isset($error_message)): ?>
            <div style="background: #f8d7da; color: #721c24; padding: 20px; border-radius: 12px; margin-bottom: 30px;">
                ❌ <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <div class="progress-grid">
            <?php foreach ($user_progress as $value_type_id => $progress): ?>
                <div class="value-type-card">
                    <div class="card-header">
                        <div class="card-title"><?php echo htmlspecialchars($progress['value_type']['name']); ?></div>
                        <div class="progress-badge <?php 
                            if ($progress['is_completed']) echo 'completed';
                            elseif ($progress['completed_stages'] > 0) echo 'in-progress';
                            else echo 'not-started';
                        ?>">
                            <?php 
                                if ($progress['is_completed']) echo '✅ 已完成';
                                elseif ($progress['completed_stages'] > 0) echo '🔄 进行中';
                                else echo '⏳ 未开始';
                            ?>
                        </div>
                    </div>
                    
                    <div class="progress-bar-container">
                        <div class="progress-bar" style="width: <?php echo $progress['progress_percentage']; ?>%">
                            <?php echo $progress['progress_percentage']; ?>%
                        </div>
                    </div>
                    
                    <div class="stage-info">
                        <h4>📊 阶段进度 (<?php echo $progress['completed_stages']; ?>/<?php echo $progress['total_stages']; ?>)</h4>
                        <div class="stage-list">
                            <?php for ($i = 1; $i <= 8; $i++): ?>
                                <div class="stage-item <?php 
                                    if ($i <= $progress['completed_stages']) echo 'completed';
                                    elseif ($i == $progress['next_stage']) echo 'current';
                                    else echo 'pending';
                                ?>">
                                    第<?php echo $i; ?>阶段
                                    <?php if ($i <= 2): ?>
                                        <br><small>练习</small>
                                    <?php else: ?>
                                        <br><small>正式</small>
                                    <?php endif; ?>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                    
                    <?php if ($progress['is_completed']): ?>
                        <div class="completed-message">
                            🎉 恭喜！您已完成该价值观的所有测试阶段
                        </div>
                        <div class="action-buttons">
                            <a href="view_results.php?value_type_id=<?php echo $value_type_id; ?>" class="view-results-btn">
                                📈 查看测试结果
                            </a>
                        </div>
                    <?php elseif ($progress['next_questionnaire']): ?>
                        <div class="next-stage-info">
                            <h5>🎯 下一阶段：第<?php echo $progress['next_stage']; ?>阶段</h5>
                            <p>
                                <?php echo $progress['next_questionnaire']['stage_type'] === 'practice' ? '练习阶段' : '正式测试'; ?> - 
                                <?php echo $progress['next_questionnaire']['task_type'] === 'consistent' ? '一致任务' : '不一致任务'; ?>
                                （<?php echo $progress['next_questionnaire']['total_questions']; ?>题）
                            </p>
                        </div>
                        <div class="action-buttons">
                            <a href="test_session.php?questionnaire_id=<?php echo $progress['next_questionnaire']['id']; ?>" class="start-btn">
                                🚀 开始第<?php echo $progress['next_stage']; ?>阶段测试
                            </a>
                            <?php if ($progress['completed_stages'] > 0): ?>
                                <a href="view_results.php?value_type_id=<?php echo $value_type_id; ?>" class="view-results-btn">
                                    📈 查看已完成结果
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div style="text-align: center; color: #6c757d; padding: 20px;">
                            ⚠️ 该价值观的问卷尚未完全配置，请联系管理员
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>
</html>