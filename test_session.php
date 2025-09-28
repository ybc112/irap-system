<?php
ob_start(); // 启用输出缓冲
session_start();
require_once 'config/database.php';

/**
 * 检查登录：
 * - 页面访问：未登录重定向到 index.php
 * - AJAX 请求：返回 JSON，避免返回 HTML
 */
if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'code' => 'not_logged_in', 'message' => '登录已失效，请重新登录']);
        exit;
    }
    header('Location: index.php');
    exit;
}

/**
 * 检查问卷ID（支持 GET 或 POST，用于 AJAX）
 * - 正常页面访问：使用 GET 参数
 * - AJAX 请求：允许从 POST 读取 questionnaire_id，避免重定向返回 HTML
 */
$questionnaire_id = isset($_GET['questionnaire_id']) ? intval($_GET['questionnaire_id']) : (isset($_POST['questionnaire_id']) ? intval($_POST['questionnaire_id']) : 0);

if ($questionnaire_id <= 0 && !($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']))) {
    header('Location: test.php');
    exit;
}
$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];
$student_id = $_SESSION['student_id'];

try {
    $db = Database::getInstance()->getConnection();
    
    // 获取问卷信息
    $stmt = $db->prepare("
        SELECT q.*, vt.name as value_type_name 
        FROM questionnaires q 
        LEFT JOIN value_types vt ON q.value_type_id = vt.id 
        WHERE q.id = ? AND q.status = 2
    ");
    $stmt->execute([$questionnaire_id]);
    $questionnaire = $stmt->fetch();
    
    if (!$questionnaire) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'code' => 'questionnaire_not_found', 'message' => '问卷不存在或未发布']);
            exit;
        }
        header('Location: test.php?error=questionnaire_not_found');
        exit;
    }
    
    // 获取问卷题目
    $stmt = $db->prepare("
        SELECT qq.*, 
               tv.content as target_word,
               bv.content as background_word, 
               av.content as attribute_word,
               av.word_type as attribute_type
        FROM questionnaire_questions qq
        LEFT JOIN vocabulary tv ON qq.target_word_id = tv.id
        LEFT JOIN vocabulary bv ON qq.background_word_id = bv.id  
        LEFT JOIN vocabulary av ON qq.attribute_word_id = av.id
        WHERE qq.questionnaire_id = ?
        ORDER BY qq.question_order
    ");
    $stmt->execute([$questionnaire_id]);
    $questions = $stmt->fetchAll();
    
    if (empty($questions)) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'code' => 'no_questions', 'message' => '该问卷暂无题目']);
            exit;
        }
        header('Location: test.php?error=no_questions');
        exit;
    }
    
    // 检查用户是否已经完成过这个问卷
    $stmt = $db->prepare("
        SELECT * FROM test_sessions 
        WHERE user_id = ? AND value_type_id = ? AND stage_number = ? AND status = 'completed'
    ");
    $stmt->execute([$user_id, $questionnaire['value_type_id'], $questionnaire['stage_number']]);
    $completed_session = $stmt->fetch();
    
    if ($completed_session) {
        $already_completed = true;
    } else {
        $already_completed = false;
    }
    
} catch (Exception $e) {
    header('Location: test.php?error=database_error');
    exit;
}

