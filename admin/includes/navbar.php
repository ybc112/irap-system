<?php
// 确保session已启动
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 获取当前页面文件名，用于高亮当前页面
$current_page = basename($_SERVER['PHP_SELF']);
?>

<style>
/* 统一导航栏样式 */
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
    background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    text-decoration: none;
}

.navbar-nav {
    display: flex;
    list-style: none;
    gap: 5px;
    margin: 0;
    padding: 0;
}

.nav-item {
    list-style: none;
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
    background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(74, 124, 89, 0.3);
}

.user-info {
    display: flex;
    align-items: center;
    gap: 15px;
    color: #555;
    font-weight: 500;
}

.logout-btn {
    background: linear-gradient(135deg, #d2691e 0%, #cd853f 100%);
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
    box-shadow: 0 8px 25px rgba(210, 105, 30, 0.4);
}

/* 响应式设计 */
@media (max-width: 768px) {
    .navbar-container {
        flex-direction: column;
        padding: 15px 20px;
    }
    
    .navbar-nav {
        margin-top: 15px;
        flex-wrap: wrap;
        justify-content: center;
        gap: 8px;
    }
    
    .nav-link {
        padding: 10px 16px;
        font-size: 13px;
    }
    
    .user-info {
        margin-top: 15px;
        flex-direction: column;
        gap: 10px;
    }
}

@media (max-width: 480px) {
    .navbar-brand {
        font-size: 20px;
    }
    
    .navbar-nav {
        flex-direction: column;
        width: 100%;
        align-items: center;
    }
    
    .nav-link {
        width: 100%;
        text-align: center;
        max-width: 200px;
    }
}
</style>

<!-- 顶部导航栏 -->
<nav class="navbar">
    <div class="navbar-container">
        <a href="index.php" class="navbar-brand">🧠 IRAP 管理系统</a>
        <ul class="navbar-nav">
            <li class="nav-item">
                <a href="index.php" class="nav-link <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>">🏠 首页</a>
            </li>
            <li class="nav-item">
                <a href="auto_generate_questionnaires.php" class="nav-link <?php echo ($current_page == 'auto_generate_questionnaires.php') ? 'active' : ''; ?>">🚀 自动生成</a>
            </li>
            <li class="nav-item">
                <a href="questionnaire_builder.php" class="nav-link <?php echo ($current_page == 'questionnaire_builder.php') ? 'active' : ''; ?>">📝 问卷管理</a>
            </li>
            <li class="nav-item">
                <a href="value_types.php" class="nav-link <?php echo ($current_page == 'value_types.php') ? 'active' : ''; ?>">🎯 价值观</a>
            </li>
            <li class="nav-item">
                <a href="vocabulary.php" class="nav-link <?php echo ($current_page == 'vocabulary.php') ? 'active' : ''; ?>">📚 词汇库</a>
            </li>
            <li class="nav-item">
                <a href="data_analysis.php" class="nav-link <?php echo ($current_page == 'data_analysis.php') ? 'active' : ''; ?>">📊 数据分析</a>
            </li>
        </ul>
        <div class="user-info">
            <span>👤 <?php echo htmlspecialchars($_SESSION['admin_name'] ?? '管理员'); ?></span>
            <a href="logout.php" class="logout-btn">退出登录</a>
        </div>
    </div>
</nav>