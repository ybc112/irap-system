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
        case 'get_vocabulary':
            $value_type_id = $_POST['value_type_id'] ?? '';
            $word_type = $_POST['word_type'] ?? '';
            
            if (empty($value_type_id) || empty($word_type)) {
                echo json_encode(['success' => false, 'message' => '参数不完整']);
                exit;
            }
            
            $sql = "SELECT * FROM vocabulary WHERE value_type_id = ? AND word_type = ? AND status = 1 ORDER BY sort_order, id";
            $stmt = $db->prepare($sql);
            $stmt->execute([$value_type_id, $word_type]);
            $vocabulary = $stmt->fetchAll();
            
            echo json_encode(['success' => true, 'data' => $vocabulary]);
            exit;
            
        case 'save_questionnaire':
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $value_type_id = $_POST['value_type_id'] ?? '';
            $stage_type = $_POST['stage_type'] ?? '';
            $task_type = $_POST['task_type'] ?? '';
            $stage_number = intval($_POST['stage_number'] ?? 0);
            $questions = json_decode($_POST['questions'] ?? '[]', true);
            
            if (empty($name) || empty($value_type_id) || empty($stage_type) || empty($task_type) || empty($questions)) {
                echo json_encode(['success' => false, 'message' => '请填写所有必填字段并添加题目']);
                exit;
            }
            
            try {
                $db->beginTransaction();
                
                // 插入问卷
                $sql = "INSERT INTO questionnaires (name, description, value_type_id, stage_type, task_type, stage_number, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $db->prepare($sql);
                $stmt->execute([$name, $description, $value_type_id, $stage_type, $task_type, $stage_number, $_SESSION['admin_name']]);
                $questionnaire_id = $db->lastInsertId();
                
                // 插入题目
                $sql = "INSERT INTO questions (questionnaire_id, target_word_id, background_word_id, attribute_word_id, correct_answer, sort_order) VALUES (?, ?, ?, ?, ?, ?)";
                $stmt = $db->prepare($sql);
                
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
                
                $db->commit();
                echo json_encode(['success' => true, 'message' => '问卷保存成功！']);
                
            } catch (Exception $e) {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => '保存失败：' . $e->getMessage()]);
            }
            exit;
            
        case 'get_questionnaires':
            try {
                $sql = "SELECT q.*, vt.name as value_type_name, 
                        (SELECT COUNT(*) FROM questions WHERE questionnaire_id = q.id) as question_count
                        FROM questionnaires q 
                        LEFT JOIN value_types vt ON q.value_type_id = vt.id 
                        ORDER BY q.created_at DESC";
                $stmt = $db->query($sql);
                $questionnaires = $stmt->fetchAll();
                
                // 获取每个问卷的题目详情
                foreach ($questionnaires as &$questionnaire) {
                    $sql = "SELECT q.*, 
                            tv.content as target_word, 
                            bv.content as background_word, 
                            av.content as attribute_word,
                            av.word_type as attribute_type
                            FROM questions q
                            LEFT JOIN vocabulary tv ON q.target_word_id = tv.id
                            LEFT JOIN vocabulary bv ON q.background_word_id = bv.id  
                            LEFT JOIN vocabulary av ON q.attribute_word_id = av.id
                            WHERE q.questionnaire_id = ? 
                            ORDER BY q.sort_order";
                    $stmt = $db->prepare($sql);
                    $stmt->execute([$questionnaire['id']]);
                    $questionnaire['questions'] = $stmt->fetchAll();
                }
                
                echo json_encode(['success' => true, 'data' => $questionnaires]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '获取问卷列表失败：' . $e->getMessage()]);
            }
            exit;
            
        case 'delete_questionnaire':
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => '无效的问卷ID']);
                exit;
            }
            
            try {
                $db->beginTransaction();
                
                // 删除题目
                $stmt = $db->prepare("DELETE FROM questions WHERE questionnaire_id = ?");
                $stmt->execute([$id]);
                
                // 删除问卷
                $stmt = $db->prepare("DELETE FROM questionnaires WHERE id = ?");
                $stmt->execute([$id]);
                
                $db->commit();
                echo json_encode(['success' => true, 'message' => '问卷删除成功']);
                
            } catch (Exception $e) {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => '删除失败：' . $e->getMessage()]);
            }
            exit;
            
        case 'publish_questionnaire':
            $id = intval($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => '无效的问卷ID']);
                exit;
            }
            
            try {
                $stmt = $db->prepare("UPDATE questionnaires SET status = 2, published_at = NOW() WHERE id = ?");
                $stmt->execute([$id]);
                
                // 生成访问链接
                $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'];
                $path = dirname($_SERVER['REQUEST_URI']);
                $access_url = $protocol . '://' . $host . str_replace('/admin', '', $path) . '/test_session.php?questionnaire_id=' . $id;
                
                echo json_encode([
                    'success' => true, 
                    'message' => '问卷发布成功！', 
                    'access_url' => $access_url
                ]);
                
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '发布失败：' . $e->getMessage()]);
            }
            exit;
    }
}

