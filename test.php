<?php
session_start();
require_once 'config/database.php';

// 检查用户登录状态
if (!isset($_SESSION['user_logged_in']) || $_SESSION['user_logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

// 直接重定向到新的阶段管理系统
header('Location: stage_manager.php');
exit;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRAP测试系统 - 选择测试</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Microsoft YaHei', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
            color: #667eea;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
            color: #333;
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
        .main-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 20px;
        }
        
        .welcome-section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .welcome-section h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .welcome-section p {
            color: #666;
            font-size: 16px;
            line-height: 1.6;
        }
        
        .user-badge {
            display: inline-block;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            margin-top: 15px;
        }
        
        /* 问卷列表 */
        .questionnaires-section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .section-title {
            color: #333;
            margin-bottom: 20px;
            font-size: 24px;
            text-align: center;
        }
        
        .questionnaires-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .questionnaire-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 25px;
            border: 2px solid transparent;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .questionnaire-card:hover {
            border-color: #667eea;
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .questionnaire-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .questionnaire-icon {
            font-size: 24px;
            margin-right: 10px;
        }
        
        .questionnaire-title {
            font-size: 18px;
            font-weight: bold;
            color: #333;
        }
        
        .questionnaire-info {
            margin-bottom: 15px;
        }
        
        .info-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .info-label {
            color: #666;
        }
        
        .info-value {
            color: #333;
            font-weight: 500;
        }
        
        .start-btn {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .start-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .no-questionnaires {
            text-align: center;
            padding: 40px;
            color: #666;
        }
        
        .no-questionnaires h3 {
            margin-bottom: 10px;
            color: #333;
        }
        
        /* 说明区域 */
        .instructions {
            background: #e3f2fd;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
        }
        
        .instructions h3 {
            color: #1976d2;
            margin-bottom: 15px;
            font-size: 20px;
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
            content: "📌";
            position: absolute;
            left: 0;
        }
        
        @media (max-width: 768px) {
            .navbar-container {
                flex-direction: column;
                gap: 10px;
            }
            
            .questionnaires-grid {
                grid-template-columns: 1fr;
            }
            
            .main-content {
                padding: 20px 15px;
            }
        }
    </style>
</head>
<body>
    <!-- 顶部导航 -->
    <nav class="navbar">
        <div class="navbar-container">
            <div class="navbar-brand">📊 IRAP测试系统</div>
            <div class="user-info">
                <span>👤 <?php echo htmlspecialchars($user_name); ?> (<?php echo htmlspecialchars($student_id); ?>)</span>
                <a href="logout.php" class="logout-btn">退出登录</a>
            </div>
        </div>
    </nav>
    
    <!-- 主要内容 -->
    <div class="main-content">
        <!-- 欢迎区域 -->
        <div class="welcome-section">
            <h1>🎯 欢迎参与IRAP测试</h1>
            <p>内隐关系评估程序将帮助我们了解您对不同价值观的内隐态度</p>
            <div class="user-badge">
                当前用户：<?php echo htmlspecialchars($user_name); ?>
            </div>
        </div>
        
        <!-- 测试说明 -->
        <div class="instructions">
            <h3>📋 测试说明</h3>
            <ul>
                <li>每个价值观测试包含8个阶段（2个练习阶段 + 6个正式测试阶段）</li>
                <li>请在安静的环境中完成测试，避免干扰</li>
                <li>看到词汇组合后，请快速判断它们的关系是"相似"还是"相反"</li>
                <li>按"D"键选择左边的关系词，按"K"键选择右边的关系词</li>
                <li>如果答错会出现红色"X"提示，请继续作答直到正确</li>
                <li>系统会自动记录您的反应时间和答题结果</li>
            </ul>
        </div>
        
        <!-- 问卷列表 -->
        <div class="questionnaires-section">
            <h2 class="section-title">🚀 选择测试问卷</h2>
            
            <?php if (empty($questionnaires)): ?>
                <div class="no-questionnaires">
                    <h3>😔 暂无可用测试</h3>
                    <p>管理员还没有发布任何测试问卷，请稍后再试。</p>
                </div>
            <?php else: ?>
                <div class="questionnaires-grid">
                    <?php foreach ($questionnaires as $questionnaire): ?>
                        <div class="questionnaire-card" onclick="startTest(<?php echo $questionnaire['id']; ?>)">
                            <div class="questionnaire-header">
                                <span class="questionnaire-icon">
                                    <?php
                                    $icons = [
                                        '工匠精神的渗透' => '⚙️',
                                        '工程师责任' => '🔧',
                                        '设计伦理' => '📐',
                                        '终身学习' => '📖'
                                    ];
                                    echo $icons[$questionnaire['value_type_name']] ?? '🎯';
                                    ?>
                                </span>
                                <div class="questionnaire-title">
                                    <?php echo htmlspecialchars($questionnaire['name']); ?>
                                </div>
                            </div>
                            
                            <div class="questionnaire-info">
                                <div class="info-item">
                                    <span class="info-label">价值观类型:</span>
                                    <span class="info-value"><?php echo htmlspecialchars($questionnaire['value_type_name']); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">阶段类型:</span>
                                    <span class="info-value">
                                        <?php echo $questionnaire['stage_type'] === 'practice' ? '练习阶段' : '正式测试'; ?>
                                    </span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">任务类型:</span>
                                    <span class="info-value">
                                        <?php echo $questionnaire['task_type'] === 'consistent' ? '一致任务' : '不一致任务'; ?>
                                    </span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">阶段编号:</span>
                                    <span class="info-value">第 <?php echo $questionnaire['stage_number']; ?> 阶段</span>
                                </div>
                            </div>
                            
                            <button class="start-btn" onclick="event.stopPropagation(); startTest(<?php echo $questionnaire['id']; ?>)">
                                🚀 开始测试
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        function startTest(questionnaireId) {
            if (confirm('确定要开始这个测试吗？测试开始后请不要中途退出。')) {
                window.location.href = `test_session.php?questionnaire_id=${questionnaireId}`;
            }
        }
        
        // 防止意外刷新
        window.addEventListener('beforeunload', function(e) {
            // 这里可以添加提醒逻辑
        });
    </script>
</body>
</html>