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

// 处理删除操作
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    try {
        $stmt = $db->prepare("DELETE FROM vocabulary WHERE id = ?");
        $stmt->execute([$_GET['id']]);
        $message = '词汇删除成功';
    } catch (Exception $e) {
        $error = '删除失败: ' . $e->getMessage();
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $value_type_id = $_POST['value_type_id'] ?? '';
    $word_type = $_POST['word_type'] ?? '';
    $content = trim($_POST['content'] ?? '');
    $sort_order = intval($_POST['sort_order'] ?? 0);
    
    if (empty($value_type_id) || empty($word_type) || empty($content)) {
        $error = '请填写所有必填字段';
    } else {
        try {
            if (empty($id)) {
                // 添加新词汇
                $stmt = $db->prepare("INSERT INTO vocabulary (value_type_id, word_type, content, sort_order) VALUES (?, ?, ?, ?)");
                $stmt->execute([$value_type_id, $word_type, $content, $sort_order]);
                $message = '词汇添加成功';
            } else {
                // 更新词汇
                $stmt = $db->prepare("UPDATE vocabulary SET value_type_id = ?, word_type = ?, content = ?, sort_order = ? WHERE id = ?");
                $stmt->execute([$value_type_id, $word_type, $content, $sort_order, $id]);
                $message = '词汇更新成功';
            }
        } catch (Exception $e) {
            $error = '操作失败: ' . $e->getMessage();
        }
    }
}

// 获取筛选参数
$filter_type = $_GET['type'] ?? '';
$filter_value_type = $_GET['value_type'] ?? '';

// 构建查询条件
$where_conditions = ['v.status = 1'];
$params = [];

if ($filter_type) {
    if ($filter_type === 'attribute') {
        $where_conditions[] = "v.word_type IN ('attribute_good', 'attribute_bad')";
    } else {
        $where_conditions[] = "v.word_type = ?";
        $params[] = $filter_type;
    }
}

if ($filter_value_type) {
    $where_conditions[] = "v.value_type_id = ?";
    $params[] = $filter_value_type;
}

$where_clause = implode(' AND ', $where_conditions);

// 获取词汇列表
$sql = "SELECT v.*, vt.name as value_type_name 
        FROM vocabulary v 
        LEFT JOIN value_types vt ON v.value_type_id = vt.id 
        WHERE $where_clause 
        ORDER BY v.value_type_id, v.word_type, v.sort_order";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$vocabularies = $stmt->fetchAll();

// 获取价值观类型列表
$stmt = $db->query("SELECT * FROM value_types WHERE status = 1 ORDER BY sort_order");
$value_types = $stmt->fetchAll();

