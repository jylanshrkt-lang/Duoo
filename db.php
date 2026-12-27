<?php
// الاتصال بقاعدة البيانات. الإعدادات في مكان واحد: ملف config.local.php (انسخه من config.sample.php).
// لا توجد كلمة مرور داخل الكود: تُقرأ من config.local.php أو من متغير البيئة JILAN_DB_PASS.
// المنفذ null = يُستعمل المنفذ الافتراضي من php.ini (مثل الإصدار القديم). غيّره في config.local.php لو لزم.
$cfg = ['host' => 'localhost', 'user' => 'root', 'pass' => '', 'name' => 'jilan', 'port' => null, 'debug' => false];
if (is_file(__DIR__ . '/config/config.local.php')) {
    $cfg = array_merge($cfg, (array)include __DIR__ . '/config/config.local.php');
} elseif (is_file(__DIR__ . '/config.local.php')) {
    $cfg = array_merge($cfg, (array)include __DIR__ . '/config.local.php');
} elseif (PHP_SAPI !== 'cli') {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    die('<div style="font:16px Tahoma,Arial;direction:rtl;padding:2rem">ملف الإعدادات غير موجود. انسخ <b>config/config.sample.php</b> باسم <b>config/config.local.php</b> وأدخل بيانات قاعدة البيانات.</div>');
}
if (getenv('JILAN_DB_PASS') !== false) { $cfg['pass'] = getenv('JILAN_DB_PASS'); }

// وضع التجربة: true يعرض الأخطاء للمطوّر. عند التشغيل الحقيقي اجعله false
define('DEBUG_MODE', (bool)$cfg['debug']);
ini_set('display_errors', DEBUG_MODE ? 1 : 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// يجعل أخطاء MySQL تظهر برسالتها الحقيقية بدل الفشل الصامت
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// أي خطأ غير متوقع: رسالة مفهومة بدل صفحة فارغة. التفاصيل تُسجَّل في سجل أخطاء الخادم، وتُعرض على الشاشة فقط لو debug = true.
set_exception_handler(function ($e) {
    error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); }
    echo '<div style="font:16px Tahoma,Arial;direction:rtl;padding:2rem;max-width:46rem;margin:auto">'
       . '<h2>حدث خطأ غير متوقع</h2><p>لم تكتمل العملية. ارجع للصفحة السابقة وحاول مرة ثانية.</p>';
    if (DEBUG_MODE) {
        echo '<p>سبب الخطأ (يظهر لأن debug مفعّل):</p><pre dir="ltr" style="background:#f4f4f4;padding:1rem;white-space:pre-wrap">'
           . htmlspecialchars($e->getMessage() . "\n" . basename($e->getFile()) . ':' . $e->getLine()) . '</pre>';
    } else {
        echo '<p style="color:#666">لعرض سبب الخطأ فعّل <code>\'debug\' =&gt; true</code> في ملف config.local.php مؤقتًا.</p>';
    }
    echo '</div>';
});

try {
    $port = ($cfg['port'] !== null && $cfg['port'] !== '') ? (int)$cfg['port'] : (int)ini_get('mysqli.default_port');
    $c = new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['name'], $port);
} catch (Throwable $e) {
    error_log('DB connect failed: ' . $e->getMessage());   // التفاصيل في سجل الخادم فقط
    http_response_code(503);
    die(DEBUG_MODE ? 'تعذر الاتصال بقاعدة البيانات: ' . $e->getMessage() : 'الخدمة غير متاحة مؤقتًا. حاول لاحقًا أو تواصل مع مسؤول النظام.');
}
$c->set_charset("utf8mb4");
unset($cfg);

// حماية النماذج من التزوير (CSRF): كل نموذج POST لمستخدم مسجل دخوله لازم يحمل الرمز.
// الرمز يُضاف تلقائيًا لكل النماذج من layout_bottom.php.
if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id'])) {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sent = (string)($_POST['_csrf'] ?? '');
        if (!hash_equals($_SESSION['csrf'], $sent)) {
            http_response_code(403);
            die("انتهت صلاحية الصفحة. ارجع للصفحة وحدّثها (F5) ثم أعد المحاولة.");
        }
    }
}
