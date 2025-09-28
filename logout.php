<?php
session_start();

// 清除所有会话数据
$_SESSION = array();

// 如果使用了cookie来保存会话ID，也删除它
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 销毁会话
session_destroy();

// 重定向到首页
header('Location: index.php?logout=1');
exit;
?>