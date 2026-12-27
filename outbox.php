<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// سجل رسائل البريد: مسؤول النظام فقط
$role = requireRole([ROLE_ADMIN]);

$err = "";
try { chEnsureSchema($c); } catch (Throwable $e) { $err = "تعذر تجهيز جدول الرسائل: " . $e->getMessage(); }

$drivers = chDrivers();
$msg = "";

// إعادة المحاولة الآن (يدويًا): ترجع رسائل آخر يومين الفاشلة إلى «معلّقة» وتُرسَل فورًا
if ($err === "" && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'retry_now') {
    try {
        $c->query("UPDATE message_outbox SET status = 'معلّقة', attempts = 0, next_try = NOW()
                   WHERE status = 'فشلت' AND created_at > DATE_SUB(NOW(), INTERVAL 2 DAY)");
        $c->query("UPDATE message_outbox SET next_try = NOW() WHERE status = 'معلّقة'");
        $r = chRetryPending($c, 10);
        $msg = "أُعيدت المحاولة: أُرسلت {$r['sent']}" . ($r['failed'] ? "، وفشلت {$r['failed']} (النت أو إعداد البريد)" : "") . "، والمعلّق حاليًا {$r['left']}.";
        logAct($c, "إعادة محاولة إرسال رسائل البريد");
    } catch (Throwable $e) { $err = "تعذرت إعادة المحاولة: " . $e->getMessage(); }
}

$status = in_array($_GET['status'] ?? '', ['مرسلة', 'محاكاة', 'معلّقة', 'فشلت'], true) ? $_GET['status'] : '';

$counts = ['مرسلة' => 0, 'محاكاة' => 0, 'معلّقة' => 0, 'فشلت' => 0];
$rows = null;
if ($err === "") {
    $res = $c->query("SELECT status, COUNT(*) FROM message_outbox GROUP BY status");
    while ($r = $res->fetch_row()) { $counts[$r[0]] = (int)$r[1]; }

    $whereSql = $status !== '' ? " WHERE m.status = '" . $c->real_escape_string($status) . "'" : "";   // $status من قائمة بيضاء
    $rows = $c->query("SELECT m.created_at, m.destination, m.subject, m.body, m.status, m.error, m.attempts, m.next_try, e.full_name
                       FROM message_outbox m
                       LEFT JOIN `user` u ON m.user_id = u.user_id
                       LEFT JOIN employee e ON u.employee_id = e.employee_id" . $whereSql . " ORDER BY m.outbox_id DESC LIMIT 100");
}

$modeName = ['log' => 'محاكاة (تسجيل فقط)', 'smtp' => 'SMTP', 'mail' => 'دالة mail()'];
$pageTitle = 'سجل الرسائل';
include 'layout_top.php';
require __DIR__ . '/views/outbox.php';
