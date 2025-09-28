<?php
session_start();
require_once 'config/database.php';

$error = '';
$success = '';

// 检查是否是退出登录
if (isset($_GET['logout']) && $_GET['logout'] == '1') {
    $success = '您已成功退出登录';
}

// 处理登录请求
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    
    if (empty($name) || empty($student_id)) {
        $error = '请填写完整的姓名和学号';
    } else {
        try {
            $db = Database::getInstance()->getConnection();
            
            // 检查用户是否已存在
            $stmt = $db->prepare("SELECT * FROM users WHERE student_id = ?");
            $stmt->execute([$student_id]);
            $user = $stmt->fetch();
            
            if ($user) {
                // 用户已存在，更新登录时间
                $stmt = $db->prepare("UPDATE users SET name = ?, last_login = NOW() WHERE student_id = ?");
                $stmt->execute([$name, $student_id]);
                $user_id = $user['id'];
            } else {
                // 创建新用户
                $stmt = $db->prepare("INSERT INTO users (name, student_id, created_at, last_login) VALUES (?, ?, NOW(), NOW())");
                $stmt->execute([$name, $student_id]);
                $user_id = $db->lastInsertId();
            }
            
            // 设置会话
            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_name'] = $name;
            $_SESSION['student_id'] = $student_id;
            $_SESSION['user_logged_in'] = true;
            
            // 重定向到测试页面
            header('Location: test.php');
            exit;
            
        } catch (Exception $e) {
            $error = '登录失败，请稍后重试';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRAP内隐关系评估程序 - 学生登录</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
            color: #333;
        }
        
        .login-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            padding: 40px;
            max-width: 450px;
            width: 90%;
            text-align: center;
        }
        
        .logo {
            font-size: 42px;
            font-weight: bold;
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
        }
        
        .subtitle {
            font-size: 16px;
            color: #666;
            margin-bottom: 30px;
            line-height: 1.5;
        }
        
        .welcome-text {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 30px;
            text-align: left;
        }
        
        .welcome-text h3 {
            color: #333;
            margin-bottom: 10px;
            font-size: 18px;
        }
        
        .welcome-text p {
            color: #666;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 8px;
        }
        
        .login-form {
            text-align: left;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }
        
        .form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
            background: #fff;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #4CAF50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.1);
        }
        
        .form-group input::placeholder {
            color: #adb5bd;
        }
        
        .login-btn {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }
        
        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(76, 175, 80, 0.3);
        }
        
        .login-btn:active {
            transform: translateY(0);
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
            font-size: 14px;
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
            font-size: 14px;
        }
        
        .features-info {
            background: #e8f5e8;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
            text-align: left;
        }
        
        .features-info h4 {
            color: #2E7D32;
            margin-bottom: 12px;
            font-size: 16px;
        }
        
        .features-info ul {
            list-style: none;
            padding: 0;
        }
        
        .features-info li {
            padding: 4px 0;
            color: #333;
            font-size: 13px;
            position: relative;
            padding-left: 20px;
        }
        
        .features-info li:before {
            content: "✓";
            position: absolute;
            left: 0;
            color: #2E7D32;
            font-weight: bold;
        }
        
        @media (max-width: 480px) {
            .login-container {
                padding: 30px 20px;
                margin: 20px;
            }
            
            .logo {
                font-size: 36px;
            }
            
            .subtitle {
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">IRAP</div>
        <div class="subtitle">内隐关系评估程序<br>Implicit Relational Assessment Procedure</div>
        
        <div class="welcome-text">
            <h3>👋 欢迎参与测试</h3>
            <p>本测试将评估您对四个价值观的内隐态度：</p>
            <p>• 工匠精神的渗透 • 工程师责任</p>
            <p>• 设计伦理 • 终身学习</p>
        </div>
        
        <?php if ($error): ?>
            <div class="error-message">
                ❌ <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success-message">
                ✅ <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" class="login-form">
            <div class="form-group">
                <label for="name">👤 姓名</label>
                <input type="text" id="name" name="name" placeholder="请输入您的真实姓名" 
                       value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="student_id">🎓 学号</label>
                <input type="text" id="student_id" name="student_id" placeholder="请输入您的学号" 
                       value="<?php echo htmlspecialchars($_POST['student_id'] ?? ''); ?>" required>
            </div>
            
            <button type="submit" class="login-btn">🚀 开始测试</button>
        </form>
        
        <div class="features-info">
            <h4>📋 测试说明</h4>
            <ul>
                <li>测试时间约15-20分钟</li>
                <li>请在安静环境下完成</li>
                <li>每个价值观包含8个阶段</li>
                <li>请快速且准确地做出判断</li>
                <li>系统会自动记录您的反应时间</li>
            </ul>
        </div>
    </div>
    
    <script>
        // 表单验证
        document.querySelector('.login-form').addEventListener('submit', function(e) {
            const name = document.getElementById('name').value.trim();
            const studentId = document.getElementById('student_id').value.trim();
            
            if (!name || !studentId) {
                e.preventDefault();
                alert('请填写完整的姓名和学号');
                return;
            }
            
            // 学号格式验证（可根据需要调整）
            if (studentId.length < 6) {
                e.preventDefault();
                alert('请输入有效的学号');
                return;
            }
        });
        
        // 自动聚焦到第一个输入框
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('name').focus();
        });
    </script>
</body>
</html>