// 获取价值观类型
$value_types = [];
try {
    $stmt = $db->query("SELECT * FROM value_types WHERE status = 1 ORDER BY sort_order");
    $value_types = $stmt->fetchAll();
} catch (Exception $e) {
    $error = '获取价值观类型失败：' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRAP问卷组卷系统</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Microsoft YaHei', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            line-height: 1.6;
        }
        
        /* 顶部导航栏 */
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: 0 8px 32px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .navbar-container {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
        }
        
        .navbar-brand {
            font-size: 24px;
            font-weight: 700;
            padding: 20px 0;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .navbar-nav {
            display: flex;
            list-style: none;
            gap: 5px;
        }
        
        .nav-link {
            display: block;
            padding: 12px 20px;
            color: #555;
            text-decoration: none;
            transition: all 0.3s ease;
            border-radius: 12px;
            font-weight: 500;
            font-size: 14px;
        }
        
        .nav-link:hover, .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
            color: #555;
            font-weight: 500;
        }
        
        .logout-btn {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 25px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .logout-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(255, 107, 107, 0.4);
        }
        
        /* 主要内容 */
        .main-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 40px 30px;
        }
        
        /* 标签页 */
        .tabs {
            display: flex;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 8px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        
        .tab-btn {
            flex: 1;
            padding: 15px 25px;
            border: none;
            background: transparent;
            color: #666;
            font-size: 16px;
            font-weight: 600;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .tab-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* 问卷创建区域 */
        .questionnaire-builder {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            height: calc(100vh - 200px);
        }
        
        .builder-section {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            backdrop-filter: blur(20px);
        }
        
        .section-title {
            font-size: 20px;
            font-weight: 700;
            color: #333;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* 表单样式 */
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
            font-size: 14px;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: white;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        /* 词汇选择区域 */
        .vocabulary-section {
            margin-bottom: 25px;
        }
        
        .vocabulary-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .vocabulary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 10px;
            max-height: 200px;
            overflow-y: auto;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        
        .vocabulary-item {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }
        
        .vocabulary-item:hover {
            border-color: #667eea;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.2);
        }
        
        .vocabulary-item.selected {
            border-color: #667eea;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .vocabulary-content {
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 8px;
        }
        
        .add-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .add-btn:hover {
            background: #218838;
        }
        
        /* 题目列表区域 */
        .question-list {
            overflow-y: auto;
            max-height: calc(100vh - 400px);
        }
        
        .question-card {
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            position: relative;
        }
        
        .question-card:hover {
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            transform: translateY(-3px);
        }
        
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f8f9fa;
        }
        
        .question-number {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 8px 16px;
            border-radius: 25px;
            font-size: 14px;
            font-weight: 600;
        }
        
        .remove-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .remove-btn:hover {
            background: #c82333;
            transform: scale(1.05);
        }
        
        .question-content {
            display: grid;
            gap: 12px;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 10px;
            border-left: 4px solid #667eea;
        }
        
        .question-label {
            font-weight: 600;
            color: #495057;
            min-width: 80px;
            margin-right: 15px;
            font-size: 13px;
        }
        
        .question-value {
            flex: 1;
            color: #333;
            font-weight: 500;
        }
        
        .answer-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .answer-similar {
            background: #d4edda;
            color: #155724;
        }
        
        .answer-opposite {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* 按钮样式 */
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(40, 167, 69, 0.4);
        }
        
        /* 空状态 */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }
        
        .empty-state h3 {
            font-size: 18px;
            margin-bottom: 10px;
            color: #999;
        }
        
        .empty-state p {
            font-size: 14px;
            color: #aaa;
        }
        
        /* 问卷列表 */
        .questionnaire-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 25px;
        }
        
        .questionnaire-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            backdrop-filter: blur(20px);
            transition: all 0.3s ease;
        }
        
        .questionnaire-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 25px 50px rgba(0,0,0,0.15);
        }
        
        .questionnaire-title {
            font-size: 18px;
            font-weight: 700;
            color: #333;
            margin-bottom: 10px;
        }
        
        .questionnaire-meta {
            font-size: 12px;
            color: #666;
            margin-bottom: 15px;
        }
        
        .questionnaire-info {
            display: grid;
            gap: 8px;
            margin-bottom: 20px;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
        }
        
        .info-label {
            font-weight: 500;
            color: #666;
        }
        
        .info-value {
            font-weight: 600;
            color: #333;
        }
        
        .questionnaire-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        
        /* 响应式设计 */
        @media (max-width: 1200px) {
            .questionnaire-builder {
                grid-template-columns: 1fr;
                gap: 20px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 20px 15px;
            }
            
            .questionnaire-grid {
                grid-template-columns: 1fr;
            }
            
            .vocabulary-grid {
                grid-template-columns: 1fr;
            }
        }
        
        /* 消息提示 */
        .message {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 20px;
            border-radius: 10px;
            color: white;
            font-weight: 500;
            z-index: 1000;
            animation: slideIn 0.3s ease;
        }
        
        .message.success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }
        
        .message.error {
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
        }
        
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
    </style>
