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
                $stmt = $db->prepare("INSERT INTO questionnaires (name, description, value_type_id, stage_type, task_type, stage_number, total_questions, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $description, $value_type_id, $stage_type, $task_type, $stage_number, count($questions), $_SESSION['admin_id']]);
                $questionnaire_id = $db->lastInsertId();
                
                // 插入问卷题目
                $stmt = $db->prepare("INSERT INTO questionnaire_questions (questionnaire_id, target_word_id, background_word_id, attribute_word_id, correct_answer, question_order) VALUES (?, ?, ?, ?, ?, ?)");
                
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
                echo json_encode(['success' => true, 'message' => '问卷创建成功']);
                
            } catch (Exception $e) {
                $db->rollBack();
                echo json_encode(['success' => false, 'message' => '保存失败: ' . $e->getMessage()]);
            }
            exit;
            
        case 'get_questionnaires':
            $sql = "SELECT q.*, vt.name as value_type_name, au.name as creator_name 
                    FROM questionnaires q 
                    LEFT JOIN value_types vt ON q.value_type_id = vt.id 
                    LEFT JOIN admin_users au ON q.created_by = au.id 
                    ORDER BY q.created_at DESC";
            $stmt = $db->query($sql);
            $questionnaires = $stmt->fetchAll();
            
            echo json_encode(['success' => true, 'data' => $questionnaires]);
            exit;
            
        case 'get_questionnaire_detail':
            $id = $_POST['id'] ?? '';
            if (empty($id)) {
                echo json_encode(['success' => false, 'message' => '无效的问卷ID']);
                exit;
            }
            
            try {
                // 获取问卷基本信息
                $stmt = $db->prepare("SELECT q.*, vt.name as value_type_name FROM questionnaires q LEFT JOIN value_types vt ON q.value_type_id = vt.id WHERE q.id = ?");
                $stmt->execute([$id]);
                $questionnaire = $stmt->fetch();
                
                if (!$questionnaire) {
                    echo json_encode(['success' => false, 'message' => '问卷不存在']);
                    exit;
                }
                
                // 获取问卷题目详情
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
                $stmt->execute([$id]);
                $questions = $stmt->fetchAll();
                
                $questionnaire['questions'] = $questions;
                
                echo json_encode(['success' => true, 'data' => $questionnaire]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '获取问卷详情失败: ' . $e->getMessage()]);
            }
            exit;
            
        case 'publish_questionnaire':
            $id = $_POST['id'] ?? '';
            if (empty($id)) {
                echo json_encode(['success' => false, 'message' => '无效的问卷ID']);
                exit;
            }
            
            try {
                // 更新问卷状态为已发布
                $stmt = $db->prepare("UPDATE questionnaires SET status = 2 WHERE id = ?");
                $stmt->execute([$id]);
                
                // 生成访问链接
                $access_url = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . "/../test.php?questionnaire_id=" . $id;
                
                echo json_encode([
                    'success' => true, 
                    'message' => '问卷发布成功',
                    'access_url' => $access_url
                ]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '发布失败: ' . $e->getMessage()]);
            }
            exit;
            
        case 'delete_questionnaire':
            $id = $_POST['id'] ?? '';
            if (empty($id)) {
                echo json_encode(['success' => false, 'message' => '无效的问卷ID']);
                exit;
            }
            
            try {
                $stmt = $db->prepare("DELETE FROM questionnaires WHERE id = ?");
                $stmt->execute([$id]);
                echo json_encode(['success' => true, 'message' => '问卷删除成功']);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '删除失败: ' . $e->getMessage()]);
            }
            exit;
    }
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
    <title>问卷组卷系统 - IRAP管理后台</title>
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
        
        .header {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            padding: 20px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .header-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .back-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .back-btn:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .tabs {
            display: flex;
            background: white;
            border-radius: 10px 10px 0 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .tab {
            flex: 1;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            border-bottom: 3px solid transparent;
        }
        
        .tab.active {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
        }
        
        .tab:hover:not(.active) {
            background: #f8f9fa;
        }
        
        .tab-content {
            background: white;
            border-radius: 0 0 10px 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            min-height: 600px;
        }
        
        .tab-pane {
            display: none;
            padding: 30px;
        }
        
        .tab-pane.active {
            display: block;
        }
        
        /* 组卷界面样式 */
        .builder-container {
            display: flex;
            gap: 30px;
            height: 70vh;
        }
        
        .question-bank {
            flex: 1;
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            overflow-y: auto;
        }
        
        .questionnaire-area {
            flex: 1;
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            display: flex;
            flex-direction: column;
        }
        
        .section-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 20px;
            color: #333;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-row {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .form-group {
            flex: 1;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            color: #333;
            font-weight: 500;
        }
        
        .form-group select,
        .form-group input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .vocabulary-section {
            margin-bottom: 20px;
        }
        
        .vocabulary-header {
            background: #4a7c59;
            color: white;
            padding: 10px 15px;
            border-radius: 6px;
            margin-bottom: 10px;
            font-weight: 500;
        }
        
        .vocabulary-list {
            max-height: 150px;
            overflow-y: auto;
            border: 1px solid #e9ecef;
            border-radius: 6px;
        }
        
        .vocabulary-item {
            padding: 10px 15px;
            border-bottom: 1px solid #f1f3f4;
            cursor: pointer;
            transition: background 0.3s;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .vocabulary-item:hover {
            background: #f8f9fa;
        }
        
        .vocabulary-item:last-child {
            border-bottom: none;
        }
        
        .add-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 4px 8px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .add-btn:hover {
            background: #218838;
            transform: scale(1.05);
        }
        
        .add-btn:active {
            transform: scale(0.95);
        }
        
        /* 选择状态样式 */
        .vocabulary-item.selected {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            transform: translateX(5px);
            box-shadow: 0 2px 8px rgba(74, 124, 89, 0.3);
        }
        
        .vocabulary-item.selected::before {
            content: "✓";
            position: absolute;
            left: -10px;
            top: 50%;
            transform: translateY(-50%);
            background: #28a745;
            color: white;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: bold;
        }
        
        .vocabulary-item.selected .add-btn {
            background: #ffc107;
            color: #212529;
        }
        
        .vocabulary-item.selected .add-btn:hover {
            background: #e0a800;
        }
        
        /* 选择进度样式 */
        .selection-progress {
            background: linear-gradient(135deg, #f0f8f0 0%, #e8f5e8 100%);
            border: 2px solid #4a7c59;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes slideInRight {
            from { opacity: 0; transform: translateX(20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        
        .vocabulary-item {
            transition: all 0.3s ease;
        }
        
        .vocabulary-item:hover {
            transform: translateX(3px);
        }
        
        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .progress-header h4 {
            color: #2c5530;
            margin: 0;
            font-size: 16px;
        }
        
        .clear-selection {
            background: #dc3545;
            color: white;
            border: none;
            padding: 4px 8px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            transition: all 0.3s;
        }
        
        .clear-selection:hover {
            background: #c82333;
            transform: scale(1.05);
        }
        
        .progress-items {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 10px;
            margin-bottom: 10px;
        }
        
        .progress-item {
            background: white;
            padding: 8px 12px;
            border-radius: 6px;
            border-left: 4px solid #ddd;
            transition: all 0.3s;
        }
        
        .progress-item.completed {
            border-left-color: #4a7c59;
            background: #f0f8f0;
        }
        
        .progress-label {
            font-weight: 500;
            color: #666;
            font-size: 12px;
        }
        
        .progress-value {
            display: block;
            color: #333;
            font-size: 13px;
            margin-top: 2px;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .progress-tip {
            background: #fff3cd;
            color: #856404;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 12px;
            text-align: center;
        }
        
        .progress-tip.ready {
            background: #d4edda;
            color: #155724;
        }
        
        /* 词汇分类颜色 */
        .vocabulary-header.target {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
        }
        
        .vocabulary-header.background {
            background: linear-gradient(135deg, #8b4513 0%, #a0522d 100%);
        }
        
        .vocabulary-header.attribute-good {
            background: linear-gradient(135deg, #228b22 0%, #32cd32 100%);
        }
        
        .vocabulary-header.attribute-bad {
            background: linear-gradient(135deg, #cd853f 0%, #daa520 100%);
        }
        
        .word-count {
            background: rgba(255,255,255,0.2);
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
        }
        
        .questionnaire-info {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
        }
        
        .question-list {
            flex: 1;
            background: white;
            border-radius: 8px;
            padding: 20px;
            border: 1px solid #e9ecef;
            overflow-y: auto;
        }
        
        .question-item {
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            position: relative;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
        }
        
        .question-item:hover {
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transform: translateY(-2px);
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
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            display: inline-block;
        }
        
        .question-content {
            margin: 0;
            padding: 0;
        }
        
        .question-row {
            display: flex;
            align-items: center;
            margin-bottom: 12px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 8px;
            font-size: 14px;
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
            padding: 4px 12px;
            border-radius: 15px;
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
        
        .remove-question {
            background: #dc3545;
            color: white;
            border: none;
            padding: 6px 10px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .remove-question:hover {
            background: #c82333;
            transform: scale(1.05);
        }
        
        .remove-question::before {
            content: '🗑️';
            font-size: 12px;
        }
        
        .save-questionnaire {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 500;
            margin-top: 20px;
        }
        
        .save-questionnaire:hover {
            transform: translateY(-2px);
        }
        
        .empty-state {
            text-align: center;
            color: #666;
            padding: 40px;
        }
        
        /* 问卷列表样式 */
        .questionnaire-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
        }
        
        .questionnaire-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .questionnaire-card:hover {
            transform: translateY(-5px);
        }
        
        .questionnaire-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .questionnaire-title {
            font-size: 18px;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
        }
        
        .questionnaire-meta {
            font-size: 12px;
            color: #666;
        }
        
        .questionnaire-actions {
            display: flex;
            gap: 8px;
        }
        
        .btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            transition: all 0.3s;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .questionnaire-info-item {
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .info-label {
            font-weight: 500;
            color: #666;
            display: inline-block;
            width: 80px;
        }
        
        .stage-badge {
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 11px;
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
            background: #f8d7da;
            color: #721c24;
        }
        
        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 6px;
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1001;
            min-width: 300px;
        }
        
        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        /* 模态框样式 */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
            animation: fadeIn 0.3s ease;
        }
        
        .modal-content {
            background: white;
            border-radius: 12px;
            max-width: 800px;
            max-height: 90vh;
            width: 90%;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            animation: slideInModal 0.3s ease;
        }
        
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            border-radius: 12px 12px 0 0;
        }
        
        .modal-header h3 {
            margin: 0;
            font-size: 1.2em;
        }
        
        .close-btn {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.3s;
        }
        
        .close-btn:hover {
            background-color: rgba(255, 255, 255, 0.2);
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .questionnaire-info h4 {
            color: #333;
            margin-bottom: 15px;
            font-size: 1.3em;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .info-item label {
            font-weight: bold;
            color: #666;
            font-size: 0.9em;
        }
        
        .info-item span {
            color: #333;
            padding: 8px 12px;
            background: #f8f9fa;
            border-radius: 6px;
            border-left: 3px solid #4a7c59;
        }
        
        .status-badge {
            display: inline-block !important;
            padding: 4px 12px !important;
            border-radius: 20px !important;
            font-size: 0.8em !important;
            font-weight: bold !important;
            border: none !important;
        }
        
        .status-badge.published {
            background: #d4edda !important;
            color: #155724 !important;
        }
        
        .status-badge.draft {
            background: #fff3cd !important;
            color: #856404 !important;
        }
        
        .questions-list {
            margin-top: 20px;
        }
        
        .questions-list h5 {
            color: #333;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #eee;
        }
        
        .question-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid #4a7c59;
        }
        
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .question-number {
            font-weight: bold;
            color: #2c5530;
        }
        
        .correct-answer {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8em;
            font-weight: bold;
        }
        
        .correct-answer.similar {
            background: #d4edda;
            color: #155724;
        }
        
        .correct-answer.opposite {
            background: #f8d7da;
            color: #721c24;
        }
        
        .question-content {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .word-pair {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .target-word, .background-word {
            padding: 8px 12px;
            border-radius: 6px;
            font-weight: bold;
        }
        
        .target-word {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
        }
        
        .background-word {
            background: linear-gradient(135deg, #8b4513 0%, #a0522d 100%);
            color: white;
        }
        
        .vs {
            font-weight: bold;
            color: #666;
            font-size: 1.1em;
        }
        
        .attribute-word {
            padding: 8px 12px;
            border-radius: 6px;
            font-weight: bold;
            align-self: flex-start;
        }
        
        .attribute-word.good {
            background: linear-gradient(135deg, #228b22 0%, #32cd32 100%);
            color: white;
        }
        
        .attribute-word.bad {
            background: linear-gradient(135deg, #cd853f 0%, #daa520 100%);
            color: white;
        }
        
        .success-info {
            text-align: center;
        }
        
        .access-url {
            margin: 20px 0;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .access-url input {
            flex: 1;
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 6px;
            font-family: monospace;
            background: #f8f9fa;
        }
        
        .access-url button {
            padding: 10px 15px;
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            transition: transform 0.2s;
        }
        
        .access-url button:hover {
            transform: translateY(-2px);
        }
        
        .qr-code-placeholder {
            margin-top: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px dashed #ddd;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideInModal {
            from {
                opacity: 0;
                transform: translateY(-50px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
    </style>
</head>
<body>
    <!-- 统一导航栏 -->
    <?php include 'includes/navbar.php'; ?>
    
    <div class="main-container">
        <div class="tabs">
            <div class="tab active" onclick="switchTab('builder')">
                📝 创建问卷
            </div>
            <div class="tab" onclick="switchTab('list')">
                📋 问卷列表
            </div>
        </div>
        
        <div class="tab-content">
            <!-- 创建问卷标签页 -->
            <div class="tab-pane active" id="builder-pane">
                <div class="builder-container">
                    <!-- 左侧题库 -->
                    <div class="question-bank">
                        <div class="section-title">
                            🏦 题库
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label>价值观类型</label>
                                <select id="bank-value-type" onchange="loadVocabulary()">
                                    <option value="">请选择价值观</option>
                                    <?php foreach ($value_types as $vt): ?>
                                        <option value="<?php echo $vt['id']; ?>"><?php echo htmlspecialchars($vt['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <!-- 选择进度提示 -->
                        <div class="selection-progress" id="selection-progress" style="display: none;">
                            <div class="progress-header">
                                <h4>🎯 当前选择进度</h4>
                                <button class="clear-selection" onclick="clearSelection()">清空选择</button>
                            </div>
                            <div class="progress-items">
                                <div class="progress-item" id="progress-target">
                                    <span class="progress-label">目标词:</span>
                                    <span class="progress-value">未选择</span>
                                </div>
                                <div class="progress-item" id="progress-background">
                                    <span class="progress-label">背景词:</span>
                                    <span class="progress-value">未选择</span>
                                </div>
                                <div class="progress-item" id="progress-attribute">
                                    <span class="progress-label">属性词:</span>
                                    <span class="progress-value">未选择</span>
                                </div>
                            </div>
                            <div class="progress-tip" id="progress-tip">
                                请选择一个目标词、一个背景词和一个属性词来组成题目
                            </div>
                        </div>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header target">
                                <span>🎯 目标词</span>
                                <span class="word-count" id="target-count">0</span>
                            </div>
                            <div class="vocabulary-list" id="target-words"></div>
                        </div>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header background">
                                <span>🏞️ 背景词</span>
                                <span class="word-count" id="background-count">0</span>
                            </div>
                            <div class="vocabulary-list" id="background-words"></div>
                        </div>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header attribute-good">
                                <span>👍 属性词(好)</span>
                                <span class="word-count" id="attribute-good-count">0</span>
                            </div>
                            <div class="vocabulary-list" id="attribute-good-words"></div>
                        </div>
                        
                        <div class="vocabulary-section">
                            <div class="vocabulary-header attribute-bad">
                                <span>👎 属性词(坏)</span>
                                <span class="word-count" id="attribute-bad-count">0</span>
                            </div>
                            <div class="vocabulary-list" id="attribute-bad-words"></div>
                        </div>
                    </div>
                    
                    <!-- 右侧问卷区域 -->
                    <div class="questionnaire-area">
                        <div class="section-title">
                            📋 问卷设计
                        </div>
                        
                        <div class="questionnaire-info">
                            <div class="form-row">
                                <div class="form-group">
                                    <label>问卷名称 *</label>
                                    <input type="text" id="questionnaire-name" placeholder="请输入问卷名称">
                                </div>
                                <div class="form-group">
                                    <label>价值观类型 *</label>
                                    <select id="questionnaire-value-type">
                                        <option value="">请选择价值观</option>
                                        <?php foreach ($value_types as $vt): ?>
                                            <option value="<?php echo $vt['id']; ?>"><?php echo htmlspecialchars($vt['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label>阶段类型 *</label>
                                    <select id="stage-type">
                                        <option value="">请选择阶段类型</option>
                                        <option value="practice">练习阶段</option>
                                        <option value="formal">正式测试</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>任务类型 *</label>
                                    <select id="task-type">
                                        <option value="">请选择任务类型</option>
                                        <option value="consistent">一致任务</option>
                                        <option value="inconsistent">不一致任务</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>阶段编号 *</label>
                                    <input type="number" id="stage-number" min="1" max="8" placeholder="1-8">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>问卷描述</label>
                                <input type="text" id="questionnaire-description" placeholder="请输入问卷描述（可选）">
                            </div>
                        </div>
                        
                        <div class="question-list">
                            <div class="section-title">
                                📝 题目列表 (<span id="question-count">0</span>)
                            </div>
                            <div id="question-container">
                                <div class="empty-state">
                                    <p>还没有添加题目</p>
                                    <p>请从左侧题库中选择词汇组合成题目</p>
                                </div>
                            </div>
                        </div>
                        
                        <button class="save-questionnaire" onclick="saveQuestionnaire()">
                            💾 保存问卷
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- 问卷列表标签页 -->
            <div class="tab-pane" id="list-pane">
                <div class="section-title">
                    📋 已创建的问卷
                    <button onclick="loadQuestionnaires()" style="margin-left: 20px; padding: 5px 10px; background: #4a7c59; color: white; border: none; border-radius: 4px; cursor: pointer;">
                        🔄 刷新列表
                    </button>
                </div>
                <div class="questionnaire-grid" id="questionnaire-grid">
                    <div style="text-align: center; padding: 40px; color: #666;">
                        <p>正在加载问卷列表...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        let currentQuestions = [];
        let vocabularyData = {
            target: [],
            background: [],
            attribute_good: [],
            attribute_bad: []
        };
        
        // 切换标签页
        function switchTab(tabName) {
            // 更新标签状态
            document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-pane').forEach(pane => pane.classList.remove('active'));
            
            event.target.classList.add('active');
            document.getElementById(tabName + '-pane').classList.add('active');
            
            // 如果切换到列表页，加载问卷列表
            if (tabName === 'list') {
                loadQuestionnaires();
            }
        }
        
        // 加载词汇
        function loadVocabulary() {
            const valueTypeId = document.getElementById('bank-value-type').value;
            if (!valueTypeId) {
                clearVocabulary();
                return;
            }
            
            const wordTypes = ['target', 'background', 'attribute_good', 'attribute_bad'];
            
            wordTypes.forEach(wordType => {
                fetch('questionnaire_builder.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=get_vocabulary&value_type_id=${valueTypeId}&word_type=${wordType}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        vocabularyData[wordType] = data.data;
                        renderVocabulary(wordType, data.data);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                });
            });
        }
        
        // 渲染词汇列表
        function renderVocabulary(wordType, vocabulary) {
            const containerId = wordType.replace('_', '-') + '-words';
            const container = document.getElementById(containerId);
            const countElement = document.getElementById(wordType.replace('_', '-') + '-count');
            
            // 更新计数
            if (countElement) {
                countElement.textContent = vocabulary.length;
            }
            
            if (vocabulary.length === 0) {
                container.innerHTML = '<div style="padding: 10px; text-align: center; color: #666;">暂无词汇</div>';
                return;
            }
            
            container.innerHTML = vocabulary.map(word => {
                const isSelected = isWordSelected(wordType, word.id);
                return `
                    <div class="vocabulary-item ${isSelected ? 'selected' : ''}" data-word-type="${wordType}" data-word-id="${word.id}">
                        <span>${word.content}</span>
                        <button class="add-btn" onclick="selectWord('${wordType}', ${word.id}, '${word.content.replace(/'/g, "\\'")}')">
                            ${isSelected ? '已选择' : '选择'}
                        </button>
                    </div>
                `;
            }).join('');
        }
        
        // 检查词汇是否已被选择
        function isWordSelected(wordType, wordId) {
            if (wordType === 'attribute_good' || wordType === 'attribute_bad') {
                return selectedWords.attribute && selectedWords.attribute.id == wordId;
            } else {
                return selectedWords[wordType] && selectedWords[wordType].id == wordId;
            }
        }
        
        // 清空词汇列表
        function clearVocabulary() {
            const containers = ['target-words', 'background-words', 'attribute-good-words', 'attribute-bad-words'];
            const counts = ['target-count', 'background-count', 'attribute-good-count', 'attribute-bad-count'];
            
            containers.forEach(id => {
                document.getElementById(id).innerHTML = '<div style="padding: 10px; text-align: center; color: #666;">请先选择价值观类型</div>';
            });
            
            // 重置计数
            counts.forEach(id => {
                const countElement = document.getElementById(id);
                if (countElement) {
                    countElement.textContent = '0';
                }
            });
            
            // 清空选择状态
            clearSelectionState();
        }
        
        // 选择词汇（用于组题）
        let selectedWords = {
            target: null,
            background: null,
            attribute: null
        };
        
        function selectWord(wordType, wordId, wordContent) {
            // 如果已经选择了同类型的词汇，先清除之前的选择
            if (wordType === 'attribute_good' || wordType === 'attribute_bad') {
                // 清除之前选择的属性词的视觉状态
                if (selectedWords.attribute) {
                    const prevSelected = document.querySelector(`[data-word-id="${selectedWords.attribute.id}"]`);
                    if (prevSelected) {
                        prevSelected.classList.remove('selected');
                        const btn = prevSelected.querySelector('.add-btn');
                        if (btn) btn.textContent = '选择';
                    }
                }
                
                selectedWords.attribute = {
                    id: wordId,
                    content: wordContent,
                    type: wordType
                };
            } else {
                // 清除之前选择的同类型词汇的视觉状态
                if (selectedWords[wordType]) {
                    const prevSelected = document.querySelector(`[data-word-id="${selectedWords[wordType].id}"]`);
                    if (prevSelected) {
                        prevSelected.classList.remove('selected');
                        const btn = prevSelected.querySelector('.add-btn');
                        if (btn) btn.textContent = '选择';
                    }
                }
                
                selectedWords[wordType] = {
                    id: wordId,
                    content: wordContent
                };
            }
            
            // 更新当前选择的视觉状态
            const currentItem = document.querySelector(`[data-word-id="${wordId}"]`);
            if (currentItem) {
                currentItem.classList.add('selected');
                const btn = currentItem.querySelector('.add-btn');
                if (btn) btn.textContent = '已选择';
            }
            
            // 更新选择进度
            updateSelectionProgress();
            
            // 检查是否可以组成题目
            if (selectedWords.target && selectedWords.background && selectedWords.attribute) {
                // 自动组题并显示成功提示
                setTimeout(() => {
                    addQuestionFromSelection();
                }, 500); // 延迟500ms让用户看到选择完成的状态
            }
        }
        
        // 更新选择进度显示
        function updateSelectionProgress() {
            const progressDiv = document.getElementById('selection-progress');
            const targetProgress = document.getElementById('progress-target');
            const backgroundProgress = document.getElementById('progress-background');
            const attributeProgress = document.getElementById('progress-attribute');
            const progressTip = document.getElementById('progress-tip');
            
            // 显示进度区域
            if (selectedWords.target || selectedWords.background || selectedWords.attribute) {
                progressDiv.style.display = 'block';
            }
            
            // 更新目标词进度
            if (selectedWords.target) {
                targetProgress.classList.add('completed');
                targetProgress.querySelector('.progress-value').textContent = selectedWords.target.content;
            } else {
                targetProgress.classList.remove('completed');
                targetProgress.querySelector('.progress-value').textContent = '未选择';
            }
            
            // 更新背景词进度
            if (selectedWords.background) {
                backgroundProgress.classList.add('completed');
                backgroundProgress.querySelector('.progress-value').textContent = selectedWords.background.content;
            } else {
                backgroundProgress.classList.remove('completed');
                backgroundProgress.querySelector('.progress-value').textContent = '未选择';
            }
            
            // 更新属性词进度
            if (selectedWords.attribute) {
                attributeProgress.classList.add('completed');
                const attrType = selectedWords.attribute.type === 'attribute_good' ? '(好)' : '(坏)';
                attributeProgress.querySelector('.progress-value').textContent = selectedWords.attribute.content + ' ' + attrType;
            } else {
                attributeProgress.classList.remove('completed');
                attributeProgress.querySelector('.progress-value').textContent = '未选择';
            }
            
            // 更新提示信息
            const completedCount = [selectedWords.target, selectedWords.background, selectedWords.attribute].filter(Boolean).length;
            if (completedCount === 3) {
                progressTip.textContent = '✅ 选择完成！正在自动组成题目...';
                progressTip.classList.add('ready');
            } else {
                const remaining = ['目标词', '背景词', '属性词'].filter((_, index) => 
                    ![selectedWords.target, selectedWords.background, selectedWords.attribute][index]
                );
                progressTip.textContent = `还需要选择：${remaining.join('、')}`;
                progressTip.classList.remove('ready');
            }
        }
        
        // 清空选择
        function clearSelection() {
            // 清除视觉状态
            document.querySelectorAll('.vocabulary-item.selected').forEach(item => {
                item.classList.remove('selected');
                const btn = item.querySelector('.add-btn');
                if (btn) btn.textContent = '选择';
            });
            
            // 清空选择数据
            selectedWords = {
                target: null,
                background: null,
                attribute: null
            };
            
            // 隐藏进度区域
            document.getElementById('selection-progress').style.display = 'none';
            
            showMessage('已清空选择', 'success');
        }
        
        // 从选择的词汇组成题目
        function addQuestionFromSelection() {
            // 先保存属性类型，避免清空后无法访问
            const attrType = selectedWords.attribute.type === 'attribute_good' ? '好' : '坏';
            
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
            
            // 显示成功消息
            showMessage(`✅ 题目添加成功！第${currentQuestions.length}题已创建 (属性: ${attrType})`, 'success');
            
            // 添加题目成功的动画效果
            const questionContainer = document.getElementById('question-container');
            const lastQuestion = questionContainer.lastElementChild;
            if (lastQuestion && lastQuestion.classList.contains('question-item')) {
                lastQuestion.style.animation = 'slideInRight 0.5s ease';
            }
        }
        
        // 清空选择状态（不显示消息）
        function clearSelectionState() {
            // 清除视觉状态
            document.querySelectorAll('.vocabulary-item.selected').forEach(item => {
                item.classList.remove('selected');
                const btn = item.querySelector('.add-btn');
                if (btn) btn.textContent = '选择';
            });
            
            // 清空选择数据
            selectedWords = {
                target: null,
                background: null,
                attribute: null
            };
            
            // 隐藏进度区域
            document.getElementById('selection-progress').style.display = 'none';
        }
        
        // 渲染题目列表
        function renderQuestions() {
            const container = document.getElementById('question-container');
            const countElement = document.getElementById('question-count');
            
            countElement.textContent = currentQuestions.length;
            
            if (currentQuestions.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <p>还没有添加题目</p>
                        <p>请从左侧题库中选择词汇组合成题目</p>
                    </div>
                `;
                return;
            }
            
            container.innerHTML = currentQuestions.map((question, index) => `
                <div class="question-item">
                    <div class="question-header">
                        <div class="question-number">第 ${index + 1} 题</div>
                        <button class="remove-question" onclick="removeQuestion(${index})" title="删除题目">删除</button>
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
            currentQuestions.splice(index, 1);
            renderQuestions();
        }
        
        // 保存问卷
        function saveQuestionnaire() {
            const name = document.getElementById('questionnaire-name').value.trim();
            const description = document.getElementById('questionnaire-description').value.trim();
            const valueTypeId = document.getElementById('questionnaire-value-type').value;
            const stageType = document.getElementById('stage-type').value;
            const taskType = document.getElementById('task-type').value;
            const stageNumber = document.getElementById('stage-number').value;
            
            // 详细的字段验证
            const missingFields = [];
            if (!name) missingFields.push('问卷名称');
            if (!valueTypeId) missingFields.push('价值观类型');
            if (!stageType) missingFields.push('阶段类型');
            if (!taskType) missingFields.push('任务类型');
            if (!stageNumber) missingFields.push('阶段编号');
            
            if (missingFields.length > 0) {
                showMessage(`请填写以下必填字段：${missingFields.join('、')}`, 'error');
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
            
            fetch('questionnaire_builder.php', {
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
            console.log('正在加载问卷列表...');
            fetch('questionnaire_builder.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=get_questionnaires'
            })
            .then(response => response.json())
            .then(data => {
                console.log('问卷列表数据:', data);
                if (data.success) {
                    console.log('找到问卷数量:', data.data.length);
                    renderQuestionnaires(data.data);
                } else {
                    console.error('获取问卷列表失败:', data.message);
                    showMessage('获取问卷列表失败: ' + (data.message || '未知错误'), 'error');
                }
            })
            .catch(error => {
                console.error('网络错误:', error);
                showMessage('网络错误: ' + error.message, 'error');
            });
        }
        
        // 渲染问卷列表
        function renderQuestionnaires(questionnaires) {
            const container = document.getElementById('questionnaire-grid');
            
            if (questionnaires.length === 0) {
                container.innerHTML = `
                    <div style="grid-column: 1 / -1; text-align: center; padding: 60px; color: #666;">
                        <h3>还没有创建问卷</h3>
                        <p>点击"创建问卷"标签开始创建您的第一个问卷</p>
                    </div>
                `;
                return;
            }
            
            container.innerHTML = questionnaires.map(questionnaire => `
                <div class="questionnaire-card">
                    <div class="questionnaire-header">
                        <div>
                            <div class="questionnaire-title">${questionnaire.name}</div>
                            <div class="questionnaire-meta">
                                创建者: ${questionnaire.creator_name || '未知'} | 
                                创建时间: ${new Date(questionnaire.created_at).toLocaleDateString()}
                            </div>
                        </div>
                        <div class="questionnaire-actions">
                            <button class="btn btn-primary" onclick="viewQuestionnaire(${questionnaire.id})" style="background: #007bff; margin-right: 5px;">查看</button>
                            <button class="btn btn-success" onclick="publishQuestionnaire(${questionnaire.id})" style="background: #28a745; margin-right: 5px;">发布</button>
                            <button class="btn btn-danger" onclick="deleteQuestionnaire(${questionnaire.id})">删除</button>
                        </div>
                    </div>
                    
                    <div class="questionnaire-info-item">
                        <span class="info-label">价值观:</span>
                        ${questionnaire.value_type_name}
                    </div>
                    
                    <div class="questionnaire-info-item">
                        <span class="info-label">阶段:</span>
                        <span class="stage-badge stage-${questionnaire.stage_type}">
                            ${questionnaire.stage_type === 'practice' ? '练习阶段' : '正式测试'}
                        </span>
                        第${questionnaire.stage_number}阶段
                    </div>
                    
                    <div class="questionnaire-info-item">
                        <span class="info-label">任务:</span>
                        <span class="stage-badge task-${questionnaire.task_type}">
                            ${questionnaire.task_type === 'consistent' ? '一致任务' : '不一致任务'}
                        </span>
                    </div>
                    
                    <div class="questionnaire-info-item">
                        <span class="info-label">题目数:</span>
                        ${questionnaire.total_questions} 题
                    </div>
                    
                    ${questionnaire.description ? `
                        <div class="questionnaire-info-item">
                            <span class="info-label">描述:</span>
                            ${questionnaire.description}
                        </div>
                    ` : ''}
                </div>
            `).join('');
        }
        
        // 查看问卷详情
        function viewQuestionnaire(id) {
            fetch('questionnaire_builder.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=get_questionnaire_detail&id=${id}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showQuestionnaireDetail(data.data);
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('获取问卷详情失败:', error);
                showMessage('获取问卷详情失败', 'error');
            });
        }
        
        // 显示问卷详情模态框
        function showQuestionnaireDetail(questionnaire) {
            const modal = document.createElement('div');
            modal.className = 'modal-overlay';
            modal.innerHTML = `
                <div class="modal-content">
                    <div class="modal-header">
                        <h3>📋 问卷详情</h3>
                        <button class="close-btn" onclick="closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="questionnaire-info">
                            <h4>${questionnaire.name}</h4>
                            <div class="info-grid">
                                <div class="info-item">
                                    <label>价值观类型:</label>
                                    <span>${questionnaire.value_type_name}</span>
                                </div>
                                <div class="info-item">
                                    <label>阶段类型:</label>
                                    <span>${questionnaire.stage_type === 'practice' ? '练习阶段' : '正式测试'}</span>
                                </div>
                                <div class="info-item">
                                    <label>任务类型:</label>
                                    <span>${questionnaire.task_type === 'consistent' ? '一致任务' : '不一致任务'}</span>
                                </div>
                                <div class="info-item">
                                    <label>阶段编号:</label>
                                    <span>${questionnaire.stage_number}</span>
                                </div>
                                <div class="info-item">
                                    <label>题目数量:</label>
                                    <span>${questionnaire.questions.length} 题</span>
                                </div>
                                <div class="info-item">
                                    <label>状态:</label>
                                    <span class="status-badge ${questionnaire.status == 2 ? 'published' : 'draft'}">
                                        ${questionnaire.status == 2 ? '已发布' : '草稿'}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="questions-list">
                            <h5>📝 题目列表</h5>
                            ${questionnaire.questions.map((q, index) => `
                                <div class="question-item">
                                    <div class="question-header">
                                        <span class="question-number">第 ${index + 1} 题</span>
                                        <span class="correct-answer ${q.correct_answer === 'similar' ? 'similar' : 'opposite'}">
                                            正确答案: ${q.correct_answer === 'similar' ? '相似' : '相反'}
                                        </span>
                                    </div>
                                    <div class="question-content">
                                        <div class="word-pair">
                                            <span class="target-word">🎯 ${q.target_word}</span>
                                            <span class="vs">VS</span>
                                            <span class="background-word">🏞️ ${q.background_word}</span>
                                        </div>
                                        <div class="attribute-word ${q.attribute_type === 'attribute_good' ? 'good' : 'bad'}">
                                            ${q.attribute_type === 'attribute_good' ? '👍' : '👎'} ${q.attribute_word}
                                        </div>
                                    </div>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
        }
        
        // 发布问卷
        function publishQuestionnaire(id) {
            if (!confirm('确定要发布这个问卷吗？发布后学生就可以访问测试了。')) {
                return;
            }
            
            fetch('questionnaire_builder.php', {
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
                    // 显示访问链接
                    showPublishSuccess(data.access_url);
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
        
        // 显示发布成功信息
        function showPublishSuccess(accessUrl) {
            const modal = document.createElement('div');
            modal.className = 'modal-overlay';
            modal.innerHTML = `
                <div class="modal-content">
                    <div class="modal-header">
                        <h3>🎉 问卷发布成功</h3>
                        <button class="close-btn" onclick="closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="success-info">
                            <p>问卷已成功发布！学生可以通过以下方式访问测试：</p>
                            <div class="access-url">
                                <label>📎 访问链接：</label>
                                <input type="text" value="${accessUrl}" readonly onclick="this.select()">
                                <button onclick="copyToClipboard('${accessUrl}')">📋 复制链接</button>
                            </div>
                            <div class="qr-code-section">
                                <label>📱 扫码访问：</label>
                                <div id="qrcode-container" style="text-align: center; margin: 20px 0; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                    <div id="qrcode-loading" style="color: #666; font-size: 14px;">正在生成二维码...</div>
                                    <div id="qrcode" style="display: none; margin: 10px auto;"></div>
                                    <div id="qrcode-fallback" style="display: none; margin: 10px auto;">
                                        <img id="qrcode-img" style="width: 200px; height: 200px; border: 1px solid #ddd; padding: 10px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);" />
                                    </div>
                                </div>
                                <p style="font-size: 12px; color: #666; margin-top: 10px; text-align: center;">
                                    💡 学生可以用手机扫描此二维码直接访问测试
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
            
            // 生成二维码
            generateQRCode(accessUrl);
        }
        
        // 生成二维码函数
        function generateQRCode(url) {
            const qrcodeDiv = document.getElementById('qrcode');
            const loadingDiv = document.getElementById('qrcode-loading');
            const fallbackDiv = document.getElementById('qrcode-fallback');
            const fallbackImg = document.getElementById('qrcode-img');
            
            // 尝试加载QRCode.js库
            const script = document.createElement('script');
            script.onload = function() {
                try {
                    // 清空容器
                    qrcodeDiv.innerHTML = '';
                    
                    // 生成二维码
                    new QRCode(qrcodeDiv, {
                        text: url,
                        width: 200,
                        height: 200,
                        colorDark: "#000000",
                        colorLight: "#ffffff",
                        correctLevel: QRCode.CorrectLevel.M
                    });
                    
                    // 显示二维码，隐藏加载提示
                    loadingDiv.style.display = 'none';
                    qrcodeDiv.style.display = 'block';
                    fallbackDiv.style.display = 'none';
                } catch (error) {
                    console.error('QRCode.js生成失败:', error);
                    useQRCodeFallback(url);
                }
            };
            
            script.onerror = function() {
                console.error('QRCode.js加载失败，使用备用方案');
                useQRCodeFallback(url);
            };
            
            // 尝试多个CDN
            const cdns = [
                'https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js',
                'https://unpkg.com/qrcodejs@1.0.0/qrcode.min.js',
                'https://cdn.bootcdn.net/ajax/libs/qrcodejs/1.0.0/qrcode.min.js'
            ];
            
            let cdnIndex = 0;
            function tryLoadScript() {
                if (cdnIndex < cdns.length) {
                    script.src = cdns[cdnIndex];
                    document.head.appendChild(script);
                    cdnIndex++;
                } else {
                    useQRCodeFallback(url);
                }
            }
            
            tryLoadScript();
        }
        
        // 备用二维码生成方案
        function useQRCodeFallback(url) {
            const loadingDiv = document.getElementById('qrcode-loading');
            const qrcodeDiv = document.getElementById('qrcode');
            const fallbackDiv = document.getElementById('qrcode-fallback');
            const fallbackImg = document.getElementById('qrcode-img');
            
            // 使用在线API生成二维码
            const qrApiUrl = `https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=${encodeURIComponent(url)}`;
            
            fallbackImg.onload = function() {
                loadingDiv.style.display = 'none';
                qrcodeDiv.style.display = 'none';
                fallbackDiv.style.display = 'block';
            };
            
            fallbackImg.onerror = function() {
                loadingDiv.innerHTML = '❌ 二维码生成失败<br><small>请复制链接手动分享</small>';
            };
            
            fallbackImg.src = qrApiUrl;
        }
        
        // 复制到剪贴板
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(() => {
                showMessage('链接已复制到剪贴板', 'success');
            }).catch(() => {
                showMessage('复制失败，请手动复制', 'error');
            });
        }
        
        // 关闭模态框
        function closeModal() {
            const modal = document.querySelector('.modal-overlay');
            if (modal) {
                modal.remove();
            }
        }
        
        // 删除问卷
        function deleteQuestionnaire(id) {
            if (!confirm('确定要删除这个问卷吗？此操作不可恢复！')) return;
            
            fetch('questionnaire_builder.php', {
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
                console.error('Error:', error);
                showMessage('网络错误', 'error');
            });
        }
        
        // 显示消息
        function showMessage(message, type) {
            // 移除现有消息
            const existingMessage = document.querySelector('.message');
            if (existingMessage) {
                existingMessage.remove();
            }
            
            const messageDiv = document.createElement('div');
            messageDiv.className = `message ${type}`;
            messageDiv.textContent = message;
            document.body.appendChild(messageDiv);
            
            // 3秒后自动移除
            setTimeout(() => {
                messageDiv.remove();
            }, 3000);
        }
        
        // 页面加载完成后初始化
        document.addEventListener('DOMContentLoaded', function() {
            clearVocabulary();
        });
    </script>
</body>
</html>