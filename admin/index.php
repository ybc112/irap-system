<?php
session_start();
require_once '../config/database.php';

// 检查登录状态
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

try {
    $db = Database::getInstance()->getConnection();
    
    // 获取统计数据
    $stats = [];
    
    // 价值观数量
    $stmt = $db->query("SELECT COUNT(*) as count FROM value_types WHERE status = 1");
    $stats['value_types'] = $stmt->fetch()['count'];
    
    // 词汇总数
    $stmt = $db->query("SELECT COUNT(*) as count FROM vocabulary WHERE status = 1");
    $stats['vocabulary'] = $stmt->fetch()['count'];
    
    // 问卷数量
    $stmt = $db->query("SELECT COUNT(*) as count FROM questionnaires");
    $stats['questionnaires'] = $stmt->fetch()['count'];
    
    // 已发布问卷数量
    $stmt = $db->query("SELECT COUNT(*) as count FROM questionnaires WHERE status = 2");
    $stats['published_questionnaires'] = $stmt->fetch()['count'];
    
    // 测试记录数量
    $stmt = $db->query("SELECT COUNT(*) as count FROM test_records");
    $stats['test_records'] = $stmt->fetch()['count'];
    
} catch (Exception $e) {
    $error_message = '获取统计数据失败: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRAP 内隐关系评估系统 - 管理控制台</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Microsoft YaHei', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            min-height: 100vh;
            line-height: 1.6;
        }
        
        /* 导航栏样式已移至 includes/navbar.php */
        
        /* 主要内容 */
        .main-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 40px 30px;
        }
        
        /* 欢迎区域 */
        .hero-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            padding: 60px 40px;
            margin-bottom: 50px;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            border: 1px solid rgba(255,255,255,0.2);
        }
        
        .hero-title {
            font-size: 42px;
            font-weight: 800;
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 20px;
            line-height: 1.2;
        }
        
        .hero-subtitle {
            font-size: 20px;
            color: #666;
            margin-bottom: 40px;
            font-weight: 400;
        }
        
        .hero-actions {
            display: flex;
            justify-content: center;
            gap: 25px;
            flex-wrap: wrap;
        }
        
        .hero-btn {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            padding: 18px 35px;
            border: none;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 8px 25px rgba(74, 124, 89, 0.3);
        }
        
        .hero-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(74, 124, 89, 0.4);
        }
        
        .hero-btn.secondary {
            background: rgba(255, 255, 255, 0.9);
            color: #2c5530;
            border: 2px solid #2c5530;
        }
        
        .hero-btn.secondary:hover {
            background: #2c5530;
            color: white;
        }
        
        /* 统计数据 */
        .stats-section {
            margin-bottom: 60px;
        }
        
        .section-title {
            font-size: 32px;
            font-weight: 700;
            color: white;
            margin-bottom: 30px;
            text-align: center;
            text-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 40px 30px;
            text-align: center;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            border: 1px solid rgba(255,255,255,0.2);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
        }
        
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 25px 50px rgba(0,0,0,0.15);
        }
        
        .stat-icon {
            font-size: 48px;
            margin-bottom: 15px;
            display: block;
        }
        
        .stat-number {
            font-size: 48px;
            font-weight: 700;
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }
        
        .stat-label {
            font-size: 16px;
            color: #666;
            font-weight: 500;
        }
        
        /* 功能区域 */
        .features-section {
            margin-bottom: 60px;
        }
        
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
            gap: 30px;
        }
        
        .feature-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            border: 1px solid rgba(255,255,255,0.2);
            transition: all 0.3s ease;
        }
        
        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 30px 60px rgba(0,0,0,0.15);
        }
        
        .feature-header {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            padding: 35px 30px;
            text-align: center;
            position: relative;
        }
        
        .feature-header::after {
            content: '';
            position: absolute;
            bottom: -12px;
            left: 50%;
            transform: translateX(-50%);
            width: 0;
            height: 0;
            border-left: 18px solid transparent;
            border-right: 18px solid transparent;
            border-top: 12px solid #4a7c59;
        }
        
        .feature-header h3 {
            font-size: 24px;
            margin-bottom: 10px;
            font-weight: 700;
        }
        
        .feature-header p {
            font-size: 15px;
            opacity: 0.9;
            font-weight: 400;
        }
        
        .feature-content {
            padding: 40px 30px 35px;
        }
        
        .feature-item {
            display: flex;
            align-items: center;
            padding: 18px 20px;
            margin-bottom: 15px;
            background: linear-gradient(135deg, #f0f8f0 0%, #e8f5e8 100%);
            color: #333;
            text-decoration: none;
            border-radius: 16px;
            transition: all 0.3s ease;
            border: 2px solid transparent;
            font-weight: 500;
            font-size: 15px;
        }
        
        .feature-item:hover {
            background: linear-gradient(135deg, #2c5530 0%, #4a7c59 100%);
            color: white;
            transform: translateX(8px);
            border-color: rgba(255,255,255,0.3);
            box-shadow: 0 8px 25px rgba(74, 124, 89, 0.3);
        }
        
        .feature-item:last-child {
            margin-bottom: 0;
        }
        
        .feature-icon {
            margin-right: 15px;
            font-size: 22px;
            width: 28px;
            text-align: center;
        }
        
        /* 响应式设计 */
        @media (max-width: 1200px) {
            .features-grid {
                grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 30px 20px;
            }
            
            .hero-section {
                padding: 40px 30px;
            }
            
            .hero-title {
                font-size: 32px;
            }
            
            .hero-subtitle {
                font-size: 18px;
            }
            
            .features-grid {
                grid-template-columns: 1fr;
                gap: 25px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 20px;
            }
            
            .stat-card {
                padding: 30px 25px;
            }
            
            .stat-number {
                font-size: 36px;
            }
        }
        
        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .hero-actions {
                flex-direction: column;
                align-items: center;
            }
            
            .hero-btn {
                width: 100%;
                max-width: 280px;
                justify-content: center;
            }
            
            .features-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- 统一导航栏 -->
    <?php include 'includes/navbar.php'; ?>
    
    <!-- 主要内容 -->
    <div class="main-content">
        <!-- 英雄区域 -->
        <div class="hero-section">
            <h1 class="hero-title">🧠 IRAP 内隐关系评估系统</h1>
            <p class="hero-subtitle">过程流体机械课程思政教学效果评价程序 - 专业管理控制台</p>
            <div class="hero-actions">
                <a href="auto_generate_questionnaires.php" class="hero-btn">
                    <span>🚀</span>
                    快速生成8阶段问卷
                </a>
                <a href="../stage_manager.php" class="hero-btn secondary" target="_blank">
                    <span>🎮</span>
                    学生测试入口
                </a>
                <a href="data_analysis.php" class="hero-btn">
                    <span>📊</span>
                    查看测试数据
                </a>
            </div>
        </div>

        <!-- 统计数据 -->
        <div class="stats-section">
            <h2 class="section-title">📈 系统数据概览</h2>
            <div class="stats-grid">
                <div class="stat-card">
                    <span class="stat-icon">🎯</span>
                    <div class="stat-number"><?php echo $stats['value_types']; ?></div>
                    <div class="stat-label">价值观类型</div>
                </div>
                <div class="stat-card">
                    <span class="stat-icon">📚</span>
                    <div class="stat-number"><?php echo $stats['vocabulary']; ?></div>
                    <div class="stat-label">词汇总数</div>
                </div>
                <div class="stat-card">
                    <span class="stat-icon">📝</span>
                    <div class="stat-number"><?php echo $stats['questionnaires']; ?></div>
                    <div class="stat-label">问卷总数</div>
                </div>
                <div class="stat-card">
                    <span class="stat-icon">🚀</span>
                    <div class="stat-number"><?php echo $stats['published_questionnaires']; ?></div>
                    <div class="stat-label">已发布问卷</div>
                </div>
                <div class="stat-card">
                    <span class="stat-icon">📊</span>
                    <div class="stat-number"><?php echo isset($stats['test_records']) ? $stats['test_records'] : 0; ?></div>
                    <div class="stat-label">测试记录</div>
                </div>
            </div>
        </div>

        <!-- 功能模块 -->
        <div class="features-section">
            <h2 class="section-title">🛠️ 核心功能模块</h2>
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-header">
                        <h3>🚀 智能问卷生成</h3>
                        <p>自动生成完整的8阶段IRAP测试问卷</p>
                    </div>
                    <div class="feature-content">
                        <a href="auto_generate_questionnaires.php" class="feature-item">
                            <span class="feature-icon">⚡</span>
                            一键生成8阶段问卷
                        </a>
                        <a href="auto_generate_questionnaires.php" class="feature-item">
                            <span class="feature-icon">🎯</span>
                            批量问卷管理
                        </a>
                        <a href="questionnaire_builder.php" class="feature-item">
                            <span class="feature-icon">✏️</span>
                            手动创建问卷
                        </a>
                    </div>
                </div>
                
                <div class="feature-card">
                    <div class="feature-header">
                        <h3>🎯 价值观管理</h3>
                        <p>管理四个核心价值观的词汇内容</p>
                    </div>
                    <div class="feature-content">
                        <a href="value_types.php" class="feature-item">
                            <span class="feature-icon">⚙️</span>
                            工匠精神的渗透
                        </a>
                        <a href="value_types.php" class="feature-item">
                            <span class="feature-icon">🔧</span>
                            工程师责任
                        </a>
                        <a href="value_types.php" class="feature-item">
                            <span class="feature-icon">📐</span>
                            设计伦理
                        </a>
                        <a href="value_types.php" class="feature-item">
                            <span class="feature-icon">📖</span>
                            终身学习
                        </a>
                    </div>
                </div>
                
                <div class="feature-card">
                    <div class="feature-header">
                        <h3>📊 数据分析中心</h3>
                        <p>深度分析测试结果和反应时间数据</p>
                    </div>
                    <div class="feature-content">
                        <a href="data_analysis.php" class="feature-item">
                            <span class="feature-icon">📈</span>
                            测试结果分析
                        </a>
                        <a href="data_analysis.php" class="feature-item">
                            <span class="feature-icon">⏱️</span>
                            反应时间统计
                        </a>
                        <a href="data_analysis.php" class="feature-item">
                            <span class="feature-icon">📥</span>
                            数据导出功能
                        </a>
                    </div>
                </div>
                
                <div class="feature-card">
                    <div class="feature-header">
                        <h3>🧠 IRAP测试系统</h3>
                        <p>内隐关系评估程序核心测试功能</p>
                    </div>
                    <div class="feature-content">
                        <a href="../stage_manager.php" class="feature-item" target="_blank">
                            <span class="feature-icon">🎮</span>
                            学生测试界面
                        </a>
                        <a href="../qr.php" class="feature-item" target="_blank">
                            <span class="feature-icon">📱</span>
                            二维码访问
                        </a>
                        <a href="../view_results.php" class="feature-item" target="_blank">
                            <span class="feature-icon">👁️</span>
                            查看个人结果
                        </a>
                    </div>
                </div>
                
                <div class="feature-card">
                    <div class="feature-header">
                        <h3>📚 词汇库管理</h3>
                        <p>管理测试中使用的所有词汇内容</p>
                    </div>
                    <div class="feature-content">
                        <a href="vocabulary.php?type=target" class="feature-item">
                            <span class="feature-icon">🎯</span>
                            目标词管理
                        </a>
                        <a href="vocabulary.php?type=background" class="feature-item">
                            <span class="feature-icon">🏞️</span>
                            背景词管理
                        </a>
                        <a href="vocabulary.php?type=attribute_good" class="feature-item">
                            <span class="feature-icon">👍</span>
                            好属性词管理
                        </a>
                        <a href="vocabulary.php?type=attribute_bad" class="feature-item">
                            <span class="feature-icon">👎</span>
                            坏属性词管理
                        </a>
                    </div>
                </div>
                
                <div class="feature-card">
                    <div class="feature-header">
                        <h3>⚙️ 系统管理</h3>
                        <p>系统配置和高级管理功能</p>
                    </div>
                    <div class="feature-content">
                        <a href="questionnaire_list.php" class="feature-item">
                            <span class="feature-icon">📋</span>
                            问卷列表管理
                        </a>
                        <a href="../qr.php" class="feature-item" target="_blank">
                            <span class="feature-icon">🌐</span>
                            网络访问设置
                        </a>
                        <a href="data_analysis.php" class="feature-item">
                            <span class="feature-icon">🗄️</span>
                            数据库管理
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>