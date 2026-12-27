<?php
// ملف الجلسة الآمن (لو غير موجود نستعمل الجلسة العادية حتى لا تتعطل الصفحة)
if (file_exists(__DIR__ . "/session.php")) { require_once __DIR__ . "/session.php"; }
elseif (session_status() === PHP_SESSION_NONE) { session_start(); }
include "db.php";
include_once __DIR__ . "/functions.php";

// لا يوجد إنشاء حساب افتراضي هنا ولا كلمات مرور مكتوبة في الكود.
// لو لم يوجد أي مستخدم نعرض تنبيهًا فقط.
$firstRun = "";
try {
    $cnt = $c->query("SELECT COUNT(*) FROM user")->fetch_row();
    if ((int)$cnt[0] == 0) { $firstRun = "لا يوجد أي مستخدم في النظام. أنشئ حساب مسؤول النظام من قاعدة البيانات أو باستخدام حزمة التثبيت المحلية المنفصلة."; }
} catch (Throwable $e) { }

// لو مسجل دخول من قبل نحوله للرئيسية
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";
if (isset($_GET['timeout'])) {
    $error = ($_GET['timeout'] == 2)
        ? "تم إنهاء الجلسة لأسباب أمنية. سجّل الدخول من جديد."
        : "انتهت الجلسة بسبب عدم النشاط. سجّل الدخول من جديد.";
}

// الدخول برمزين: كلمة المرور + الرمز السري (6 أرقام)
// بعد 3 محاولات خاطئة متتالية يُقفل الحساب 5 دقائق.
//
// ملاحظة مهمة (سبب الخطأ القديم): كان القفل والمحاولات القديمة تُقارَن بساعة PHP (strtotime/time)
// بينما الوقت نفسه مكتوب بساعة MySQL (NOW()). لو اختلفت الساعتان (منطقة زمنية مختلفة أو توقيت صيفي)
// يظهر القفل أطول بكثير من 5 دقائق، وتبقى المحاولات القديمة تُحسب. الآن كل مقارنة زمنية تتم داخل MySQL نفسه،
// فلا تتأثر بإعدادات PHP ولا بالمنطقة الزمنية.
$MAX_TRIES       = 3;
$LOCK_MIN        = 5;
$FAIL_WINDOW_MIN = 15;     // المحاولات الخاطئة الأقدم من هذا لا تُحسب
$lockMsg = "انتهت عدد المحاولات المسموحة. حاول مرة ثانية بعد %d دقيقة.";
$lockSecondsForUi = 0;

$ipBlocked = isset($_POST['login']) && loginIpBlocked($c);

