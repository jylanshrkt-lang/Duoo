<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

requireLogin();

$me  = (int)$_SESSION['user_id'];
$msg = "";
$err = "";

// ===== فتح إشعار: يُعلَّم مقروءًا ثم ينتقل لصفحته =====
if (isset($_GET['go'])) {
    $id = (int)$_GET['go'];
    $to = 'notifications.php';
    try {
        $stmt = $c->prepare("SELECT link FROM notification WHERE notification_id = ? AND user_id = ?");
        $stmt->bind_param("ii", $id, $me);
        $stmt->execute();
        $stmt->bind_result($link);
        $found = $stmt->fetch();
        $stmt->close();

        if ($found) {
            $c->query("UPDATE notification SET is_read = 1 WHERE notification_id = $id AND user_id = $me");
            // روابط داخلية فقط
            if ($link && preg_match('/^[a-z_]+\.php(\?[\w=&]*)?$/', $link)) { $to = $link; }
        }
    } catch (Throwable $e) {}
    header("Location: " . $to);
    exit;
}

// ===== عمليات =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'markall') {
            $c->query("UPDATE notification SET is_read = 1 WHERE user_id = $me AND is_read = 0");
            $msg = "تم تعليم كل الإشعارات كمقروءة.";
        } elseif ($action === 'clear') {
            $c->query("DELETE FROM notification WHERE user_id = $me AND is_read = 1");
            $msg = "تم حذف الإشعارات المقروءة.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}

$rows = null;
$unread = 0;
try {
    $rows   = $c->query("SELECT notification_id, message, link, is_read, created_at
                         FROM notification WHERE user_id = $me
                         ORDER BY notification_id DESC LIMIT 50");
    $unread = (int)$c->query("SELECT COUNT(*) FROM notification WHERE user_id = $me AND is_read = 0")->fetch_row()[0];
} catch (Throwable $e) {
    error_log("JYLAN notifications failed: " . $e->getMessage());
    $err = "تعذر جلب الإشعارات مؤقتًا.";
}

$pageTitle = 'الإشعارات';
include 'layout_top.php';
require __DIR__ . '/views/notifications.php';
