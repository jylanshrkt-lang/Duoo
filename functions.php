<?php
require_once __DIR__ . '/lib/text_helpers.php';
if (basename($_SERVER["SCRIPT_FILENAME"]) === basename(__FILE__)) { http_response_code(403); exit("Forbidden"); }   // منع فتح هذا الملف مباشرة من المتصفح
// تحميل ملفات الدوال المساعدة
require_once __DIR__ . '/lib/access_helpers.php';
require_once __DIR__ . '/lib/ui_helpers.php';
require_once __DIR__ . '/lib/database_helpers.php';
require_once __DIR__ . '/lib/display_helpers.php';
require_once __DIR__ . '/lib/employee_helpers.php';
require_once __DIR__ . '/lib/custody_helpers.php';
// مجلدات الرفع (خارج الوصول المباشر)
function uploadDir($kind) {
    $d = __DIR__ . '/uploads/' . $kind;
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    return $d;
}

// نوع الملف الحقيقي من أول بايتات فيه (لا يحتاج امتداد fileinfo)
// يرجع: jpg أو png أو webp أو pdf ، أو '' لو غير معروف
function detectFileType($path) {
    $h = @file_get_contents($path, false, null, 0, 1024);
    return detectFileBytes($h);
}
function detectFileBytes($h) {
    if ($h === false || strlen($h) < 4) { return ''; }
    if (strncmp($h, "\xFF\xD8\xFF", 3) === 0)            { return 'jpg'; }
    if (strncmp($h, "\x89PNG", 4) === 0)                  { return 'png'; }
    if (strncmp($h, 'RIFF', 4) === 0 && substr($h, 8, 4) === 'WEBP') { return 'webp'; }
    if (strpos($h, '%PDF') !== false)                     { return 'pdf'; }
    return '';
}

// تحويل أرقام عربية-هندية إلى إنجليزية (لو الموظف كتبت المبلغ بأرقام عربية)
function normNumber($s) {
    return str_replace(['٫','،',',',' '], ['.','','',''], jylanAsciiDigits(trim((string)$s)));
}

require_once __DIR__ . '/lib/voucher_helpers.php';
require_once __DIR__ . '/lib/settlement_lib.php';
require_once __DIR__ . '/lib/treasurer_flow.php';
require_once __DIR__ . '/lib/inventory_lib.php';
require_once __DIR__ . '/lib/general_voucher_lib.php';
require_once __DIR__ . '/lib/employee_no_lib.php';
require_once __DIR__ . '/lib/review_flow.php';
require_once __DIR__ . '/lib/signature_helpers.php';
require_once __DIR__ . '/lib/notification_helpers.php';
require_once __DIR__ . '/lib/treasury_helpers.php';
require_once __DIR__ . '/lib/invoice_archive.php';
require_once __DIR__ . '/lib/expense_helpers.php';
// المكتبات الإضافية (تُحمَّل في النهاية لأنها تستعمل دوال هذا الملف)
require_once __DIR__ . '/lib/budget_lib.php';
require_once __DIR__ . '/lib/channels.php';
require_once __DIR__ . '/lib/inbox_lib.php';
require_once __DIR__ . '/lib/auth_lib.php';
require_once __DIR__ . '/lib/invoice_lib.php';
require_once __DIR__ . '/lib/signature_lib.php';
require_once __DIR__ . '/lib/export_lib.php';
