<?php
session_start();

// 模拟登录
$_SESSION['user_logged_in'] = true;
$_SESSION['user_id'] = 1;
$_SESSION['user_name'] = '测试用户';
$_SESSION['student_id'] = '20240001';

// 直接跳转到测试页面
header('Location: test_session.php?questionnaire_id=1');
exit;
?>