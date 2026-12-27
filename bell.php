<?php
// عدد الإشعارات غير المقروءة (يستدعيه الجافاسكربت كل دقيقة لتحديث الجرس بدون إعادة تحميل).
require_once __DIR__ . '/session.php';
include "db.php";
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id'])) { http_response_code(401); echo '{"unread":0}'; exit; }
$st = $c->prepare("SELECT COUNT(*) FROM notification WHERE user_id = ? AND is_read = 0");
$uid = (int)$_SESSION['user_id'];
$st->bind_param("i", $uid); $st->execute(); $st->bind_result($n); $st->fetch(); $st->close();
echo json_encode(['unread' => (int)$n]);
