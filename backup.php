<?php
set_time_limit(120);
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// النسخ الاحتياطي: مسؤول النظام فقط
$role = requireRole([ROLE_ADMIN]);

$dir = __DIR__ . '/backups';
if (!is_dir($dir)) { @mkdir($dir, 0770, true); }
// لو ملف الحماية مش موجود نوقف، عشان النسخ ما تكونش مكشوفة
$backupGuard = $dir . '/.htaccess';
if (!is_dir($dir) || !is_file($backupGuard)) {
    http_response_code(503);
    exit('مجلد النسخ الاحتياطية غير محمي. أعد ملف backups/.htaccess ثم حاول مرة أخرى.');
}
// حماية المجلد حتى لو لم يعمل .htaccess: ملف فهرس فارغ يمنع عرض المحتويات
if (is_dir($dir) && !is_file($dir . '/index.html')) { @file_put_contents($dir . '/index.html', ''); }
$uid = (int)$_SESSION['user_id'];
$msg = "";
$err = "";

// نتحقق من كل عملية كتابة حتى لا تُسجّل نسخة ناقصة على أنها ناجحة.
function backupWrite($handle, $content) {
    $length = strlen($content);
    $offset = 0;
    while ($offset < $length) {
        $written = fwrite($handle, substr($content, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('تعذر كتابة النسخة الاحتياطية بالكامل. تحقق من مساحة القرص والصلاحيات.');
        }
        $offset += $written;
    }
}

// ===== إنشاء ملف SQL كامل لكل الجداول =====
function dumpDatabase($c, $file) {
    // فتح الملف بوضع x عشان ما نكتبش فوق نسخة موجودة
    $fh = fopen($file, 'xb');
    if (!$fh) { throw new Exception("تعذر إنشاء ملف النسخة. تأكد من صلاحيات مجلد backups."); }
    @chmod($file, 0600); // النسخة فيها بيانات حساسة
    try {
    backupWrite($fh, "-- نسخة احتياطية لمنظومة جيلان\n-- التاريخ: " . date('Y-m-d H:i:s') . "\n\n");
    backupWrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

    $tables = [];
    $res = $c->query("SHOW TABLES");
    while ($r = $res->fetch_row()) { $tables[] = $r[0]; }

    if (!$tables) { throw new RuntimeException("قاعدة البيانات لا تحتوي على جداول؛ أُلغيت النسخة لتجنب ملف فارغ."); }

    foreach ($tables as $t) {
        $create = $c->query("SHOW CREATE TABLE `" . str_replace("`", "``", $t) . "`")->fetch_row()[1];
        backupWrite($fh, "DROP TABLE IF EXISTS `" . str_replace("`", "``", $t) . "`;\n$create;\n\n");

        $rows = $c->query("SELECT * FROM `" . str_replace("`", "``", $t) . "`");
        $cols = [];
        foreach ($rows->fetch_fields() as $f) { $cols[] = "`" . str_replace("`", "``", $f->name) . "`"; }
        $head = "INSERT INTO `" . str_replace("`", "``", $t) . "` (" . implode(', ', $cols) . ") VALUES ";
        $batch = [];
        while ($r = $rows->fetch_row()) {
            $vals = [];
            foreach ($r as $v) { $vals[] = $v === null ? 'NULL' : "'" . $c->real_escape_string($v) . "'"; }
            $batch[] = "(" . implode(', ', $vals) . ")";
            if (count($batch) >= ($t === 'invoice_archive' ? 1 : 100)) { backupWrite($fh, $head . implode(",\n", $batch) . ";\n"); $batch = []; }
        }
        if ($batch) { backupWrite($fh, $head . implode(",\n", $batch) . ";\n"); }
        backupWrite($fh, "\n");
    }
    backupWrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
    if (!fflush($fh)) { throw new RuntimeException("تعذر حفظ النسخة بالكامل."); }
    if (!fclose($fh)) { throw new RuntimeException('تعذر إغلاق ملف النسخة بشكل سليم.'); }
    clearstatcache(true, $file);
    if (!is_file($file) || filesize($file) < 100) { throw new RuntimeException("النسخة الناتجة غير مكتملة."); }
    return count($tables);
    } catch (Throwable $e) {
        if (is_resource($fh)) { fclose($fh); }
        // لو فشلت الكتابة نحذف الملف الناقص
        if (is_file($file)) { @unlink($file); }
        throw $e;
    }
}

// ===== تنزيل نسخة =====
if (isset($_GET['dl'])) {
    $bid = (int)$_GET['dl'];
    $fileName = dbScalar($c, "SELECT file_path FROM backup WHERE backup_id = ?", "i", $bid);
    $r = $fileName === null ? null : [$fileName];
    $path = $r ? $dir . '/' . basename($r[0]) : '';
    if ($r && is_file($path)) {
        logAct($c, "تنزيل نسخة احتياطية رقم $bid");
        header('Content-Type: application/sql; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
    $err = "ملف النسخة غير موجود.";
}

// ===== إنشاء / حذف =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $name = 'jilan_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.sql';   // لاحقة عشوائية حتى لا يمكن تخمين اسم الملف
            $createdPath = $dir . '/' . $name;
            try {
                $n = dumpDatabase($c, $createdPath);
            } catch (Throwable $dumpError) {
                if (is_file($createdPath)) { @unlink($createdPath); }
                throw $dumpError;
            }
            $st = $c->prepare("INSERT INTO backup (user_id, file_path, created_at) VALUES (?, ?, NOW())");
            $st->bind_param("is", $uid, $name);
            if (!$st->execute()) {
                $st->close();
                throw new RuntimeException('تم إنشاء الملف لكن تعذر تسجيله في قائمة النسخ. الملف محفوظ باسم ' . $name);
            }
            $st->close();
            logAct($c, "إنشاء نسخة احتياطية ($n جدولًا)");
            $msg = "تم إنشاء النسخة الاحتياطية ($n جدولًا).";
        } elseif ($action === 'restore') {
            $bid = (int)($_POST['backup_id'] ?? 0);
            $fileName = dbScalar($c, "SELECT file_path FROM backup WHERE backup_id = ?", "i", $bid);
            $r = $fileName === null ? null : [$fileName];
            $path = $r ? $dir . '/' . basename($r[0]) : '';
            if (!$r || !is_file($path)) { throw new Exception("ملف النسخة غير موجود."); }
            if (trim($_POST['confirm'] ?? '') !== 'استرجاع') { throw new Exception("للتأكيد اكتب كلمة «استرجاع» في الخانة."); }
            if (!is_readable($path)) { throw new Exception('ملف النسخة غير قابل للقراءة.'); }
            // نتأكد أن حجم الملف مناسب للذاكرة قبل الاسترجاع
            $bytes = filesize($path);
            $memoryLimit = ini_get('memory_limit');
            $memoryBytes = -1;
            if (preg_match('/^([0-9]+)\s*([KMG]?)$/i', trim((string)$memoryLimit), $limitParts)) {
                $memoryBytes = (int)$limitParts[1];
                $unit = strtoupper($limitParts[2]);
                if ($unit === 'K') { $memoryBytes *= 1024; }
                elseif ($unit === 'M') { $memoryBytes *= 1024 * 1024; }
                elseif ($unit === 'G') { $memoryBytes *= 1024 * 1024 * 1024; }
            }
            if ($bytes === false || $bytes < 100) {
                throw new RuntimeException('ملف النسخة فارغ أو لا يمكن تحديد حجمه.');
            }
            if ($memoryBytes > 0 && ($bytes * 3) > ($memoryBytes - memory_get_usage(true))) {
                throw new RuntimeException('حجم النسخة أكبر من سعة الذاكرة المتاحة للاسترجاع الآمن. لم يتم تغيير قاعدة البيانات.');
            }
            $sql = file_get_contents($path);
            if ($sql === false || strpos($sql, 'نسخة احتياطية لمنظومة جيلان') === false) { throw new Exception("الملف ليس نسخة صالحة من المنظومة."); }

            // نسخة أمان من الوضع الحالي قبل أي تغيير
            $safety = 'jilan_before_restore_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.sql';
            try {
                dumpDatabase($c, $dir . '/' . $safety);
            } catch (Throwable $safetyError) {
                $safety = null; // ما تمش إنشاء نسخة أمان
                throw new RuntimeException('تعذر إنشاء نسخة الأمان قبل الاسترجاع؛ لم تتغير البيانات.', 0, $safetyError);
            }
            if (!is_file($dir . '/' . $safety) || filesize($dir . '/' . $safety) < 100) {
                throw new Exception('تعذر تأمين نسخة من البيانات الحالية. تم إلغاء الاسترجاع لحماية البيانات.');
            }

            // تنفيذ ملف النسخة (يحذف الجداول ويعيد إنشاءها ببياناتها)
            if (!$c->multi_query($sql)) {
                throw new RuntimeException('فشل بدء الاسترجاع: ' . $c->error);
            }
            // نتحقق من كل أمر، ولو فشل واحد ما نعتبرش الاسترجاع ناجح
            do {
                if ($rs = $c->store_result()) { $rs->free(); }
                if ($c->errno) { throw new RuntimeException('فشل أثناء الاسترجاع: ' . $c->error); }
                if (!$c->more_results()) { break; }
                if (!$c->next_result()) { throw new RuntimeException('فشل أثناء الاسترجاع: ' . $c->error); }
            } while (true);

            // قائمة النسخ رجعت لحالة وقت النسخة: نعيد تسجيل أي ملف موجود في المجلد وغير مسجّل
            try {
                $known = [];
                $kr = $c->query("SELECT file_path FROM backup");
                while ($k = $kr->fetch_row()) { $known[$k[0]] = true; }
                foreach (glob($dir . '/jilan_*.sql') as $fp) {
                    $bn = basename($fp);
                    if (isset($known[$bn])) { continue; }
                    $when = date('Y-m-d H:i:s', filemtime($fp));
                    $st = $c->prepare("INSERT INTO backup (user_id, file_path, created_at) VALUES (?, ?, ?)");
                    $st->bind_param("iss", $uid, $bn, $when);
                    $st->execute();
                    $st->close();
                }
                logAct($c, "استرجاع قاعدة البيانات من النسخة " . basename($path));
            } catch (Throwable $e2) { /* قد لا يكون حساب المسؤول موجودًا في النسخة القديمة */ }
            $msg = "تم استرجاع النسخة " . basename($path) . ". حُفظت نسخة أمان من الوضع السابق باسم $safety. ملفات الفواتير والتواقيع لا تدخل في النسخة وتبقى كما هي.";
        } elseif ($action === 'delete') {
            $bid = (int)($_POST['backup_id'] ?? 0);
            $fileName = dbScalar($c, "SELECT file_path FROM backup WHERE backup_id = ?", "i", $bid);
            $r = $fileName === null ? null : [$fileName];
            if ($r) {
                $deletePath = $dir . '/' . basename($r[0]);
                if (is_file($deletePath) && !unlink($deletePath)) {
                    throw new RuntimeException('تعذر حذف ملف النسخة؛ لم يُحذف سجلها.');
                }
                dbExecute($c, "DELETE FROM backup WHERE backup_id = ?", "i", $bid);
                logAct($c, "حذف نسخة احتياطية رقم $bid");
                $msg = "تم حذف النسخة.";
            }
        }
    } catch (Throwable $e) {
        $err = "تعذر تنفيذ العملية: " . $e->getMessage() . (!empty($safety) && is_file($dir . '/' . $safety) ? " (نسخة الأمان المحفوظة: $safety)" : "");
    }
}

$rows = $c->query("SELECT b.backup_id, b.file_path, b.created_at, e.full_name
                   FROM backup b LEFT JOIN user u ON b.user_id = u.user_id LEFT JOIN employee e ON u.employee_id = e.employee_id
                   ORDER BY b.backup_id DESC LIMIT 50");

$pageTitle = 'النسخ الاحتياطي';
include 'layout_top.php';
require __DIR__ . '/views/backup.php';
