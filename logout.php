<?php
require_once __DIR__ . "/session.php";
include "db.php";

if (isset($_SESSION['user_id'])) {
    $c->query("INSERT INTO activitylog (user_id, action, log_date)
               VALUES (" . (int)$_SESSION['user_id'] . ", 'تسجيل خروج', NOW())");
}

// مسح بيانات الجلسة وكوكي الجلسة نهائيًا
$_SESSION = array();
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
header("Location: login.php");
exit;