</head>
<body>
    <!-- 顶部导航栏 -->
    <nav class="navbar">
        <div class="navbar-container">
            <div class="navbar-brand">🧠 IRAP 问卷组卷系统</div>
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a href="index.php" class="nav-link">🏠 首页</a>
                </li>
                <li class="nav-item">
                    <a href="questionnaire_builder.php" class="nav-link active">📝 问卷组卷</a>
                </li>
                <li class="nav-item">
                    <a href="vocabulary.php" class="nav-link">📚 词汇管理</a>
                </li>
                <li class="nav-item">
                    <a href="value_types.php" class="nav-link">🎯 价值观管理</a>
                </li>
                <li class="nav-item">
                    <a href="data_analysis.php" class="nav-link">📊 数据分析</a>
                </li>
            </ul>
            <div class="user-info">
                <span>👤 <?php echo htmlspecialchars($_SESSION['admin_name']); ?></span>
                <a href="logout.php" class="logout-btn">退出登录</a>
            </div>
        </div>
    </nav>
    
    <!-- 主要内容 -->
    <div class="main-content">
        <!-- 标签页 -->
        <div class="tabs">
            <button class="tab-btn active" onclick="switchTab('create')">📝 创建问卷</button>
            <button class="tab-btn" onclick="switchTab('list')">📋 问卷列表</button>
        </div>
        
        <!-- 创建问卷标签页 -->
        <div id="create-tab" class="tab-content active">
            <div class="questionnaire-builder">
                <!-- 左侧：词汇选择和问卷信息 -->
                <div class="builder-section">
                    <h2 class="section-title">📋 问卷信息</h2>
                    
                    <!-- 问卷基本信息 -->
                    <div class="form-group">
                        <label class="form-label">问卷名称 *</label>
                        <input type="text" id="questionnaire-name" class="form-control" placeholder="请输入问卷名称">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">问卷描述</label>
                        <textarea id="questionnaire-description" class="form-control" rows="3" placeholder="请输入问卷描述"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">价值观类型 *</label>
                        <select id="questionnaire-value-type" class="form-control" onchange="loadVocabulary()">
                            <option value="">请选择价值观类型</option>
                            <?php foreach ($value_types as $type): ?>
                                <option value="<?php echo $type['id']; ?>"><?php echo htmlspecialchars($type['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <div class="form-group">
                            <label class="form-label">阶段类型 *</label>
                            <select id="stage-type" class="form-control">
                                <option value="">请选择</option>
                                <option value="practice">练习阶段</option>
                                <option value="formal">正式测试</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">任务类型 *</label>
                            <select id="task-type" class="form-control">
                                <option value="">请选择</option>
                                <option value="consistent">一致任务</option>
                                <option value="inconsistent">不一致任务</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">阶段编号 *</label>
                        <input type="number" id="stage-number" class="form-control" min="1" max="8" placeholder="1-8">
                    </div>
                    
                    <!-- 词汇选择区域 -->
                    <div id="vocabulary-container" style="display: none;">
                        <h3 class="section-title" style="margin-top: 30px;">📚 选择词汇</h3>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header">
                                <span>🎯 目标词</span>
                                <span class="word-count" id="target-count">0 个</span>
                            </div>
                            <div class="vocabulary-grid" id="target-vocabulary"></div>
                        </div>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header">
                                <span>🏞️ 背景词</span>
                                <span class="word-count" id="background-count">0 个</span>
                            </div>
                            <div class="vocabulary-grid" id="background-vocabulary"></div>
                        </div>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header">
                                <span>👍 好属性词</span>
                                <span class="word-count" id="good-count">0 个</span>
                            </div>
                            <div class="vocabulary-grid" id="good-vocabulary"></div>
                        </div>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header">
                                <span>👎 坏属性词</span>
                                <span class="word-count" id="bad-count">0 个</span>
                            </div>
                            <div class="vocabulary-grid" id="bad-vocabulary"></div>
                        </div>
                        
                        <button class="btn btn-primary" onclick="addQuestionFromSelection()" style="width: 100%; margin-top: 20px;">
                            ➕ 添加题目
                        </button>
                    </div>
                </div>
                
                <!-- 右侧：题目列表 -->
                <div class="builder-section">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
                        <h2 class="section-title">📝 题目列表 (<span id="question-count">0</span>)</h2>
                        <button class="btn btn-success" onclick="saveQuestionnaire()">💾 保存问卷</button>
                    </div>
                    
                    <div class="question-list" id="question-container">
                        <div class="empty-state">
                            <h3>还没有添加题目</h3>
                            <p>请从左侧选择词汇组合成题目</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- 问卷列表标签页 -->
        <div id="list-tab" class="tab-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
                <h2 class="section-title">📋 问卷列表</h2>
                <button class="btn btn-primary" onclick="loadQuestionnaires()">🔄 刷新列表</button>
            </div>
            
            <div class="questionnaire-grid" id="questionnaire-list">
                <div class="empty-state">
                    <h3>正在加载问卷列表...</h3>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // 全局变量
        let currentQuestions = [];
        let selectedWords = {
            target: null,
            background: null,
            attribute: null
        };
        
        // 标签页切换
        function switchTab(tabName) {
            // 更新标签按钮状态
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            // 更新内容显示
            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            document.getElementById(tabName + '-tab').classList.add('active');
            
            // 如果切换到列表标签页，加载问卷列表
            if (tabName === 'list') {
                loadQuestionnaires();
            }
        }
        
        // 加载词汇
        function loadVocabulary() {
            const valueTypeId = document.getElementById('questionnaire-value-type').value;
            if (!valueTypeId) {
                document.getElementById('vocabulary-container').style.display = 'none';
                return;
            }
            
            document.getElementById('vocabulary-container').style.display = 'block';
            
            // 加载各类型词汇
            const wordTypes = [
                { type: 'target', container: 'target-vocabulary', count: 'target-count' },
                { type: 'background', container: 'background-vocabulary', count: 'background-count' },
                { type: 'attribute_good', container: 'good-vocabulary', count: 'good-count' },
                { type: 'attribute_bad', container: 'bad-vocabulary', count: 'bad-count' }
            ];
            
            wordTypes.forEach(wordType => {
                fetch('questionnaire_builder_new.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=get_vocabulary&value_type_id=${valueTypeId}&word_type=${wordType.type}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        renderVocabulary(data.data, wordType.container, wordType.count, wordType.type);
                    }
                })
                .catch(error => {
                    console.error('加载词汇失败:', error);
                });
            });
        }
        
        // 渲染词汇
        function renderVocabulary(vocabulary, containerId, countId, wordType) {
            const container = document.getElementById(containerId);
            const countElement = document.getElementById(countId);
            
            countElement.textContent = vocabulary.length + ' 个';
            
            container.innerHTML = vocabulary.map(word => `
                <div class="vocabulary-item" onclick="selectWord(${word.id}, '${word.content}', '${wordType}', this)">
                    <div class="vocabulary-content">${word.content}</div>
                    <button class="add-btn">选择</button>
                </div>
            `).join('');
        }
        
        // 选择词汇
        function selectWord(id, content, type, element) {
            // 清除同类型的其他选择
            const container = element.parentElement;
            container.querySelectorAll('.vocabulary-item').forEach(item => {
                item.classList.remove('selected');
                item.querySelector('.add-btn').textContent = '选择';
            });
            
            // 选中当前词汇
            element.classList.add('selected');
            element.querySelector('.add-btn').textContent = '已选';
            
            // 保存选择
            if (type === 'target') {
                selectedWords.target = { id, content };
            } else if (type === 'background') {
                selectedWords.background = { id, content };
            } else if (type === 'attribute_good' || type === 'attribute_bad') {
                selectedWords.attribute = { id, content, type };
            }
        }
        
        // 从选择的词汇组成题目
        function addQuestionFromSelection() {
            if (!selectedWords.target || !selectedWords.background || !selectedWords.attribute) {
                showMessage('请选择完整的词汇组合（目标词、背景词、属性词）', 'error');
                return;
            }
            
            const question = {
                target_word_id: selectedWords.target.id,
                target_word: selectedWords.target.content,
                background_word_id: selectedWords.background.id,
                background_word: selectedWords.background.content,
                attribute_word_id: selectedWords.attribute.id,
                attribute_word: selectedWords.attribute.content,
                correct_answer: selectedWords.attribute.type === 'attribute_good' ? 'similar' : 'opposite'
            };
            
            currentQuestions.push(question);
            renderQuestions();
            
            // 清空选择状态
            clearSelectionState();
            
            showMessage(`✅ 题目添加成功！第${currentQuestions.length}题已创建`, 'success');
        }
        
        // 清空选择状态
        function clearSelectionState() {
            document.querySelectorAll('.vocabulary-item.selected').forEach(item => {
                item.classList.remove('selected');
                item.querySelector('.add-btn').textContent = '选择';
            });
            
            selectedWords = {
                target: null,
                background: null,
                attribute: null
            };
        }
        
        // 渲染题目列表
        function renderQuestions() {
            const container = document.getElementById('question-container');
            const countElement = document.getElementById('question-count');
            
            countElement.textContent = currentQuestions.length;
            
            if (currentQuestions.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <h3>还没有添加题目</h3>
                        <p>请从左侧选择词汇组合成题目</p>
                    </div>
                `;
                return;
            }
            
            container.innerHTML = currentQuestions.map((question, index) => `
                <div class="question-card">
                    <div class="question-header">
                        <div class="question-number">第 ${index + 1} 题</div>
                        <button class="remove-btn" onclick="removeQuestion(${index})">
                            🗑️ 删除
                        </button>
                    </div>
                    <div class="question-content">
                        <div class="question-row">
                            <span class="question-label">目标词:</span>
                            <span class="question-value">${question.target_word}</span>
                        </div>
                        <div class="question-row">
                            <span class="question-label">背景词:</span>
                            <span class="question-value">${question.background_word}</span>
                        </div>
                        <div class="question-row">
                            <span class="question-label">属性词:</span>
                            <span class="question-value">${question.attribute_word}</span>
                        </div>
                        <div class="question-row">
                            <span class="question-label">正确答案:</span>
                            <span class="answer-badge ${question.correct_answer === 'similar' ? 'answer-similar' : 'answer-opposite'}">
                                ${question.correct_answer === 'similar' ? '相似' : '相反'}
                            </span>
                        </div>
                    </div>
                </div>
            `).join('');
        }
        
        // 删除题目
        function removeQuestion(index) {
            if (confirm('确定要删除这个题目吗？')) {
                currentQuestions.splice(index, 1);
                renderQuestions();
                showMessage('题目删除成功', 'success');
            }
        }
        
        // 保存问卷
        function saveQuestionnaire() {
            const name = document.getElementById('questionnaire-name').value.trim();
            const description = document.getElementById('questionnaire-description').value.trim();
            const valueTypeId = document.getElementById('questionnaire-value-type').value;
            const stageType = document.getElementById('stage-type').value;
            const taskType = document.getElementById('task-type').value;
            const stageNumber = document.getElementById('stage-number').value;
            
            if (!name || !valueTypeId || !stageType || !taskType || !stageNumber) {
                showMessage('请填写所有必填字段', 'error');
                return;
            }
            
            if (currentQuestions.length === 0) {
                showMessage('请至少添加一个题目', 'error');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'save_questionnaire');
            formData.append('name', name);
            formData.append('description', description);
            formData.append('value_type_id', valueTypeId);
            formData.append('stage_type', stageType);
            formData.append('task_type', taskType);
            formData.append('stage_number', stageNumber);
            formData.append('questions', JSON.stringify(currentQuestions));
            
            fetch('questionnaire_builder_new.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    // 清空表单
                    document.getElementById('questionnaire-name').value = '';
                    document.getElementById('questionnaire-description').value = '';
                    document.getElementById('questionnaire-value-type').value = '';
                    document.getElementById('stage-type').value = '';
                    document.getElementById('task-type').value = '';
                    document.getElementById('stage-number').value = '';
                    currentQuestions = [];
                    renderQuestions();
                    document.getElementById('vocabulary-container').style.display = 'none';
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('网络错误', 'error');
            });
        }
        
        // 加载问卷列表
        function loadQuestionnaires() {
            fetch('questionnaire_builder_new.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_questionnaires'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    renderQuestionnaires(data.data);
                } else {
                    showMessage('获取问卷列表失败: ' + data.message, 'error');
                }
            })
            .catch(error => {
                console.error('网络错误:', error);
                showMessage('网络错误: ' + error.message, 'error');
            });
        }
        
        // 渲染问卷列表
        function renderQuestionnaires(questionnaires) {
            const container = document.getElementById('questionnaire-list');
            
            if (questionnaires.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <h3>还没有创建问卷</h3>
                        <p>点击"创建问卷"标签页开始创建</p>
                    </div>
                `;
                return;
            }
            
            container.innerHTML = questionnaires.map(questionnaire => `
                <div class="questionnaire-card">
                    <div class="questionnaire-title">${questionnaire.name}</div>
                    <div class="questionnaire-meta">
                        创建者: ${questionnaire.created_by} | 创建时间: ${questionnaire.created_at}
                    </div>
                    
                    <div class="questionnaire-info">
                        <div class="info-row">
                            <span class="info-label">价值观:</span>
                            <span class="info-value">${questionnaire.value_type_name || '未知'}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">阶段:</span>
                            <span class="info-value">${questionnaire.stage_type === 'practice' ? '练习阶段' : '正式测试'} 第${questionnaire.stage_number}阶段</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">任务:</span>
                            <span class="info-value">${questionnaire.task_type === 'consistent' ? '一致任务' : '不一致任务'}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">题目数:</span>
                            <span class="info-value">${questionnaire.question_count} 题</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">状态:</span>
                            <span class="info-value ${questionnaire.status == 2 ? 'text-success' : 'text-warning'}">
                                ${questionnaire.status == 2 ? '已发布' : '草稿'}
                            </span>
                        </div>
                    </div>
                    
                    <div class="questionnaire-actions">
                        <button class="btn btn-primary btn-sm" onclick="viewQuestionnaire(${questionnaire.id})">
                            👁️ 查看
                        </button>
                        ${questionnaire.status != 2 ? `
                            <button class="btn btn-success btn-sm" onclick="publishQuestionnaire(${questionnaire.id})">
                                🚀 发布
                            </button>
                        ` : ''}
                        <button class="btn btn-danger btn-sm" onclick="deleteQuestionnaire(${questionnaire.id})">
                            🗑️ 删除
                        </button>
                    </div>
                </div>
            `).join('');
        }
        
        // 查看问卷详情
        function viewQuestionnaire(id) {
            // 这里可以实现查看问卷详情的功能
            showMessage('查看问卷功能开发中...', 'info');
        }
        
        // 发布问卷
        function publishQuestionnaire(id) {
            if (!confirm('确定要发布这个问卷吗？发布后学生就可以访问测试了。')) {
                return;
            }
            
            fetch('questionnaire_builder_new.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=publish_questionnaire&id=${id}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    loadQuestionnaires();
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('发布问卷失败:', error);
                showMessage('发布问卷失败', 'error');
            });
        }
        
        // 删除问卷
        function deleteQuestionnaire(id) {
            if (!confirm('确定要删除这个问卷吗？此操作不可恢复！')) {
                return;
            }
            
            fetch('questionnaire_builder_new.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=delete_questionnaire&id=${id}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    loadQuestionnaires();
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('删除问卷失败:', error);
                showMessage('删除问卷失败', 'error');
            });
        }
        
        // 显示消息
        function showMessage(message, type) {
            const messageDiv = document.createElement('div');
            messageDiv.className = `message ${type}`;
            messageDiv.textContent = message;
            document.body.appendChild(messageDiv);
            
            setTimeout(() => {
                messageDiv.remove();
            }, 3000);
        }
        
        // 页面加载完成后初始化
        document.addEventListener('DOMContentLoaded', function() {
            // 默认加载问卷列表
            loadQuestionnaires();
        });
    </script>
</body>
</html>