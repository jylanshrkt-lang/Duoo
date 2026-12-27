<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// إشعارات البريد: لكل المستخدمين، كلٌّ لحسابه فقط
$role = requireLogin();
$uid  = (int)$_SESSION['user_id'];
$me   = myEmployeeId($c);

$msg = "";
$err = "";
$testResult = null;
try { chEnsureSchema($c); } catch (Throwable $e) { $err = "تعذر تجهيز جدول الرسائل: " . $e->getMessage(); }

$drivers = chDrivers();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $err === "") {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $email = trim($_POST['email'] ?? '');
        $ne = isset($_POST['notify_email']) ? 1 : 0;
        if ($email === '' || !preg_match('/\A[A-Za-z0-9._%+\-]+@(?:gmail\.com|icloud\.com)\z/i', $email)) {
            $err = "البريد الإلكتروني مطلوب ولازم يكون من نوع @gmail.com أو @icloud.com فقط.";
        } elseif ($me <= 0) {
            $err = "حسابك غير مرتبط بموظف.";
        } else {
            $st = $c->prepare("UPDATE employee SET email = ? WHERE employee_id = ?");
            $st->bind_param("si", $email, $me);
            $st->execute();
            $st->close();
            $st = $c->prepare("UPDATE `user` SET notify_email = ? WHERE user_id = ?");
            $st->bind_param("ii", $ne, $uid);
            $st->execute();
            $st->close();
            logAct($c, "تحديث إشعارات البريد (" . ($ne ? "مفعّلة" : "متوقفة") . ")");
            $msg = "تم حفظ الإعدادات.";
        }
    } elseif ($action === 'test') {
        // حد 5 رسائل تجريبية كل 10 دقائق
        $now = time();
        $_SESSION['ch_test'] = array_values(array_filter($_SESSION['ch_test'] ?? [], function ($t) use ($now) { return $t > $now - 600; }));
        if (count($_SESSION['ch_test']) >= 5) {
            $err = "محاولات تجريبية كثيرة. انتظر بضع دقائق.";
        } else {
            $_SESSION['ch_test'][] = $now;
            $row = $c->query("SELECT u.notify_email, e.email FROM `user` u JOIN employee e ON u.employee_id = e.employee_id WHERE u.user_id = $uid")->fetch_assoc();
            if ($row && $row['notify_email'] && chValidEmail($row['email'])) {
                $testResult = [$row['email'], chDeliver($c, $uid, $row['email'], 'منظومة جيلان: رسالة تجريبية', "رسالة تجريبية من منظومة جيلان. إن وصلتك فالبريد يعمل.", null, false)];
            } else {
                $err = "فعّل الإشعارات عبر البريد واحفظ الإعدادات أولًا.";
            }
        }
    }
}

$cur = ['email' => '', 'ne' => 0];
try {
    $r = $c->query("SELECT e.email, u.notify_email FROM `user` u JOIN employee e ON u.employee_id = e.employee_id WHERE u.user_id = $uid")->fetch_assoc();
    if ($r) { $cur = ['email' => $r['email'], 'ne' => (int)$r['notify_email']]; }
} catch (Throwable $e) { if ($err === "") { $err = "تعذر قراءة الإعدادات: " . $e->getMessage(); } }

$pageTitle = 'إشعارات البريد';
if (isset($_GET['embedded'])) {
 echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><script src="assets/js/theme-init.js?v=1" data-default-theme="light"></script><link rel="stylesheet" href="assets/css/app.css?v=3"></head><body class="embedded">';
} else { include 'layout_top.php'; }
require __DIR__ . '/views/contact.php';
