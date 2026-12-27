<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
require_once __DIR__ . "/lib/Totp.php";
totpEnsureSchema($c);

// حسابي: لكل المستخدمين
$role = requireLogin();
$uid = (int)$_SESSION['user_id'];
$msg = "";
$err = "";

$hasRef = (int)$c->query("SELECT COUNT(*) FROM signature_ref WHERE user_id = $uid")->fetch_row()[0] > 0;

function sigFromPost($v) {
    if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', (string)$v, $m)) {
        $b = base64_decode($m[1], true);
        if ($b !== false && strlen($b) < 400000 && signatureLooksDrawn($b)) { return $b; }
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sigref') {
    try {
        $b1 = sigFromPost($_POST['sig1'] ?? '');
        $b2 = $b1;
        if ($role != ROLE_SUPERVISOR) {
            $err = "تسجيل التوقيع المرجعي للمشرف فقط.";
        } elseif ($hasRef) {
            $err = "توقيعك المرجعي مسجّل مسبقًا. لتغييره اطلب من مسؤول النظام إعادة تعيينه.";
        } elseif ($b1 === '') {
            $err = "ارسم توقيعك في المربع.";
        } else {
            $tag = bin2hex(random_bytes(5));
            $n1 = "ref_{$uid}_{$tag}_a.png"; $n2 = "ref_{$uid}_{$tag}_b.png";
            $dir = uploadDir('signatures');
            if (file_put_contents("$dir/$n1", $b1) !== strlen($b1) || file_put_contents("$dir/$n2", $b2) !== strlen($b2)) {
                @unlink("$dir/$n1"); @unlink("$dir/$n2");
                throw new RuntimeException("تعذر حفظ التوقيع");
            }
            $st = $c->prepare("INSERT INTO signature_ref (user_id, path1, path2, created_at) VALUES (?, ?, ?, NOW())");
            $st->bind_param("iss", $uid, $n1, $n2);
            $st->execute();
            $st->close();
            logAct($c, "تسجيل التوقيع المرجعي للمشرف");
            $hasRef = true;
            $msg = "تم حفظ توقيعك. استخدم رمز PIN عند الاعتماد.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'totp_start') {
    // بدء ربط الهاتف: نتحقق من كلمة المرور ثم نولّد سرًا مؤقتًا (لا يُحفظ في القاعدة إلا بعد تأكيد الرمز)
    try {
        $st = $c->prepare("SELECT password FROM user WHERE user_id = ?");
        $st->bind_param("i", $uid);
        $st->execute();
        $st->bind_result($hash);
        $st->fetch();
        $st->close();
        if (!totpRoleAllowed($role)) {
            $err = "هذه الميزة لمسؤول النظام والمشرف فقط.";
        } elseif (!loginPasswordOk($_POST['current'] ?? '', (string)$hash)) {
            $err = "كلمة المرور الحالية غير صحيحة.";
        } else {
            $_SESSION['totp_pending'] = totpNewSecret();
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'totp_confirm') {
    // تأكيد الربط: لازم يكتب الرمز الظاهر في التطبيق
    try {
        $pending = $_SESSION['totp_pending'] ?? '';
        $step = totpRoleAllowed($role) && $pending !== '' ? totpVerify($pending, $_POST['code'] ?? '', 0) : 0;
        if ($pending === '') {
            $err = "انتهت صلاحية الربط. ابدأ من جديد.";
        } elseif ($step === 0) {
            $err = "الرمز غير صحيح. تأكد من وقت الهاتف واكتب الرمز الظاهر الآن في التطبيق.";
        } else {
            $st = $c->prepare("UPDATE user SET totp_secret = ?, totp_enabled = 1, totp_fails = 0, totp_locked_until = NULL, totp_last_step = ? WHERE user_id = ?");
            $st->bind_param("sii", $pending, $step, $uid);
            $st->execute();
            $st->close();
            unset($_SESSION['totp_pending']);
            logAct($c, "تفعيل رمز الهاتف لاسترجاع كلمة المرور");
            $msg = "تم ربط هاتفك. لو نسيت كلمة المرور تقدر تسترجعها برمز التطبيق.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'totp_cancel') {
    unset($_SESSION['totp_pending']);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'totp_off') {
    try {
        $st = $c->prepare("SELECT password FROM user WHERE user_id = ?");
        $st->bind_param("i", $uid);
        $st->execute();
        $st->bind_result($hash);
        $st->fetch();
        $st->close();
        if (!loginPasswordOk($_POST['current'] ?? '', (string)$hash)) {
            $err = "كلمة المرور الحالية غير صحيحة.";
        } else {
            $c->query("UPDATE user SET totp_secret = NULL, totp_enabled = 0, totp_fails = 0, totp_locked_until = NULL, totp_last_step = 0 WHERE user_id = " . (int)$uid);
            unset($_SESSION['totp_pending']);
            logAct($c, "إلغاء ربط رمز الهاتف");
            $msg = "تم إلغاء ربط الهاتف.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'setpin') {
    // تسجيل أو تغيير الرمز السري الثاني (6 أرقام)
    try {
        $st = $c->prepare("SELECT password FROM user WHERE user_id = ?");
        $st->bind_param("i", $uid);
        $st->execute();
        $st->bind_result($hash);
        $st->fetch();
        $st->close();
        $pin = loginPinNormalize($_POST['pin'] ?? '');   // يقبل الأرقام العربية ويحوّلها
        if (!loginPasswordOk($_POST['current'] ?? '', (string)$hash)) {
            $err = "كلمة المرور الحالية غير صحيحة.";
        } elseif (!preg_match('/^[0-9]{6}$/D', $pin)) {
            $err = "الرمز السري 6 أرقام بالضبط.";
        } elseif ($pin !== loginPinNormalize($_POST['pin2'] ?? '')) {
            $err = "تأكيد الرمز السري غير مطابق.";
        } elseif (in_array($pin, ['000000', '111111', '123456', '654321', '121212'])) {
            $err = "اختر رمزًا أصعب من هذا (تجنب الأرقام المتكررة والمتسلسلة).";
        } else {
            $ph = password_hash($pin, PASSWORD_DEFAULT);
            $st = $c->prepare("UPDATE user SET pin_hash = ? WHERE user_id = ?");
            $st->bind_param("si", $ph, $uid);
            $st->execute();
            $st->close();
            unset($_SESSION['need_pin']);
            logAct($c, "تسجيل الرمز السري");
            $msg = "تم حفظ الرمز السري. من الآن الدخول بكلمة المرور + الرمز السري.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'newcode') {
    // توليد رمز استرجاع جديد (لمسؤول النظام فقط، وبكلمة المرور الحالية)
    try {
        $st = $c->prepare("SELECT password FROM user WHERE user_id = ?");
        $st->bind_param("i", $uid);
        $st->execute();
        $st->bind_result($hash);
        $st->fetch();
        $st->close();
        if ($role != ROLE_ADMIN) {
            $err = "هذه الميزة لمسؤول النظام فقط.";
        } elseif (!loginPasswordOk($_POST['current'] ?? '', (string)$hash)) {
            $err = "كلمة المرور الحالية غير صحيحة.";
        } else {
            // 20 حرفًا عشوائيًا (حروف وأرقام بدون ما يشبه بعضه) على شكل XXXXX-XXXXX-XXXXX-XXXXX
            $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $raw = '';
            for ($i = 0; $i < 20; $i++) { $raw .= $chars[random_int(0, strlen($chars) - 1)]; }
            $newCode = implode('-', str_split($raw, 5));
            $h = password_hash($raw, PASSWORD_DEFAULT);
            $st = $c->prepare("UPDATE user SET recovery_hash = ?, recovery_fails = 0, recovery_locked_until = NULL WHERE user_id = ?");
            $st->bind_param("si", $h, $uid);
            $st->execute();
            $st->close();
            logAct($c, "توليد رمز استرجاع جديد لكلمة المرور");
            $msg = "تم توليد رمز الاسترجاع. احفظه الآن، لن يظهر مرة ثانية.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cur = $_POST['current'] ?? '';
    $new = $_POST['new'] ?? '';
    $rep = $_POST['repeat'] ?? '';
    try {
        $st = $c->prepare("SELECT password FROM user WHERE user_id = ?");
        $st->bind_param("i", $uid);
        $st->execute();
        $st->bind_result($hash);
        $st->fetch();
        $st->close();

        if (!loginPasswordOk($cur, (string)$hash)) {
            $err = "كلمة المرور الحالية غير صحيحة.";
        } elseif (passwordProblem($new) != "") {
            $err = passwordProblem($new);
        } elseif ($new !== $rep) {
            $err = "تأكيد كلمة المرور غير مطابق.";
        } elseif ($new === $cur) {
            $err = "اختر كلمة مرور مختلفة عن الحالية.";
        } else {
            $nh = password_hash(loginCanonPassword($new), PASSWORD_DEFAULT);
            $st = $c->prepare("UPDATE user SET password = ? WHERE user_id = ?");
            $st->bind_param("si", $nh, $uid);
            $st->execute();
            $st->close();
            logAct($c, "تغيير كلمة المرور");
            $msg = "تم تغيير كلمة المرور.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}

employeeNoSync($c);
$me = $c->query("SELECT u.username, e.employee_no, e.full_name, e.job_title, e.phone, e.email, d.department_name, r.role_name
                 FROM user u
                 JOIN employee e ON u.employee_id = e.employee_id
                 " . SQL_JOIN_DEPT . "
                 LEFT JOIN role r ON u.role_id = r.role_id
                 WHERE u.user_id = $uid")->fetch_assoc();

$tt = $c->query("SELECT totp_enabled, username FROM user WHERE user_id = $uid")->fetch_assoc();
$totpOn = (int)($tt['totp_enabled'] ?? 0) === 1;
$totpPending = totpRoleAllowed($role) && !$totpOn ? ($_SESSION['totp_pending'] ?? '') : '';

$pageTitle = 'حسابي';
include 'layout_top.php';
if ($role == ROLE_ADMIN) {
    $hasCode = $c->query("SELECT recovery_hash FROM user WHERE user_id = $uid")->fetch_row();
}
$lh = loginHistRecent($c, $uid, 10);
require __DIR__ . '/views/profile.php';
