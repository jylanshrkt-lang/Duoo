<?php
// نسيت كلمة المرور: لمسؤول النظام والمشرف.
// 1) رمز الهاتف (6 أرقام من تطبيق Authenticator) لمسؤول النظام والمشرف.
// 2) رمز الاسترجاع المكتوب (20 حرفًا) لمسؤول النظام فقط، كاحتياط.
session_start();
require_once __DIR__ . "/lang.php";
langInit();
include "db.php";
include_once "functions.php";
require_once __DIR__ . "/lib/Totp.php";
totpEnsureSchema($c);

if (isset($_SESSION['user_id'])) { header("Location: dashboard.php"); exit; }

// رمز حماية للنموذج (المستخدم هنا غير مسجل دخول)
if (empty($_SESSION['forgot_token'])) { $_SESSION['forgot_token'] = bin2hex(random_bytes(16)); }

$error = "";
$done  = false;
$GENERIC = "بيانات الاسترجاع غير صحيحة أو الحساب مقفل مؤقتًا.";
$TOTP_MAX = TOTP_MAX_FAILS;          // 3 محاولات
$TOTP_LOCK = TOTP_LOCK_MIN * 60;     // ثم قفل 5 دقائق

if (isset($_POST['go'])) {
    $username = trim($_POST['username'] ?? '');
    $code     = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['code'] ?? ''));
    $isTotp   = (bool)preg_match('/^\d{6}$/', $code);   // 6 أرقام = رمز تطبيق الهاتف
    $new      = $_POST['new'] ?? '';
    $rep      = $_POST['repeat'] ?? '';

    if (!hash_equals($_SESSION['forgot_token'], (string)($_POST['token'] ?? ''))) {
        $error = "انتهت صلاحية الصفحة، حدّثها وحاول مرة ثانية.";
    } elseif (isset($_SESSION['forgot_lock']) && $_SESSION['forgot_lock'] > time()) {
        $error = $GENERIC;
    } elseif (strlen($new) < 8) {
        $error = "كلمة المرور الجديدة 8 أحرف على الأقل.";
    } elseif ($new !== $rep) {
        $error = "تأكيد كلمة المرور غير مطابق.";
    } elseif ($isTotp) {
        // ===== رمز الهاتف (مسؤول النظام والمشرف) =====
        if (passwordProblem($new) != "") {
            $error = passwordProblem($new);
        } elseif (totpRecover($c, $username, $code, $new)) {
            unset($_SESSION['forgot_lock'], $_SESSION['forgot_fails']);
            $_SESSION['forgot_token'] = bin2hex(random_bytes(16));
            $done = true;
        } else {
            $error = $GENERIC;
            $_SESSION['forgot_fails'] = ($_SESSION['forgot_fails'] ?? 0) + 1;
            if ($_SESSION['forgot_fails'] >= $TOTP_MAX) { $_SESSION['forgot_lock'] = time() + $TOTP_LOCK; $_SESSION['forgot_fails'] = 0; }
        }
    } else {
        // ===== رمز الاسترجاع المكتوب: نجيب حساب مسؤول النظام فقط
        $st = $c->prepare("SELECT user_id, recovery_hash, recovery_fails,
                                  (recovery_locked_until IS NOT NULL AND recovery_locked_until > NOW()) AS is_locked
                           FROM user WHERE username = ? AND role_id = 1 AND status = 'مفعّل'");
        $st->bind_param("s", $username);
        $st->execute();
        $st->bind_result($uid, $hash, $fails, $isLocked);
        $found = $st->fetch();
        $st->close();

        $locked = $found && (int)$isLocked === 1;   // المقارنة بساعة MySQL نفسها
        // نفحص الرمز دائمًا (حتى لو الحساب غير موجود) حتى لا يظهر فرق في الزمن
        $ok = password_verify($code, ($found && $hash) ? $hash : '$2y$10$OQQzI/UP8BQViDVM4xYRJef26EIgTnydIb76/73.qedzwhRWjY0Za');

        if ($found && $hash && !$locked && $ok && strlen($code) >= 20) {
            $nh = password_hash(loginCanonPassword($new), PASSWORD_DEFAULT);
            // الرمز يُستعمل مرة واحدة: نمسحه مع تغيير كلمة المرور
            $st = $c->prepare("UPDATE user SET password = ?, pin_hash = NULL, login_fails = 0, login_locked_until = NULL, recovery_hash = NULL, recovery_fails = 0, recovery_locked_until = NULL WHERE user_id = ?");
            $st->bind_param("si", $nh, $uid);
            $st->execute();
            $st->close();
            $c->query("INSERT INTO activitylog (user_id, action, log_date) VALUES ($uid, 'استرجاع كلمة المرور برمز الاسترجاع', NOW())");
            unset($_SESSION['forgot_lock'], $_SESSION['forgot_fails']);
            $_SESSION['forgot_token'] = bin2hex(random_bytes(16));
            $done = true;
        } else {
            $error = $GENERIC;
            // عدّاد المحاولات: على الحساب (في القاعدة) وعلى الجلسة
            if ($found) {
                $fails = (int)$fails + 1;
                if ($fails >= 5) {
                    $c->query("UPDATE user SET recovery_fails = 0, recovery_locked_until = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE user_id = " . (int)$uid);
                    $c->query("INSERT INTO activitylog (user_id, action, log_date) VALUES (" . (int)$uid . ", 'تنبيه: محاولات استرجاع خاطئة متكررة، تم قفل الاسترجاع 30 دقيقة', NOW())");
                } else {
                    $c->query("UPDATE user SET recovery_fails = $fails WHERE user_id = " . (int)$uid);
                }
            }
            $_SESSION['forgot_fails'] = ($_SESSION['forgot_fails'] ?? 0) + 1;
            if ($_SESSION['forgot_fails'] >= 5) { $_SESSION['forgot_lock'] = time() + 1800; $_SESSION['forgot_fails'] = 0; }
        }
    }
}
require __DIR__ . '/views/forgot.php';
