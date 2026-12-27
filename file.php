<?php
// عرض الفواتير والتواقيع بعد فحص الصلاحية (المجلدات نفسها محجوبة عن الوصول المباشر)
//   file.php?t=inv&id=رقم_الفاتورة     file.php?t=sig&id=رقم_التوقيع
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// صفحة رسالة بسيطة بالعربي (بدل صفحة فاضية)
function fileFail($code, $msg) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>الملف</title>'
       . '<body style="font:16px Tahoma,Arial;padding:2rem;max-width:40rem;margin:auto;color:#222">'
       . '<h2 style="color:#b3261e">تعذّر عرض الملف</h2><p>' . htmlspecialchars($msg) . '</p>'
       . '<p><a href="javascript:history.back()">رجوع</a></p></body></html>';
    exit;
}

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$t    = $_GET['t'] ?? '';
$id   = (int)($_GET['id'] ?? 0);
$role = (int)($_SESSION['role_id'] ?? 0);
$me   = (int)myEmployeeId($c);
$uid  = (int)$_SESSION['user_id'];

$path = ''; $kind = ''; $owner = 0; $signer = 0;

if ($t === 'inv' && $id > 0) {
    $r = $c->query("SELECT i.file_path, cu.employee_id, i.file_hash, cu.custody_id
                    FROM invoice i
                    JOIN expense e ON i.expense_id = e.expense_id
                    JOIN custody cu ON e.custody_id = cu.custody_id
                    WHERE i.invoice_id = $id")->fetch_row();
    if ($r) { $path = (string)$r[0]; $owner = (int)$r[1]; $kind = 'invoices'; $expectedHash = $r[2]; $custodyId = (int)$r[3]; }
} elseif ($t === 'sig' && $id > 0) {
    $r = $c->query("SELECT s.signature_path, cu.employee_id, s.user_id, cu.custody_id
                    FROM signature s
                    JOIN custody cu ON s.custody_id = cu.custody_id
                    WHERE s.signature_id = $id")->fetch_row();
    if ($r) { $path = (string)$r[0]; $owner = (int)$r[1]; $signer = (int)$r[2]; $kind = 'signatures'; $custodyId = (int)$r[3]; }
}

if ($path === '') { fileFail(404, "الملف غير مسجّل في النظام."); }

// صاحب العُهدة + الإدارة والمشرف والمالي + صاحب التوقيع نفسه
$allowed = ($me > 0 && $owner === $me)
        || ($signer > 0 && $signer === $uid)
        || roleInList($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE])
        || ($role == ROLE_STAFF && canSeeCustody($c, $role, $custodyId));
if (!$allowed) { fileFail(403, "لا تملك صلاحية عرض هذا الملف."); }

// نبحث في المكان الحالي، وفي الأماكن القديمة (لو المسار محفوظ بمجلد أو باسم كامل)
$base = basename(str_replace('\\', '/', $path));
$file = '';
foreach ([__DIR__ . '/uploads/' . $kind . '/' . $base, __DIR__ . '/uploads/' . $base, __DIR__ . '/' . ltrim(str_replace('\\', '/', $path), '/')] as $cand) {
    $real = realpath($cand);
    if ($real && is_file($real) && strpos($real, realpath(__DIR__ . '/uploads')) === 0) { $file = $real; break; }
}
 $bytes = false;
if ($kind === 'invoices') {
    try { $bytes = archivedInvoice($c, $id); } catch (Throwable $e) { error_log($e->getMessage()); }
    if ($bytes !== false && !empty($expectedHash) && !hash_equals($expectedHash, hash('sha256', $bytes))) { $bytes = false; }
}
if ($file === '' && $bytes === false) {
    fileFail(404, "ملف " . ($kind === 'invoices' ? 'الفاتورة' : 'التوقيع') . " غير موجود على الجهاز (ربما حُذف أو نُقل مجلد uploads). احذف المصروف وأعد تسجيله مع الفاتورة.");
}

// النوع من محتوى الملف نفسه
$type = $bytes !== false ? detectFileBytes(substr($bytes, 0, 1024)) : detectFileType($file);
$mimes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
if (!isset($mimes[$type])) { fileFail(415, "صيغة الملف غير معروفة."); }

// نلغي أي مخرجات سابقة ورؤوس الحماية التي تمنع عارض PDF في كروم
while (ob_get_level() > 0) { ob_end_clean(); }
header_remove('Content-Security-Policy');
header_remove('Pragma');
header('Content-Type: ' . $mimes[$type]);
header('Content-Length: ' . ($bytes !== false ? strlen($bytes) : filesize($file)));
header('Content-Disposition: inline; filename="' . ($kind === 'invoices' ? 'invoice' : 'signature') . '_' . $id . '.' . $type . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=600');
if ($bytes !== false) { echo $bytes; } else { readfile($file); }
exit;
