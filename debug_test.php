<?php
ob_start();
session_start();
require_once 'config/database.php';

// 模拟登录状态
$_SESSION['user_logged_in'] = true;
$_SESSION['user_id'] = 1;
$_SESSION['user_name'] = '测试用户';
$_SESSION['student_id'] = '20240001';

$questionnaire_id = 1;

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
    
    echo "<h2>问卷信息:</h2>";
    echo "<pre>" . print_r($questionnaire, true) . "</pre>";
    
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
    
    echo "<h2>题目信息:</h2>";
    echo "<pre>" . print_r($questions, true) . "</pre>";
    
    // 测试AJAX请求
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        ob_clean();
        header('Content-Type: application/json');
        
        if ($_POST['action'] === 'start_session') {
            try {
                // 创建测试会话
                $stmt = $db->prepare("
                    INSERT INTO test_sessions (user_id, value_type_id, session_type, task_type, stage_number, start_time, status) 
                    VALUES (?, ?, ?, ?, ?, NOW(), 'running')
                ");
                $stmt->execute([
                    1, // user_id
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
        }
    }
    
} catch (Exception $e) {
    echo "<h2>错误:</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>调试测试</title>
</head>
<body>
    <h1>IRAP测试调试页面</h1>
    
    <button onclick="testAjax()">测试AJAX请求</button>
    
    <div id="result"></div>
    
    <script>
    function testAjax() {
        fetch('debug_test.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'action=start_session'
        })
        .then(response => {
            console.log('Response status:', response.status);
            console.log('Response headers:', response.headers);
            return response.text();
        })
        .then(text => {
            console.log('Raw response:', text);
            document.getElementById('result').innerHTML = '<pre>' + text + '</pre>';
            
            try {
                const data = JSON.parse(text);
                console.log('Parsed JSON:', data);
            } catch (e) {
                console.error('JSON parse error:', e);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('result').innerHTML = '<p style="color: red;">错误: ' + error.message + '</p>';
        });
    }
    </script>
</body>
</html>