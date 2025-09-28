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

// 处理AJAX请求
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'generate_all_questionnaires':
            $value_type_id = intval($_POST['value_type_id'] ?? 0);
            
            if ($value_type_id <= 0) {
                echo json_encode(['success' => false, 'message' => '请选择价值观类型']);
                exit;
            }
            
            try {
                $result = generateAllQuestionnaires($db, $value_type_id, $_SESSION['admin_id']);
                echo json_encode($result);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '生成失败: ' . $e->getMessage()]);
            }
            exit;
            
        case 'get_generation_status':
            $value_type_id = intval($_POST['value_type_id'] ?? 0);
            
            if ($value_type_id <= 0) {
                echo json_encode(['success' => false, 'message' => '无效的价值观类型']);
                exit;
            }
            
            try {
                $status = getGenerationStatus($db, $value_type_id);
                echo json_encode(['success' => true, 'data' => $status]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '获取状态失败: ' . $e->getMessage()]);
            }
            exit;
    }
}

/**
 * 为指定价值观生成完整的8阶段问卷
 */
function generateAllQuestionnaires($db, $value_type_id, $admin_id) {
    $db->beginTransaction();
    
    try {
        // 获取价值观信息
        $stmt = $db->prepare("SELECT * FROM value_types WHERE id = ?");
        $stmt->execute([$value_type_id]);
        $value_type = $stmt->fetch();
        
        if (!$value_type) {
            throw new Exception('价值观类型不存在');
        }
        
        // 获取词汇
        $vocabulary = getVocabulary($db, $value_type_id);
        if (empty($vocabulary['target']) || empty($vocabulary['background']) || 
            empty($vocabulary['attribute_good']) || empty($vocabulary['attribute_bad'])) {
            throw new Exception('词汇库不完整，请先完善词汇');
        }
        
        // 删除已存在的问卷
        $stmt = $db->prepare("DELETE FROM questionnaires WHERE value_type_id = ?");
        $stmt->execute([$value_type_id]);
        
        $generated_count = 0;
        
        // 生成8个阶段的问卷
        $stages = [
            // 练习阶段
            ['stage_number' => 1, 'stage_type' => 'practice', 'task_type' => 'consistent', 'questions' => 8],
            ['stage_number' => 2, 'stage_type' => 'practice', 'task_type' => 'inconsistent', 'questions' => 8],
            
            // 正式测试阶段
            ['stage_number' => 3, 'stage_type' => 'formal', 'task_type' => 'consistent', 'questions' => 24],
            ['stage_number' => 4, 'stage_type' => 'formal', 'task_type' => 'inconsistent', 'questions' => 24],
            ['stage_number' => 5, 'stage_type' => 'formal', 'task_type' => 'consistent', 'questions' => 24],
            ['stage_number' => 6, 'stage_type' => 'formal', 'task_type' => 'inconsistent', 'questions' => 24],
            ['stage_number' => 7, 'stage_type' => 'formal', 'task_type' => 'consistent', 'questions' => 24],
            ['stage_number' => 8, 'stage_type' => 'formal', 'task_type' => 'inconsistent', 'questions' => 24]
        ];
        
        foreach ($stages as $stage) {
            $questionnaire_name = $value_type['name'] . ' - ' . 
                                ($stage['stage_type'] === 'practice' ? '练习' : '正式测试') . 
                                ' - 第' . $stage['stage_number'] . '阶段 - ' .
                                ($stage['task_type'] === 'consistent' ? '一致任务' : '不一致任务');
            
            // 创建问卷
            $stmt = $db->prepare("
                INSERT INTO questionnaires (name, description, value_type_id, stage_type, task_type, stage_number, total_questions, created_by, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 2)
            ");
            $stmt->execute([
                $questionnaire_name,
                '自动生成的' . $questionnaire_name,
                $value_type_id,
                $stage['stage_type'],
                $stage['task_type'],
                $stage['stage_number'],
                $stage['questions'],
                $admin_id
            ]);
            
            $questionnaire_id = $db->lastInsertId();
            
            // 生成题目
            $questions = generateQuestions($vocabulary, $stage['task_type'], $stage['questions']);
            
            // 插入题目
            $stmt = $db->prepare("
                INSERT INTO questionnaire_questions (questionnaire_id, target_word_id, background_word_id, attribute_word_id, correct_answer, question_order) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            foreach ($questions as $index => $question) {
                $stmt->execute([
                    $questionnaire_id,
                    $question['target_word_id'],
                    $question['background_word_id'],
                    $question['attribute_word_id'],
                    $question['correct_answer'],
                    $index + 1
                ]);
            }
            
            $generated_count++;
        }
        
        $db->commit();
        
        return [
            'success' => true, 
            'message' => "成功生成 {$generated_count} 个阶段的问卷",
            'generated_count' => $generated_count
        ];
        
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
}

/**
 * 获取词汇库
 */
function getVocabulary($db, $value_type_id) {
    $vocabulary = [
        'target' => [],
        'background' => [],
        'attribute_good' => [],
        'attribute_bad' => []
    ];
    
    $stmt = $db->prepare("SELECT * FROM vocabulary WHERE value_type_id = ? AND status = 1 ORDER BY sort_order");
    $stmt->execute([$value_type_id]);
    $words = $stmt->fetchAll();
    
    foreach ($words as $word) {
        if (isset($vocabulary[$word['word_type']])) {
            $vocabulary[$word['word_type']][] = $word;
        }
    }
    
    return $vocabulary;
}

/**
 * 生成题目
 */
function generateQuestions($vocabulary, $task_type, $question_count) {
    $questions = [];
    $target_words = $vocabulary['target'];
    $background_words = $vocabulary['background'];
    $good_attributes = $vocabulary['attribute_good'];
    $bad_attributes = $vocabulary['attribute_bad'];
    
    // 确保有足够的词汇
    if (empty($target_words) || empty($background_words) || empty($good_attributes) || empty($bad_attributes)) {
        throw new Exception('词汇库不完整');
    }
    
    for ($i = 0; $i < $question_count; $i++) {
        // 随机选择词汇
        $target = $target_words[array_rand($target_words)];
        $background = $background_words[array_rand($background_words)];
        
        // 随机选择属性词（好/坏）
        $use_good_attribute = rand(0, 1) === 1;
        $attribute = $use_good_attribute ? 
                    $good_attributes[array_rand($good_attributes)] : 
                    $bad_attributes[array_rand($bad_attributes)];
        
        // 根据任务类型确定正确答案
        if ($task_type === 'consistent') {
            // 一致任务：目标词+好属性=相似，目标词+坏属性=相反
            $correct_answer = $use_good_attribute ? 'similar' : 'opposite';
        } else {
            // 不一致任务：目标词+好属性=相反，目标词+坏属性=相似
            $correct_answer = $use_good_attribute ? 'opposite' : 'similar';
        }
        
        $questions[] = [
            'target_word_id' => $target['id'],
            'background_word_id' => $background['id'],
            'attribute_word_id' => $attribute['id'],
            'correct_answer' => $correct_answer
        ];
    }
    
    return $questions;
}

/**
 * 获取生成状态
 */
function getGenerationStatus($db, $value_type_id) {
    $stmt = $db->prepare("
        SELECT stage_number, stage_type, task_type, total_questions, status, created_at
        FROM questionnaires 
        WHERE value_type_id = ? 
        ORDER BY stage_number
    ");
    $stmt->execute([$value_type_id]);
    $questionnaires = $stmt->fetchAll();
    
    return [
        'total_stages' => count($questionnaires),
        'questionnaires' => $questionnaires,
        'is_complete' => count($questionnaires) === 8
    ];
}

// 获取价值观类型列表
$stmt = $db->query("SELECT * FROM value_types WHERE status = 1 ORDER BY sort_order");
$value_types = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>自动生成问卷 - IRAP管理后台</title>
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
            max-width: 1200px;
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
        
        .header h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .header p {
            color: #666;
            font-size: 16px;
        }
        
        .generation-panel {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 16px;
            background: white;
        }
        
        .generate-btn {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .generate-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(44, 85, 48, 0.4);
        }
        
        .generate-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .status-panel {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .status-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .stage-card {
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            padding: 20px;
            transition: all 0.3s;
        }
        
        .stage-card.generated {
            border-color: #28a745;
            background: #f8fff9;
        }
        
        .stage-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .stage-title {
            font-weight: 600;
            color: #333;
        }
        
        .stage-badge {
            padding: 4px 12px;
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
        
        .task-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            margin-left: 8px;
        }
        
        .task-consistent {
            background: #cce5ff;
            color: #004085;
        }
        
        .task-inconsistent {
            background: #ffe6cc;
            color: #8b4513;
        }
        
        .stage-info {
            color: #666;
            font-size: 14px;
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
        
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-right: 10px;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <!-- 统一导航栏 -->
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container">
        <div class="header">
            <h1>🚀 自动生成IRAP问卷</h1>
            <p>为每个价值观自动生成完整的8阶段测试问卷（2个练习阶段 + 6个正式测试阶段）</p>
        </div>
        
        <div class="generation-panel">
            <h2>选择价值观类型</h2>
            <div class="form-group">
                <label for="value_type_select">价值观类型：</label>
                <select id="value_type_select" onchange="loadGenerationStatus()">
                    <option value="">请选择价值观类型</option>
                    <?php foreach ($value_types as $type): ?>
                        <option value="<?php echo $type['id']; ?>"><?php echo htmlspecialchars($type['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <button id="generate_btn" class="generate-btn" onclick="generateQuestionnaires()" disabled>
                <span id="generate_text">生成8阶段问卷</span>
            </button>
        </div>
        
        <div class="status-panel">
            <h2>生成状态</h2>
            <div id="status_content">
                <p style="color: #666; text-align: center; padding: 40px;">请先选择价值观类型</p>
            </div>
        </div>
    </div>
    
    <script>
        let currentValueTypeId = null;
        
        // 加载生成状态
        function loadGenerationStatus() {
            const select = document.getElementById('value_type_select');
            const valueTypeId = select.value;
            const generateBtn = document.getElementById('generate_btn');
            
            currentValueTypeId = valueTypeId;
            
            if (!valueTypeId) {
                generateBtn.disabled = true;
                document.getElementById('status_content').innerHTML = '<p style="color: #666; text-align: center; padding: 40px;">请先选择价值观类型</p>';
                return;
            }
            
            generateBtn.disabled = false;
            
            fetch('auto_generate_questionnaires.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=get_generation_status&value_type_id=${valueTypeId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayGenerationStatus(data.data);
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('获取状态失败', 'error');
            });
        }
        
        // 显示生成状态
        function displayGenerationStatus(status) {
            const statusContent = document.getElementById('status_content');
            
            if (status.total_stages === 0) {
                statusContent.innerHTML = '<p style="color: #666; text-align: center; padding: 40px;">尚未生成问卷，点击上方按钮开始生成</p>';
                return;
            }
            
            let html = `
                <div style="margin-bottom: 20px;">
                    <strong>已生成 ${status.total_stages}/8 个阶段</strong>
                    ${status.is_complete ? '<span style="color: #28a745; margin-left: 10px;">✅ 完整</span>' : '<span style="color: #ffc107; margin-left: 10px;">⚠️ 不完整</span>'}
                </div>
                <div class="status-grid">
            `;
            
            // 显示8个阶段的状态
            const stageNames = [
                '第1阶段 - 练习 - 一致任务',
                '第2阶段 - 练习 - 不一致任务',
                '第3阶段 - 正式 - 一致任务',
                '第4阶段 - 正式 - 不一致任务',
                '第5阶段 - 正式 - 一致任务',
                '第6阶段 - 正式 - 不一致任务',
                '第7阶段 - 正式 - 一致任务',
                '第8阶段 - 正式 - 不一致任务'
            ];
            
            for (let i = 1; i <= 8; i++) {
                const questionnaire = status.questionnaires.find(q => q.stage_number == i);
                const isGenerated = !!questionnaire;
                
                html += `
                    <div class="stage-card ${isGenerated ? 'generated' : ''}">
                        <div class="stage-header">
                            <div class="stage-title">${stageNames[i-1]}</div>
                            ${isGenerated ? '<span style="color: #28a745;">✅</span>' : '<span style="color: #ccc;">⭕</span>'}
                        </div>
                        ${isGenerated ? `
                            <div class="stage-info">
                                题目数量: ${questionnaire.total_questions} 题<br>
                                创建时间: ${new Date(questionnaire.created_at).toLocaleString()}
                            </div>
                        ` : `
                            <div class="stage-info" style="color: #999;">
                                尚未生成
                            </div>
                        `}
                    </div>
                `;
            }
            
            html += '</div>';
            statusContent.innerHTML = html;
        }
        
        // 生成问卷
        function generateQuestionnaires() {
            if (!currentValueTypeId) {
                showMessage('请先选择价值观类型', 'error');
                return;
            }
            
            if (!confirm('确定要生成8阶段问卷吗？这将覆盖已存在的问卷。')) {
                return;
            }
            
            const generateBtn = document.getElementById('generate_btn');
            const generateText = document.getElementById('generate_text');
            
            generateBtn.disabled = true;
            generateText.innerHTML = '<span class="loading"></span>正在生成...';
            
            fetch('auto_generate_questionnaires.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=generate_all_questionnaires&value_type_id=${currentValueTypeId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    loadGenerationStatus(); // 重新加载状态
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('生成失败', 'error');
            })
            .finally(() => {
                generateBtn.disabled = false;
                generateText.innerHTML = '生成8阶段问卷';
            });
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