// 获取编辑的词汇信息
$edit_vocabulary = null;
if (isset($_GET['edit']) && $_GET['edit']) {
    $stmt = $db->prepare("SELECT * FROM vocabulary WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_vocabulary = $stmt->fetch();
}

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
    <title>词汇管理 - IRAP管理后台</title>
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
            padding: 30px 20px;
        }
        
        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 6px;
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
        
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .card-header {
            background: #f8f9fa;
            padding: 20px 30px;
            border-bottom: 1px solid #e9ecef;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-header h3 {
            color: #333;
            margin: 0;
            font-size: 18px;
        }
        
        .card-body {
            padding: 30px;
        }
        
        .filters {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .filter-group label {
            font-size: 14px;
            color: #666;
        }
        
        .filter-group select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 14px;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(44, 85, 48, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.4);
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .form-group label {
            font-weight: 500;
            color: #333;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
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
            border-bottom: 1px solid #eee;
        }
        
        .table th {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            font-weight: 600;
        }
        
        .table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .word-type-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .word-type-target {
            background: #e8f5e8;
            color: #2c5530;
        }
        
        .word-type-background {
            background: #f0f8f0;
            color: #4a7c59;
        }
        
        .word-type-attribute-good {
            background: #d4edda;
            color: #155724;
        }
        
        .word-type-attribute-bad {
            background: #f8d7da;
            color: #721c24;
        }
        
        .actions {
            display: flex;
            gap: 8px;
        }
        
        .content-preview {
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
    </style>
</head>
<body>
    <!-- 统一导航栏 -->
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container" style="max-width: 1200px; margin: 0 auto; padding: 30px 20px;">
        <div style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 30px;">
            <h1 style="color: #333; margin-bottom: 10px; font-size: 28px;">📚 词汇管理</h1>
            <p style="color: #666; font-size: 16px;">管理IRAP测试系统中的词汇库，包括目标词、背景词和属性词</p>
        </div>
        <?php if ($message): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- 添加/编辑表单 -->
        <div class="card">
            <div class="card-header">
                <h3><?php echo $edit_vocabulary ? '编辑词汇' : '添加词汇'; ?></h3>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <?php if ($edit_vocabulary): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_vocabulary['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="value_type_id">价值观类型 *</label>
                            <select name="value_type_id" id="value_type_id" required>
                                <option value="">请选择价值观类型</option>
                                <?php foreach ($value_types as $vt): ?>
                                    <option value="<?php echo $vt['id']; ?>" 
                                            <?php echo ($edit_vocabulary && $edit_vocabulary['value_type_id'] == $vt['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($vt['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="word_type">词汇类型 *</label>
                            <select name="word_type" id="word_type" required>
                                <option value="">请选择词汇类型</option>
                                <?php foreach ($word_type_map as $key => $label): ?>
                                    <option value="<?php echo $key; ?>" 
                                            <?php echo ($edit_vocabulary && $edit_vocabulary['word_type'] == $key) ? 'selected' : ''; ?>>
                                        <?php echo $label; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="sort_order">排序</label>
                            <input type="number" name="sort_order" id="sort_order" 
                                   value="<?php echo $edit_vocabulary ? $edit_vocabulary['sort_order'] : 0; ?>" min="0">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="content">词汇内容 *</label>
                        <textarea name="content" id="content" required placeholder="请输入词汇内容"><?php echo $edit_vocabulary ? htmlspecialchars($edit_vocabulary['content']) : ''; ?></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-success">
                            <?php echo $edit_vocabulary ? '更新词汇' : '添加词汇'; ?>
                        </button>
                        <?php if ($edit_vocabulary): ?>
                            <a href="vocabulary.php" class="btn btn-primary">取消编辑</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- 筛选器 -->
        <div class="card">
            <div class="card-header">
                <h3>词汇列表</h3>
            </div>
            <div class="card-body">
                <div class="filters">
                    <div class="filter-group">
                        <label>价值观类型</label>
                        <select onchange="updateFilter('value_type', this.value)">
                            <option value="">全部价值观</option>
                            <?php foreach ($value_types as $vt): ?>
                                <option value="<?php echo $vt['id']; ?>" 
                                        <?php echo ($filter_value_type == $vt['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($vt['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label>词汇类型</label>
                        <select onchange="updateFilter('type', this.value)">
                            <option value="">全部类型</option>
                            <option value="target" <?php echo ($filter_type == 'target') ? 'selected' : ''; ?>>目标词</option>
                            <option value="background" <?php echo ($filter_type == 'background') ? 'selected' : ''; ?>>背景词</option>
                            <option value="attribute" <?php echo ($filter_type == 'attribute') ? 'selected' : ''; ?>>属性词</option>
                        </select>
                    </div>
                </div>
                
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>价值观</th>
                            <th>类型</th>
                            <th>内容</th>
                            <th>排序</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vocabularies as $vocab): ?>
                            <tr>
                                <td><?php echo $vocab['id']; ?></td>
                                <td><?php echo htmlspecialchars($vocab['value_type_name']); ?></td>
                                <td>
                                    <span class="word-type-badge word-type-<?php echo str_replace('_', '-', $vocab['word_type']); ?>">
                                        <?php echo $word_type_map[$vocab['word_type']]; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="content-preview" title="<?php echo htmlspecialchars($vocab['content']); ?>">
                                        <?php echo htmlspecialchars($vocab['content']); ?>
                                    </div>
                                </td>
                                <td><?php echo $vocab['sort_order']; ?></td>
                                <td>
                                    <div class="actions">
                                        <a href="?edit=<?php echo $vocab['id']; ?>" class="btn btn-primary btn-sm">编辑</a>
                                        <a href="?action=delete&id=<?php echo $vocab['id']; ?>" 
                                           class="btn btn-danger btn-sm"
                                           onclick="return confirm('确定要删除这个词汇吗？')">删除</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php if (empty($vocabularies)): ?>
                    <div style="text-align: center; padding: 40px; color: #666;">
                        暂无词汇数据
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        function updateFilter(param, value) {
            const url = new URL(window.location);
            if (value) {
                url.searchParams.set(param, value);
            } else {
                url.searchParams.delete(param);
            }
            window.location = url;
        }
    </script>
</body>
</html>