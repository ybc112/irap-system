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
        case 'get_questions':
            $value_type_id = $_POST['value_type_id'] ?? '';
            $word_type = $_POST['word_type'] ?? '';
            
            $where_conditions = ['v.status = 1'];
            $params = [];
            
            if ($value_type_id) {
                $where_conditions[] = "v.value_type_id = ?";
                $params[] = $value_type_id;
            }
            
            if ($word_type) {
                if ($word_type === 'attribute') {
                    $where_conditions[] = "v.word_type IN ('attribute_good', 'attribute_bad')";
                } else {
                    $where_conditions[] = "v.word_type = ?";
                    $params[] = $word_type;
                }
            }
            
            $where_clause = implode(' AND ', $where_conditions);
            
            $sql = "SELECT v.*, vt.name as value_type_name 
                    FROM vocabulary v 
                    LEFT JOIN value_types vt ON v.value_type_id = vt.id 
                    WHERE $where_clause 
                    ORDER BY v.value_type_id, v.word_type, v.sort_order";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $questions = $stmt->fetchAll();
            
            echo json_encode(['success' => true, 'data' => $questions]);
            exit;
            
        case 'save_question':
            $id = $_POST['id'] ?? '';
            $value_type_id = $_POST['value_type_id'] ?? '';
            $word_type = $_POST['word_type'] ?? '';
            $content = trim($_POST['content'] ?? '');
            $sort_order = intval($_POST['sort_order'] ?? 0);
            
            if (empty($value_type_id) || empty($word_type) || empty($content)) {
                echo json_encode(['success' => false, 'message' => '请填写所有必填字段']);
                exit;
            }
            
            try {
                if (empty($id)) {
                    // 添加新题目
                    $stmt = $db->prepare("INSERT INTO vocabulary (value_type_id, word_type, content, sort_order) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$value_type_id, $word_type, $content, $sort_order]);
                    echo json_encode(['success' => true, 'message' => '题目添加成功']);
                } else {
                    // 更新题目
                    $stmt = $db->prepare("UPDATE vocabulary SET value_type_id = ?, word_type = ?, content = ?, sort_order = ? WHERE id = ?");
                    $stmt->execute([$value_type_id, $word_type, $content, $sort_order, $id]);
                    echo json_encode(['success' => true, 'message' => '题目更新成功']);
                }
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '操作失败: ' . $e->getMessage()]);
            }
            exit;
            
        case 'delete_question':
            $id = $_POST['id'] ?? '';
            if (empty($id)) {
                echo json_encode(['success' => false, 'message' => '无效的题目ID']);
                exit;
            }
            
            try {
                $stmt = $db->prepare("DELETE FROM vocabulary WHERE id = ?");
                $stmt->execute([$id]);
                echo json_encode(['success' => true, 'message' => '题目删除成功']);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => '删除失败: ' . $e->getMessage()]);
            }
            exit;
    }
}

// 获取价值观类型列表
$stmt = $db->query("SELECT * FROM value_types WHERE status = 1 ORDER BY sort_order");
$value_types = $stmt->fetchAll();

