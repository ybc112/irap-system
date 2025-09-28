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
        $stmt = $db->prepare("DELETE FROM value_types WHERE id = ?");
        $stmt->execute([$_GET['id']]);
        $message = '价值观删除成功';
    } catch (Exception $e) {
        $error = '删除失败: ' . $e->getMessage();
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $sort_order = intval($_POST['sort_order'] ?? 0);
    
    if (empty($name)) {
        $error = '请输入价值观名称';
    } else {
        try {
            if (empty($id)) {
                // 添加新价值观
                $stmt = $db->prepare("INSERT INTO value_types (name, description, sort_order) VALUES (?, ?, ?)");
                $stmt->execute([$name, $description, $sort_order]);
                $message = '价值观添加成功';
            } else {
                // 更新价值观
                $stmt = $db->prepare("UPDATE value_types SET name = ?, description = ?, sort_order = ? WHERE id = ?");
                $stmt->execute([$name, $description, $sort_order, $id]);
                $message = '价值观更新成功';
            }
        } catch (Exception $e) {
            $error = '操作失败: ' . $e->getMessage();
        }
    }
}

// 获取价值观列表
$stmt = $db->query("SELECT * FROM value_types ORDER BY sort_order, id");
$value_types = $stmt->fetchAll();

// 获取编辑的价值观信息
$edit_value_type = null;
if (isset($_GET['edit']) && $_GET['edit']) {
    $stmt = $db->prepare("SELECT * FROM value_types WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_value_type = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>价值观管理 - IRAP管理后台</title>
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
        
        .header-content {
            max-width: 1200px;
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
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .card-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
        }
        
        .card-body {
            padding: 20px;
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
            background: linear-gradient(135deg, #1e3a21 0%, #3a6142 100%);
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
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
            background: #f8f9fa;
            font-weight: 500;
            color: #333;
        }
        
        .table tr:hover {
            background: #f8f9fa;
        }
        
        .actions {
            display: flex;
            gap: 8px;
        }
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-active {
            background: #e8f5e8;
            color: #2e7d32;
        }
        
        .status-inactive {
            background: #ffebee;
            color: #c62828;
        }
    </style>
</head>
<body>
    <!-- 统一导航栏 -->
    <?php include 'includes/navbar.php'; ?>
    
    <div class="container">
        <?php if ($message): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <!-- 添加/编辑表单 -->
        <div class="card">
            <div class="card-header">
                <h3><?php echo $edit_value_type ? '编辑价值观' : '添加价值观'; ?></h3>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <?php if ($edit_value_type): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_value_type['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="name">价值观名称 *</label>
                            <input type="text" name="name" id="name" required 
                                   value="<?php echo $edit_value_type ? htmlspecialchars($edit_value_type['name']) : ''; ?>"
                                   placeholder="请输入价值观名称">
                        </div>
                        
                        <div class="form-group">
                            <label for="sort_order">排序</label>
                            <input type="number" name="sort_order" id="sort_order" 
                                   value="<?php echo $edit_value_type ? $edit_value_type['sort_order'] : 0; ?>" 
                                   min="0" placeholder="排序号">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">描述</label>
                        <textarea name="description" id="description" placeholder="请输入价值观描述"><?php echo $edit_value_type ? htmlspecialchars($edit_value_type['description']) : ''; ?></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-success">
                            <?php echo $edit_value_type ? '更新价值观' : '添加价值观'; ?>
                        </button>
                        <?php if ($edit_value_type): ?>
                            <a href="value_types.php" class="btn btn-primary">取消编辑</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- 价值观列表 -->
        <div class="card">
            <div class="card-header">
                <h3>价值观列表</h3>
            </div>
            <div class="card-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>名称</th>
                            <th>描述</th>
                            <th>排序</th>
                            <th>状态</th>
                            <th>创建时间</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($value_types as $vt): ?>
                            <tr>
                                <td><?php echo $vt['id']; ?></td>
                                <td><?php echo htmlspecialchars($vt['name']); ?></td>
                                <td><?php echo htmlspecialchars($vt['description']); ?></td>
                                <td><?php echo $vt['sort_order']; ?></td>
                                <td>
                                    <span class="status-badge <?php echo $vt['status'] ? 'status-active' : 'status-inactive'; ?>">
                                        <?php echo $vt['status'] ? '启用' : '禁用'; ?>
                                    </span>
                                </td>
                                <td><?php echo date('Y-m-d H:i', strtotime($vt['created_at'])); ?></td>
                                <td>
                                    <div class="actions">
                                        <a href="?edit=<?php echo $vt['id']; ?>" class="btn btn-primary btn-sm">编辑</a>
                                        <a href="vocabulary.php?value_type=<?php echo $vt['id']; ?>" class="btn btn-primary btn-sm">管理词汇</a>
                                        <a href="?action=delete&id=<?php echo $vt['id']; ?>" 
                                           class="btn btn-danger btn-sm"
                                           onclick="return confirm('确定要删除这个价值观吗？这将同时删除相关的所有词汇！')">删除</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php if (empty($value_types)): ?>
                    <div style="text-align: center; padding: 40px; color: #666;">
                        暂无价值观数据
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>