if (isset($_POST['login']) && $ipBlocked) {
    $error = "محاولات خاطئة كثيرة من هذا الجهاز. حاول بعد " . LOGIN_IP_WINDOW . " دقائق.";
} elseif (isset($_POST['login'])) {
    // تنظيف المدخلات: مسافات زائدة وعلامات اتجاه خفية (الأرقام العربية تُعالج داخل دوال التحقق)
    $username = loginClean($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $pin      = (string)($_POST['pin'] ?? '');

    // الحساب + الوقت المتبقي على القفل (محسوب داخل MySQL بالثواني)
    $stmt = $c->prepare("SELECT u.user_id, u.employee_id, u.role_id, u.password, u.status, u.pin_hash, u.login_fails,
                                IF(u.login_locked_until IS NOT NULL AND u.login_locked_until > NOW(),
                                   TIMESTAMPDIFF(SECOND, NOW(), u.login_locked_until), 0) AS lock_left,
                                r.role_name, e.full_name
                         FROM user u
                         JOIN role r ON u.role_id = r.role_id
                         JOIN employee e ON u.employee_id = e.employee_id
                         WHERE u.username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->bind_result($u_id, $u_emp, $u_role, $u_pass, $u_status, $u_pin, $u_fails, $u_lockleft, $u_rolename, $u_name);
    $found = $stmt->fetch();
    $stmt->close();

    if ($found && (int)$u_lockleft > 0) {
        // الحساب نفسه مقفل (حتى لو غيّر المهاجم جهازه)
        $lockSecondsForUi = (int)$u_lockleft;
        $error = sprintf($lockMsg, (int)ceil($lockSecondsForUi / 60));
    } else {
        // كلمة المرور: تُجرَّب الصيغ المتكافئة (الأرقام العربية/المسافات/العلامات الخفية) ولا تُرفض بسببها
        $passMatch = $found ? loginVerifyPassword($password, $u_pass) : false;
        $passOk    = ($passMatch !== false);
        // لو المستخدم سجّل رمزًا سريًا نطلبه (بعد تحويل الأرقام العربية)، وإلا يدخل بكلمة المرور ثم يُطلب منه تسجيله
        $pinMatch  = '';
        $pinOk     = false;
        if ($found) {
            if (empty($u_pin)) { $pinOk = true; }
            else { $pinMatch = loginVerifyPin($pin, $u_pin); $pinOk = ($pinMatch !== false); }
        }

        if (!$passOk || !$pinOk) {
            loginIpFail($c);
            // السبب الحقيقي يُكتب في سجل أخطاء الخادم فقط (بدون أي كلمة سر) ولا يظهر للمستخدم
            error_log('login failed: user=' . substr(preg_replace('/[^\w.\-]/', '?', $username), 0, 50)
                . ' reason=' . (!$found ? 'no_such_user' : (!$passOk ? 'password_mismatch' : 'pin_mismatch'))
                . ' ip=' . loginIpAddr());

            if ($found) {
                loginHistAdd($c, $u_id, false);
                // المحاولات الأقدم من 15 دقيقة لا تُحسب (المقارنة داخل MySQL)
                $prev = (int)$u_fails;
                if ($prev > 0) {
                    $recent = (int)dbScalar($c, "SELECT COUNT(*) FROM activitylog WHERE user_id = ? AND action = 'محاولة دخول فاشلة' AND log_date > DATE_SUB(NOW(), INTERVAL " . (int)$FAIL_WINDOW_MIN . " MINUTE)", "i", (int)$u_id);
                    if ($recent === 0) { $prev = 0; }
                }
                $uid = (int)$u_id;
                $c->query("INSERT INTO activitylog (user_id, action, log_date) VALUES ($uid, 'محاولة دخول فاشلة', NOW())");
                $nf = $prev + 1;
                if ($nf >= $MAX_TRIES) {
                    $c->query("UPDATE user SET login_fails = 0, login_locked_until = DATE_ADD(NOW(), INTERVAL " . (int)$LOCK_MIN . " MINUTE) WHERE user_id = $uid");
                    $c->query("INSERT INTO activitylog (user_id, action, log_date) VALUES ($uid, 'قفل الدخول 5 دقائق بعد محاولات خاطئة', NOW())");
                    $lockSecondsForUi = $LOCK_MIN * 60;
                    $error = sprintf($lockMsg, $LOCK_MIN);
                } else {
                    $c->query("UPDATE user SET login_fails = $nf WHERE user_id = $uid");
                    $error = "بيانات الدخول غير صحيحة. المحاولات المتبقية: " . ($MAX_TRIES - $nf);
                }
            } else {
                // اسم غير موجود: عدّاد بالجلسة للعرض فقط حتى لا يظهر فرق بين «موجود» و«غير موجود»
                if (isset($_SESSION['fails_at']) && time() - $_SESSION['fails_at'] > $FAIL_WINDOW_MIN * 60) { $_SESSION['fails'] = 0; }
                $_SESSION['fails_at'] = time();
                $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
                if ($_SESSION['fails'] >= $MAX_TRIES) {
                    $_SESSION['fails'] = 0;
                    $lockSecondsForUi = $LOCK_MIN * 60;
                    $error = sprintf($lockMsg, $LOCK_MIN);
                } else {
                    $error = "بيانات الدخول غير صحيحة. المحاولات المتبقية: " . ($MAX_TRIES - $_SESSION['fails']);
                }
            }
        } elseif ($u_status != "مفعّل") {
            $error = "هذا الحساب موقوف، تواصل مع مسؤول النظام";
        } else {
            session_regenerate_id(true);
            $_SESSION['born'] = time();
            $_SESSION['ua']   = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
            unset($_SESSION['fails'], $_SESSION['fails_at'], $_SESSION['lock_until']);
            loginIpClear($c);
            loginHistAdd($c, $u_id, true);
            $c->query("UPDATE user SET login_fails = 0, login_locked_until = NULL WHERE user_id = " . (int)$u_id);
            // ترقية تشفير كلمة المرور/الرمز تلقائيًا لو صارت خوارزمية PHP الافتراضية أقوى مع السنين
            loginRehashIfNeeded($c, $u_id, $passMatch, $u_pass, 'password');
            if (!empty($u_pin) && $pinMatch !== false && $pinMatch !== '') { loginRehashIfNeeded($c, $u_id, $pinMatch, $u_pin, 'pin_hash'); }
            $_SESSION['user_id']     = $u_id;
            $_SESSION['employee_id'] = $u_emp;
            $_SESSION['role_id']     = $u_role;
            $_SESSION['role_name']   = $u_rolename;
            $_SESSION['full_name']   = $u_name;
            if (empty($u_pin)) { $_SESSION['need_pin'] = 1; }   // لازم يسجل رمزه السري أول مرة

            $c->query("INSERT INTO activitylog (user_id, action, log_date) VALUES ($u_id, 'تسجيل دخول', NOW())");

            header("Location: " . (empty($u_pin) ? "profile.php" : "dashboard.php"));
            exit;
        }
    }
    // عرض العدّاد التنازلي فقط (القرار الحقيقي للقفل في قاعدة البيانات وليس في الجلسة)
    if ($lockSecondsForUi > 0) { $_SESSION['lock_until'] = time() + $lockSecondsForUi; }
}
// الوقت المتبقي على القفل (بالثواني): لو أكبر من صفر نوقف حقول الكتابة
$lockLeft = (isset($_SESSION['lock_until']) && $_SESSION['lock_until'] > time()) ? ($_SESSION['lock_until'] - time()) : 0;
$dis = $lockLeft > 0 ? ' disabled' : '';
require __DIR__ . '/views/login.php';