// 词汇类型映射
$word_type_map = [
    'target' => '目标词',
    'background' => '背景词',
    'attribute_good' => '属性词(好)',
    'attribute_bad' => '属性词(坏)'
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>题目组卷管理 - IRAP管理后台</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Microsoft YaHei', Arial, sans-serif;
            background: #f5f5f5;
            line-height: 1.6;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
            display: flex;
            gap: 20px;
            height: calc(100vh - 100px);
        }
        
        .sidebar {
            width: 300px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px 10px 0 0;
        }
        
        .sidebar-header h3 {
            font-size: 18px;
        }
        
        .category-group {
            border-bottom: 1px solid #eee;
        }
        
        .category-header {
            padding: 15px 20px;
            background: #f8f9fa;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background 0.3s;
        }
        
        .category-header:hover {
            background: #e9ecef;
        }
        
        .category-header.active {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .category-title {
            font-weight: 500;
            font-size: 16px;
        }
        
        .category-arrow {
            transition: transform 0.3s;
        }
        
        .category-arrow.expanded {
            transform: rotate(90deg);
        }
        
        .category-items {
            display: none;
        }
        
        .category-items.show {
            display: block;
        }
        
        .category-item {
            padding: 12px 40px;
            cursor: pointer;
            transition: background 0.3s;
            border-left: 3px solid transparent;
        }
        
        .category-item:hover {
            background: #f8f9fa;
        }
        
        .category-item.active {
            background: #e3f2fd;
            border-left-color: #1976d2;
            color: #1976d2;
        }
        
        .content-area {
            flex: 1;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
        }
        
        .content-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .content-title {
            font-size: 20px;
            color: #333;
        }
        
        .add-question-btn {
            background: #28a745;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: background 0.3s;
        }
        
        .add-question-btn:hover {
            background: #218838;
        }
        
        .content-body {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
        }
        
        .question-list {
            display: grid;
            gap: 15px;
        }
        
        .question-card {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 20px;
            transition: all 0.3s;
        }
        
        .question-card:hover {
            border-color: #667eea;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.1);
        }
        
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .question-meta {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .question-type-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .type-target {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .type-background {
            background: #f3e5f5;
            color: #7b1fa2;
        }
        
        .type-attribute-good {
            background: #e8f5e8;
            color: #2e7d32;
        }
        
        .type-attribute-bad {
            background: #ffebee;
            color: #c62828;
        }
        
        .question-actions {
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
        
        .btn-edit {
            background: #667eea;
            color: white;
        }
        
        .btn-edit:hover {
            background: #5a6fd8;
        }
        
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        
        .btn-delete:hover {
            background: #c82333;
        }
        
        .question-content {
            font-size: 16px;
            color: #333;
            line-height: 1.6;
            margin-bottom: 10px;
        }
        
        .question-info {
            font-size: 12px;
            color: #666;
            display: flex;
            justify-content: space-between;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }
        
        .empty-state h3 {
            margin-bottom: 10px;
            color: #999;
        }
        
        /* 模态框样式 */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 10px;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-title {
            font-size: 20px;
            color: #333;
        }
        
        .close {
            color: #aaa;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        
        .close:hover {
            color: #000;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }
        
        .modal-footer {
            padding: 20px;
            border-top: 1px solid #eee;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .btn-primary:hover {
            background: #5a6fd8;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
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
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>题目组卷管理</h1>
            <a href="index.php" class="back-btn">返回首页</a>
        </div>
    </div>
    
    <div class="main-container">
        <!-- 左侧分类栏 -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h3>题目分类</h3>
            </div>
            
            <?php foreach ($value_types as $vt): ?>
            <div class="category-group">
                <div class="category-header" onclick="toggleCategory(<?php echo $vt['id']; ?>)">
                    <span class="category-title"><?php echo htmlspecialchars($vt['name']); ?></span>
                    <span class="category-arrow" id="arrow-<?php echo $vt['id']; ?>">▶</span>
                </div>
                <div class="category-items" id="items-<?php echo $vt['id']; ?>">
                    <div class="category-item" onclick="loadQuestions(<?php echo $vt['id']; ?>, 'target')">
                        目标词管理
                    </div>
                    <div class="category-item" onclick="loadQuestions(<?php echo $vt['id']; ?>, 'background')">
                        背景词管理
                    </div>
                    <div class="category-item" onclick="loadQuestions(<?php echo $vt['id']; ?>, 'attribute_good')">
                        属性词(好)管理
                    </div>
                    <div class="category-item" onclick="loadQuestions(<?php echo $vt['id']; ?>, 'attribute_bad')">
                        属性词(坏)管理
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <!-- 右侧内容区 -->
        <div class="content-area">
            <div class="content-header">
                <h2 class="content-title" id="content-title">请选择左侧分类查看题目</h2>
                <button class="add-question-btn" onclick="showAddModal()" style="display: none;" id="add-btn">
                    + 添加题目
                </button>
            </div>
            <div class="content-body">
                <div class="empty-state" id="empty-state">
                    <h3>📝 题目组卷系统</h3>
                    <p>请从左侧选择价值观类型和词汇类型来查看和管理题目</p>
                </div>
                <div class="question-list" id="question-list" style="display: none;"></div>
            </div>
        </div>
    </div>
    
    <!-- 添加/编辑题目模态框 -->
    <div id="questionModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modal-title">添加题目</h3>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <div class="modal-body">
                <form id="questionForm">
                    <input type="hidden" id="question-id" name="id">
                    
                    <div class="form-group">
                        <label for="value-type-select">价值观类型 *</label>
                        <select id="value-type-select" name="value_type_id" required>
                            <option value="">请选择价值观类型</option>
                            <?php foreach ($value_types as $vt): ?>
                                <option value="<?php echo $vt['id']; ?>"><?php echo htmlspecialchars($vt['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="word-type-select">词汇类型 *</label>
                        <select id="word-type-select" name="word_type" required>
                            <option value="">请选择词汇类型</option>
                            <option value="target">目标词</option>
                            <option value="background">背景词</option>
                            <option value="attribute_good">属性词(好)</option>
                            <option value="attribute_bad">属性词(坏)</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="question-content">题目内容 *</label>
                        <textarea id="question-content" name="content" required placeholder="请输入题目内容"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="sort-order">排序</label>
                        <input type="number" id="sort-order" name="sort_order" value="0" min="0" placeholder="排序号">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-secondary" onclick="closeModal()">取消</button>
                <button type="button" class="btn-primary" onclick="saveQuestion()">保存</button>
            </div>
        </div>
    </div>
    
    <script>
        let currentValueType = null;
        let currentWordType = null;
        let currentQuestions = [];
        
        // 切换分类展开/收起
        function toggleCategory(valueTypeId) {
            const items = document.getElementById(`items-${valueTypeId}`);
            const arrow = document.getElementById(`arrow-${valueTypeId}`);
            
            if (items.classList.contains('show')) {
                items.classList.remove('show');
                arrow.classList.remove('expanded');
            } else {
                // 先关闭其他分类
                document.querySelectorAll('.category-items').forEach(item => {
                    item.classList.remove('show');
                });
                document.querySelectorAll('.category-arrow').forEach(arrow => {
                    arrow.classList.remove('expanded');
                });
                document.querySelectorAll('.category-header').forEach(header => {
                    header.classList.remove('active');
                });
                
                // 打开当前分类
                items.classList.add('show');
                arrow.classList.add('expanded');
                arrow.parentElement.classList.add('active');
            }
        }
        
        // 加载题目列表
        function loadQuestions(valueTypeId, wordType) {
            currentValueType = valueTypeId;
            currentWordType = wordType;
            
            // 更新选中状态
            document.querySelectorAll('.category-item').forEach(item => {
                item.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // 更新标题
            const valueTypeName = event.target.closest('.category-group').querySelector('.category-title').textContent;
            const wordTypeMap = {
                'target': '目标词',
                'background': '背景词',
                'attribute_good': '属性词(好)',
                'attribute_bad': '属性词(坏)'
            };
            document.getElementById('content-title').textContent = `${valueTypeName} - ${wordTypeMap[wordType]}`;
            document.getElementById('add-btn').style.display = 'block';
            
            // 发送AJAX请求获取题目
            fetch('question_builder.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=get_questions&value_type_id=${valueTypeId}&word_type=${wordType}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    currentQuestions = data.data;
                    renderQuestions(data.data);
                } else {
                    showMessage('获取题目失败', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('网络错误', 'error');
            });
        }
        
        // 渲染题目列表
        function renderQuestions(questions) {
            const emptyState = document.getElementById('empty-state');
            const questionList = document.getElementById('question-list');
            
            if (questions.length === 0) {
                emptyState.style.display = 'block';
                questionList.style.display = 'none';
                emptyState.innerHTML = `
                    <h3>📝 暂无题目</h3>
                    <p>当前分类下还没有题目，点击"添加题目"按钮开始创建</p>
                `;
                return;
            }
            
            emptyState.style.display = 'none';
            questionList.style.display = 'grid';
            
            const wordTypeMap = {
                'target': { name: '目标词', class: 'type-target' },
                'background': { name: '背景词', class: 'type-background' },
                'attribute_good': { name: '属性词(好)', class: 'type-attribute-good' },
                'attribute_bad': { name: '属性词(坏)', class: 'type-attribute-bad' }
            };
            
            questionList.innerHTML = questions.map(question => `
                <div class="question-card">
                    <div class="question-header">
                        <div class="question-meta">
                            <span class="question-type-badge ${wordTypeMap[question.word_type].class}">
                                ${wordTypeMap[question.word_type].name}
                            </span>
                            <span style="font-size: 12px; color: #666;">ID: ${question.id}</span>
                        </div>
                        <div class="question-actions">
                            <button class="btn btn-edit" onclick="editQuestion(${question.id})">编辑</button>
                            <button class="btn btn-delete" onclick="deleteQuestion(${question.id})">删除</button>
                        </div>
                    </div>
                    <div class="question-content">${question.content}</div>
                    <div class="question-info">
                        <span>排序: ${question.sort_order}</span>
                        <span>${question.value_type_name}</span>
                    </div>
                </div>
            `).join('');
        }
        
        // 显示添加模态框
        function showAddModal() {
            document.getElementById('modal-title').textContent = '添加题目';
            document.getElementById('questionForm').reset();
            document.getElementById('question-id').value = '';
            
            // 设置默认值
            if (currentValueType) {
                document.getElementById('value-type-select').value = currentValueType;
            }
            if (currentWordType) {
                document.getElementById('word-type-select').value = currentWordType;
            }
            
            document.getElementById('questionModal').style.display = 'block';
        }
        
        // 编辑题目
        function editQuestion(id) {
            const question = currentQuestions.find(q => q.id == id);
            if (!question) return;
            
            document.getElementById('modal-title').textContent = '编辑题目';
            document.getElementById('question-id').value = question.id;
            document.getElementById('value-type-select').value = question.value_type_id;
            document.getElementById('word-type-select').value = question.word_type;
            document.getElementById('question-content').value = question.content;
            document.getElementById('sort-order').value = question.sort_order;
            
            document.getElementById('questionModal').style.display = 'block';
        }
        
        // 删除题目
        function deleteQuestion(id) {
            if (!confirm('确定要删除这个题目吗？')) return;
            
            fetch('question_builder.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=delete_question&id=${id}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    // 重新加载题目列表
                    loadQuestions(currentValueType, currentWordType);
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('网络错误', 'error');
            });
        }
        
        // 保存题目
        function saveQuestion() {
            const formData = new FormData(document.getElementById('questionForm'));
            formData.append('action', 'save_question');
            
            fetch('question_builder.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    closeModal();
                    // 重新加载题目列表
                    loadQuestions(currentValueType, currentWordType);
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('网络错误', 'error');
            });
        }
        
        // 关闭模态框
        function closeModal() {
            document.getElementById('questionModal').style.display = 'none';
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
        
        // 点击模态框外部关闭
        window.onclick = function(event) {
            const modal = document.getElementById('questionModal');
            if (event.target == modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>