// 处理AJAX请求
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // 清除任何之前的输出
    ob_clean();
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'start_session':
            try {
                // 创建测试会话
                $stmt = $db->prepare("
                    INSERT INTO test_sessions (user_id, value_type_id, session_type, task_type, stage_number, start_time, status) 
                    VALUES (?, ?, ?, ?, ?, NOW(), 'running')
                ");
                $stmt->execute([
                    $user_id,
                    $questionnaire['value_type_id'],
                    $questionnaire['stage_type'],
                    $questionnaire['task_type'],
                    $questionnaire['stage_number']
                ]);
                $session_id = $db->lastInsertId();
                
                echo json_encode(['success' => true, 'session_id' => $session_id]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '创建测试会话失败: ' . $e->getMessage()]);
            }
            exit;
            
        case 'submit_answer':
            $session_id = $_POST['session_id'] ?? '';
            $question_id = $_POST['question_id'] ?? '';
            $user_choice = $_POST['user_choice'] ?? '';
            $reaction_time = intval($_POST['reaction_time'] ?? 0);
            $trial_number = intval($_POST['trial_number'] ?? 0);
            
            if (empty($session_id) || empty($question_id) || empty($user_choice)) {
                echo json_encode(['success' => false, 'message' => '参数不完整']);
                exit;
            }
            
            try {
                // 获取题目信息
                $stmt = $db->prepare("
                    SELECT qq.*, 
                           tv.content as target_word,
                           bv.content as background_word, 
                           av.content as attribute_word
                    FROM questionnaire_questions qq
                    LEFT JOIN vocabulary tv ON qq.target_word_id = tv.id
                    LEFT JOIN vocabulary bv ON qq.background_word_id = bv.id  
                    LEFT JOIN vocabulary av ON qq.attribute_word_id = av.id
                    WHERE qq.id = ?
                ");
                $stmt->execute([$question_id]);
                $question = $stmt->fetch();
                
                if (!$question) {
                    echo json_encode(['success' => false, 'message' => '题目不存在']);
                    exit;
                }
                
                // 转换数据库中的答案格式到新的格式
                $db_correct_answer = $question['correct_answer'];
                $expected_choice = '';
                
                // 根据数据库中的答案确定期望的用户选择
                if ($db_correct_answer === 'similar') {
                    $expected_choice = 'true';  // 相似 = 正确
                } else if ($db_correct_answer === 'opposite') {
                    $expected_choice = 'false'; // 相反 = 错误
                } else {
                    // 如果数据库已经是新格式
                    $expected_choice = $db_correct_answer;
                }
                
                $is_correct = ($user_choice === $expected_choice) ? 1 : 0;
                $correct_choice = $expected_choice; // 存储转换后的答案
                
                // 反应时间处理（符合IRAP标准）
                $processed_reaction_time = $reaction_time;
                if ($reaction_time < 300) {
                    $processed_reaction_time = 300;
                } elseif ($reaction_time > 3000) {
                    $processed_reaction_time = 3000;
                }
                
                // 记录答题结果
                // 注意：根据IRAP标准，记录所有反应时间，但分析时只使用正确反应的时间
                $recorded_reaction_time = $processed_reaction_time;
                
                $stmt = $db->prepare("
                    INSERT INTO test_records (session_id, target_word, background_word, attribute_word, user_choice, correct_choice, is_correct, reaction_time, trial_number) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $session_id,
                    $question['target_word'],
                    $question['background_word'],
                    $question['attribute_word'],
                    $user_choice,
                    $correct_choice,
                    $is_correct,
                    $recorded_reaction_time, // 只记录正确反应的时间
                    $trial_number
                ]);
                
                echo json_encode([
                    'success' => true, 
                    'is_correct' => $is_correct,
                    'correct_answer' => $correct_choice
                ]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '提交答案失败: ' . $e->getMessage()]);
            }
            exit;
            
        case 'complete_session':
            $session_id = $_POST['session_id'] ?? '';
            
            if (empty($session_id)) {
                echo json_encode(['success' => false, 'message' => '会话ID不能为空']);
                exit;
            }
            
            try {
                // 更新会话状态为已完成
                $stmt = $db->prepare("UPDATE test_sessions SET status = 'completed', end_time = NOW() WHERE id = ?");
                $stmt->execute([$session_id]);
                
                echo json_encode(['success' => true, 'message' => '测试完成']);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '完成测试失败: ' . $e->getMessage()]);
            }
            exit;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRAP测试 - <?php echo htmlspecialchars($questionnaire['name']); ?></title>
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
            overflow: hidden;
        }
        
        /* 测试界面容器 */
        .test-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
        }
        
        /* 顶部信息栏 */
        .test-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .test-info {
            display: flex;
            align-items: center;
            gap: 20px;
            font-size: 14px;
            color: #333;
        }
        
        .progress-info {
            display: flex;
            align-items: center;
            gap: 15px;
            font-size: 14px;
            color: #333;
        }
        
        .progress-bar {
            width: 200px;
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            width: 0%;
            transition: width 0.3s ease;
        }
        
        /* 准备界面 */
        .ready-screen {
            text-align: center;
            background: white;
            border-radius: 20px;
            padding: 60px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            max-width: 600px;
            width: 90%;
        }
        
        .ready-screen h1 {
            color: #333;
            margin-bottom: 20px;
            font-size: 32px;
        }
        
        .test-details {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 30px;
            margin: 30px 0;
            text-align: left;
        }
        
        .detail-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            font-size: 16px;
        }
        
        .detail-label {
            font-weight: 500;
            color: #666;
        }
        
        .detail-value {
            font-weight: bold;
            color: #333;
        }
        
        .instructions {
            background: #e3f2fd;
            border-radius: 12px;
            padding: 25px;
            margin: 30px 0;
            text-align: left;
        }
        
        .instructions h3 {
            color: #1976d2;
            margin-bottom: 15px;
        }
        
        .instructions ul {
            list-style: none;
            padding: 0;
        }
        
        .instructions li {
            padding: 8px 0;
            color: #333;
            position: relative;
            padding-left: 25px;
        }
        
        .instructions li:before {
            content: "▶";
            position: absolute;
            left: 0;
            color: #1976d2;
        }
        
        .start-btn {
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            color: white;
            border: none;
            padding: 18px 40px;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 20px;
        }
        
        .start-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(76, 175, 80, 0.4);
        }
        
        /* 测试界面 */
        .test-screen {
            display: none;
            text-align: center;
            width: 100%;
            height: 100%;
            padding-top: 80px;
            position: relative;
        }
        
        .question-container {
            background: white;
            border-radius: 20px;
            padding: 60px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            max-width: 800px;
            width: 90%;
            margin: 0 auto;
            position: relative;
        }
        
        .sentence-display {
            margin-bottom: 50px;
            text-align: center;
            position: relative;
        }
        
        .sentence-text {
            padding: 60px 80px;
            border-radius: 30px;
            font-size: 42px;
            font-weight: 700;
            color: #1a1a1a;
            background: linear-gradient(145deg, #ffffff 0%, #f8f9fa 50%, #e9ecef 100%);
            border: 5px solid #4CAF50;
            margin: 40px auto;
            max-width: 800px;
            min-height: 180px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 
                0 20px 60px rgba(76, 175, 80, 0.15),
                inset 0 1px 0 rgba(255, 255, 255, 0.8);
            position: relative;
            line-height: 1.3;
            text-align: center;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            letter-spacing: 0.5px;
        }
        
        .sentence-text:hover {
            transform: translateY(-3px) scale(1.02);
            box-shadow: 
                0 25px 80px rgba(76, 175, 80, 0.2),
                inset 0 1px 0 rgba(255, 255, 255, 0.9);
            border-color: #66BB6A;
        }
        
        .sentence-text::before {
            content: "💡";
            position: absolute;
            top: -20px;
            left: 40px;
            font-size: 36px;
            background: linear-gradient(135deg, #4CAF50, #66BB6A);
            padding: 8px 12px;
            border-radius: 50%;
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.3);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }
        
        .choice-buttons {
            display: flex;
            justify-content: center;
            gap: 60px;
            margin-top: 50px;
        }
        
        .choice-btn {
            padding: 25px 50px;
            border: none;
            border-radius: 20px;
            font-size: 22px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.4s ease;
            min-width: 180px;
            position: relative;
            overflow: hidden;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .choice-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }
        
        .choice-btn:hover::before {
            left: 100%;
        }
        
        .choice-btn.left {
            background: linear-gradient(135deg, #4CAF50 0%, #66BB6A 100%);
            color: white;
            position: relative;
        }
        
        .choice-btn.left::after {
            content: "✓";
            position: absolute;
            left: 20px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 24px;
            font-weight: bold;
        }
        
        .choice-btn.right {
            background: linear-gradient(135deg, #f44336 0%, #e57373 100%);
            color: white;
            position: relative;
        }
        
        .choice-btn.right::after {
            content: "✗";
            position: absolute;
            left: 20px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 24px;
            font-weight: bold;
        }
        
        .choice-btn:hover {
            transform: translateY(-5px) scale(1.05);
            box-shadow: 0 15px 35px rgba(0,0,0,0.25);
        }
        
        .choice-btn.left:hover {
            background: linear-gradient(135deg, #388E3C 0%, #4CAF50 100%);
        }
        
        .choice-btn.right:hover {
            background: linear-gradient(135deg, #d32f2f 0%, #f44336 100%);
        }
        
        .choice-btn:active {
            transform: translateY(-2px) scale(1.02);
        }
        
        .key-hint {
            margin-top: 30px;
            padding: 15px 25px;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 15px;
            color: #495057;
            font-size: 16px;
            font-weight: 500;
            border: 2px solid #dee2e6;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            display: inline-block;
        }
        
        .key-hint strong {
            color: #4CAF50;
            font-weight: 700;
            padding: 4px 8px;
            background: rgba(76, 175, 80, 0.15);
            border-radius: 6px;
            border: 1px solid rgba(76, 175, 80, 0.3);
        }
        
        /* 反馈界面 */
        .feedback {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 48px;
            font-weight: bold;
            z-index: 200;
            animation: feedbackPulse 0.5s ease;
        }
        
        .feedback.correct {
            color: #28a745;
        }
        
        .feedback.incorrect {
            color: #dc3545;
        }
        
        @keyframes feedbackPulse {
            0% { transform: translate(-50%, -50%) scale(0.5); opacity: 0; }
            50% { transform: translate(-50%, -50%) scale(1.2); opacity: 1; }
            100% { transform: translate(-50%, -50%) scale(1); opacity: 1; }
        }
        
        @keyframes errorPulse {
            0% { transform: translate(-50%, -50%) scale(0.8); opacity: 0; }
            50% { transform: translate(-50%, -50%) scale(1.1); opacity: 1; }
            100% { transform: translate(-50%, -50%) scale(1); opacity: 1; }
        }
        
        /* 完成界面 */
        .complete-screen {
            display: none;
            text-align: center;
            background: white;
            border-radius: 20px;
            padding: 60px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            max-width: 600px;
            width: 90%;
        }
        
        .complete-screen h1 {
            color: #28a745;
            margin-bottom: 20px;
            font-size: 32px;
        }
        
        .complete-stats {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 30px;
            margin: 30px 0;
        }
        
        .stat-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            font-size: 16px;
        }
        
        .continue-btn {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            padding: 18px 40px;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 20px;
        }
        
        .continue-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(40, 167, 69, 0.4);
        }
        
        /* 已完成提示 */
        .completed-notice {
            text-align: center;
            background: white;
            border-radius: 20px;
            padding: 60px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            max-width: 600px;
            width: 90%;
        }
        
        .completed-notice h1 {
            color: #ffc107;
            margin-bottom: 20px;
            font-size: 32px;
        }
        
        .back-to-list {
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            color: white;
            border: none;
            padding: 18px 40px;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 20px;
            text-decoration: none;
            display: inline-block;
        }
        
        .back-to-list:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(76, 175, 80, 0.4);
        }
        
        /* 响应式设计 */
        @media (max-width: 768px) {
            .test-header {
                padding: 10px 15px;
                flex-direction: column;
                gap: 10px;
            }
            
            .ready-screen, .question-container, .complete-screen, .completed-notice {
                padding: 40px 30px;
                margin: 20px;
            }
            
            .sentence-text {
                font-size: 24px;
                padding: 30px 25px;
                min-height: 100px;
            }
            
            .choice-buttons {
                flex-direction: column;
                gap: 20px;
                align-items: center;
            }
            
            .choice-btn {
                width: 200px;
            }
        }
    </style>
</head>
<body>
    <div class="test-container">
        <!-- 顶部信息栏 -->
        <div class="test-header" id="test-header" style="display: none;">
            <div class="test-info">
                <span>👤 <?php echo htmlspecialchars($user_name); ?></span>
                <span>📊 <?php echo htmlspecialchars($questionnaire['value_type_name']); ?></span>
                <span>🎯 <?php echo htmlspecialchars($questionnaire['name']); ?></span>
            </div>
            <div class="progress-info">
                <span id="question-progress">题目 1/<?php echo count($questions); ?></span>
                <div class="progress-bar">
                    <div class="progress-fill" id="progress-fill"></div>
                </div>
                <span id="timer">00:00</span>
            </div>
        </div>
        
        <?php if ($already_completed): ?>
            <!-- 已完成提示 -->
            <div class="completed-notice">
                <h1>⚠️ 测试已完成</h1>
                <p>您已经完成过这个测试阶段，无需重复测试。</p>
                <p>如需进行其他测试，请返回测试列表选择。</p>
                <a href="test.php" class="back-to-list">返回测试列表</a>
            </div>
        <?php else: ?>
            <!-- 准备界面 -->
            <div class="ready-screen" id="ready-screen">
                <h1>🎯 准备开始测试</h1>
                
                <div class="test-details">
                    <div class="detail-item">
                        <span class="detail-label">测试名称:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($questionnaire['name']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">价值观类型:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($questionnaire['value_type_name']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">阶段类型:</span>
                        <span class="detail-value"><?php echo $questionnaire['stage_type'] === 'practice' ? '练习阶段' : '正式测试'; ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">任务类型:</span>
                        <span class="detail-value"><?php echo $questionnaire['task_type'] === 'consistent' ? '一致任务' : '不一致任务'; ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">题目数量:</span>
                        <span class="detail-value"><?php echo count($questions); ?> 题</span>
                    </div>
                </div>
                
                <div class="instructions">
                    <h3>📋 测试说明</h3>
                    <ul>
                        <li>您将看到一个句子陈述</li>
                        <li>请快速判断这个句子是"正确"还是"错误"</li>
                        <li>按 <strong>D</strong> 键选择"正确"，按 <strong>K</strong> 键选择"错误"</li>
                        <li>如果答错会显示红色"X"，请继续作答直到正确</li>
                        <li>请尽可能快速且准确地做出判断</li>
                        <li>测试过程中请保持专注，避免干扰</li>
                    </ul>
                </div>
                
                <button class="start-btn" onclick="startTest()">🚀 开始测试</button>
            </div>
            
            <!-- 测试界面 -->
            <div class="test-screen" id="test-screen">
                <div class="question-container">
                    <div class="sentence-display">
                        <div class="sentence-text" id="sentence-text"></div>
                    </div>
                    
                    <div class="choice-buttons">
                        <button class="choice-btn left" id="left-choice" onclick="makeChoice('true')">
                            正确
                        </button>
                        <button class="choice-btn right" id="right-choice" onclick="makeChoice('false')">
                            错误
                        </button>
                    </div>
                    
                    <div class="key-hint">
                        按 <strong>D</strong> 键选择"正确" | 按 <strong>K</strong> 键选择"错误"
                    </div>
                </div>
                
                <div class="feedback" id="feedback"></div>
            </div>
            
            <!-- 完成界面 -->
            <div class="complete-screen" id="complete-screen">
                <h1>🎉 测试完成</h1>
                <p>恭喜您完成了本次测试！</p>
                
                <div class="complete-stats" id="complete-stats">
                    <!-- 统计信息将通过JavaScript填充 -->
                </div>
                
                <a href="test.php" class="continue-btn">返回测试列表</a>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // 测试数据
        const questions = <?php echo json_encode($questions); ?>;
        const questionnaireId = <?php echo $questionnaire_id; ?>;
        
        // 测试状态
        let currentQuestionIndex = 0;
        let sessionId = null;
        let startTime = null;
        let questionStartTime = null;
        let testStartTime = null;
        let correctAnswers = 0;
        let totalReactionTime = 0;
        let trialNumber = 0;
        let timerInterval = null;
        
        // 开始测试
        function startTest() {
            fetch('test_session.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=start_session&questionnaire_id=' + encodeURIComponent(questionnaireId)
            })
            .then(async (response) => {
                const text = await response.text();
                try { return JSON.parse(text); }
                catch (e) { console.error('非JSON响应:', text); throw new Error('服务器返回非JSON'); }
            })
            .then(data => {
                if (data.success) {
                    sessionId = data.session_id;
                    testStartTime = Date.now();
                    showTestScreen();
                    showNextQuestion();
                } else {
                    alert('启动测试失败: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('网络错误');
            });
        }
        
        // 显示测试界面
        function showTestScreen() {
            document.getElementById('ready-screen').style.display = 'none';
            document.getElementById('test-screen').style.display = 'block';
            document.getElementById('test-header').style.display = 'flex';
            
            // 开始计时
            startTimer();
            
            // 绑定键盘事件
            document.addEventListener('keydown', handleKeyPress);
        }
        
        // 开始计时器
        function startTimer() {
            timerInterval = setInterval(() => {
                const elapsed = Date.now() - testStartTime;
                const minutes = Math.floor(elapsed / 60000);
                const seconds = Math.floor((elapsed % 60000) / 1000);
                document.getElementById('timer').textContent = 
                    `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            }, 1000);
        }
        
        // 显示下一题
        function showNextQuestion() {
            if (currentQuestionIndex >= questions.length) {
                completeTest();
                return;
            }
            
            const question = questions[currentQuestionIndex];
            
            // 构建完整句子
            let sentence = '';
            if (question.target_word && question.background_word && question.attribute_word) {
                // 根据属性类型构建句子
                if (question.attribute_type === 'attribute_good') {
                    sentence = `${question.target_word}是${question.attribute_word}的`;
                } else {
                    sentence = `${question.target_word}不是${question.attribute_word}的`;
                }
            } else {
                // 如果数据不完整，显示原始内容
                sentence = `${question.target_word || ''}${question.background_word || ''}${question.attribute_word || ''}`;
            }
            
            // 更新句子显示
            document.getElementById('sentence-text').textContent = sentence;
            
            // 更新进度
            updateProgress();
            
            // 记录题目开始时间
            questionStartTime = Date.now();
            trialNumber++;
            
            // 清除反馈
            document.getElementById('feedback').style.display = 'none';
        }
        
        // 更新进度
        function updateProgress() {
            const progress = ((currentQuestionIndex + 1) / questions.length) * 100;
            document.getElementById('progress-fill').style.width = progress + '%';
            document.getElementById('question-progress').textContent = 
                `题目 ${currentQuestionIndex + 1}/${questions.length}`;
        }
        
        // 处理键盘按键
        function handleKeyPress(event) {
            if (event.key.toLowerCase() === 'd') {
                makeChoice('true');
            } else if (event.key.toLowerCase() === 'k') {
                makeChoice('false');
            }
        }
        
        // 处理选择 - 符合IRAP标准的反应时间控制
        function makeChoice(choice) {
            if (!questionStartTime) return;
            
            let reactionTime = Date.now() - questionStartTime;
            const question = questions[currentQuestionIndex];
            
            // 反应时间限制处理（符合IRAP标准）
            if (reactionTime < 300) {
                reactionTime = 300; // 少于300ms记为300ms
            } else if (reactionTime > 3000) {
                reactionTime = 3000; // 超过3000ms记为3000ms
            }
            
            // 移除错误反馈（如果存在）
            removeErrorFeedback();
            
            // 提交答案
            submitAnswer(question.id, choice, reactionTime);
        }
        
        // 提交答案
        function submitAnswer(questionId, userChoice, reactionTime) {
            fetch('test_session.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=submit_answer&session_id=${sessionId}&question_id=${questionId}&user_choice=${userChoice}&reaction_time=${reactionTime}&trial_number=${trialNumber}&questionnaire_id=${encodeURIComponent(questionnaireId)}`
            })
            .then(async (response) => {
                const text = await response.text();
                try { return JSON.parse(text); }
                catch (e) { console.error('非JSON响应:', text); throw new Error('服务器返回非JSON'); }
            })
            .then(data => {
                if (data.success) {
                    totalReactionTime += reactionTime;
                    
                    if (data.is_correct) {
                        correctAnswers++;
                        // 正确答案：400ms间隔后显示下一题（符合IRAP标准）
                        setTimeout(() => {
                            currentQuestionIndex++;
                            showNextQuestion();
                        }, 400);
                    } else {
                        // 错误答案：显示红色X，直到用户做出正确反应
                        showErrorFeedback();
                        // 重置题目开始时间，但不增加题目索引
                        questionStartTime = Date.now();
                        trialNumber++;
                    }
                } else {
                    alert('提交答案失败: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('网络错误');
            });
        }
        
        // 显示错误反馈（红色X）- 符合IRAP标准
        function showErrorFeedback() {
            // 移除现有的错误反馈
            const existingError = document.querySelector('.error-feedback');
            if (existingError) {
                existingError.remove();
            }
            
            const errorFeedback = document.createElement('div');
            errorFeedback.className = 'error-feedback';
            errorFeedback.innerHTML = '❌';
            errorFeedback.style.cssText = `
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                font-size: 80px;
                color: #dc3545;
                z-index: 1000;
                animation: errorPulse 0.3s ease;
                pointer-events: none;
                text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
            `;
            
            document.body.appendChild(errorFeedback);
            
            // 错误反馈保持显示，直到用户做出正确反应
        }
        
        // 移除错误反馈
        function removeErrorFeedback() {
            const errorFeedback = document.querySelector('.error-feedback');
            if (errorFeedback) {
                errorFeedback.remove();
            }
        }
        
        // 完成测试
        function completeTest() {
            // 停止计时器
            if (timerInterval) {
                clearInterval(timerInterval);
            }
            
            fetch('test_session.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=complete_session&session_id=${sessionId}&questionnaire_id=${encodeURIComponent(questionnaireId)}`
            })
            .then(async (response) => {
                const text = await response.text();
                try { return JSON.parse(text); }
                catch (e) { console.error('非JSON响应:', text); throw new Error('服务器返回非JSON'); }
            })
            .then(data => {
                if (data.success) {
                    showCompleteScreen();
                } else {
                    alert('完成测试失败: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('网络错误');
            });
        }
        
        // 显示完成界面
        function showCompleteScreen() {
            document.getElementById('test-screen').style.display = 'none';
            document.getElementById('complete-screen').style.display = 'block';
            document.getElementById('test-header').style.display = 'none';
            
            // 移除键盘事件监听
            document.removeEventListener('keydown', handleKeyPress);
            
            // 计算统计信息
            const totalTime = Date.now() - testStartTime;
            const averageReactionTime = Math.round(totalReactionTime / trialNumber);
            const accuracy = Math.round((correctAnswers / questions.length) * 100);
            
            // 显示统计信息
            const statsHtml = `
                <div class="stat-item">
                    <span class="detail-label">总用时:</span>
                    <span class="detail-value">${formatTime(totalTime)}</span>
                </div>
                <div class="stat-item">
                    <span class="detail-label">平均反应时间:</span>
                    <span class="detail-value">${averageReactionTime} 毫秒</span>
                </div>
                <div class="stat-item">
                    <span class="detail-label">正确率:</span>
                    <span class="detail-value">${accuracy}%</span>
                </div>
                <div class="stat-item">
                    <span class="detail-label">总试次:</span>
                    <span class="detail-value">${trialNumber} 次</span>
                </div>
            `;
            
            document.getElementById('complete-stats').innerHTML = statsHtml;
        }
        
        // 格式化时间
        function formatTime(milliseconds) {
            const minutes = Math.floor(milliseconds / 60000);
            const seconds = Math.floor((milliseconds % 60000) / 1000);
            return `${minutes}分${seconds}秒`;
        }
        
        // 防止页面刷新或关闭
        window.addEventListener('beforeunload', function(e) {
            if (sessionId && currentQuestionIndex < questions.length) {
                e.preventDefault();
                e.returnValue = '测试正在进行中，确定要离开吗？';
            }
        });
    </script>
</body>
</html>