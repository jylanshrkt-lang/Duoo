<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
include_once "datepick.php";

// الموظف المالي: يسجل المصروفات بفواتيرها ويعدّلها ويراجعها. موظف العُهد: يستعرض. المشرف ومسؤول النظام: يستعرضون.
$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE, ROLE_STAFF]);

$isStaff   = ($role == ROLE_STAFF);
$isFinance = ($role == ROLE_FINANCE);
$canRecord = $isFinance;
$me  = (int)myEmployeeId($c);
$msg = "";
$err = "";

// الإجراء المختار: list (السجل) | add (إضافة) | review (مراجعة) | edit (تعديل). غير المالي: عرض السجل فقط.
$view = $_GET['view'] ?? 'list';
if (!$canRecord || !in_array($view, ['list', 'add', 'review', 'edit'], true)) { $view = 'list'; }

// عرض نتائج فحص الفواتير المحفوظة سابقًا
$rechecks = [];
try {
    $rr = $c->query("SELECT invoice_id,result_note FROM invoice_recheck");
    while ($x = $rr->fetch_assoc()) { $rechecks[(int)$x['invoice_id']] = $x['result_note']; }
} catch (Throwable $e) { /* الجدول يتنشأ عند أول فحص */ }

if ($canRecord && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $cid    = (int)($_POST['custody_id'] ?? 0);
            $amount = (float)normNumber($_POST['amount'] ?? '0');
            $date   = $_POST['expense_date'] ?? '';
            $desc   = trim($_POST['description'] ?? '');

            $cu = $c->query("SELECT employee_id, status, remaining_amount FROM custody WHERE custody_id = $cid")->fetch_assoc();
            $invHash = '';
            $f  = $_FILES['invoice'] ?? null;
            $ext = $f ? strtolower(pathinfo($f['name'] ?? '', PATHINFO_EXTENSION)) : '';

            if (!$cu || $cu['status'] !== 'مصروفة') {
                $err = "اختر عُهدة مفعّلة.";
            } elseif ($amount <= 0) {
                $err = "اكتب مبلغ المصروف.";
            } elseif ($amount > (float)$cu['remaining_amount'] + 0.001) {
                $err = "المبلغ أكبر من المتبقي في العُهدة (" . money($cu['remaining_amount']) . ").";
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) {
                $err = "تاريخ المصروف غير صحيح (لا يكون في المستقبل).";
            } elseif ($desc === '' || jylanTextLength($desc) > 255) {
                $err = "اكتب وصف المصروف (255 حرفًا كحد أقصى).";
            } elseif (!$f || ($f['error'] ?? 4) === UPLOAD_ERR_NO_FILE) {
                $err = "أرفق صورة الفاتورة (إلزامي).";
            } elseif ($f['error'] !== UPLOAD_ERR_OK) {
                $err = "تعذر رفع الملف، جرّب ملفًا أصغر.";
            } elseif ($f['size'] > 3 * 1024 * 1024) {
                $err = "حجم الفاتورة أكبر من 3 ميغابايت.";
            } elseif (in_array($ext, ['heic', 'heif'])) {
                $err = "صيغة HEIC (صور الآيفون) غير مدعومة. صوّر الفاتورة كـ JPG أو خذ لها لقطة شاشة وارفعها.";
            } else {
                // نعتمد على محتوى الملف الحقيقي لا على اسمه، ونصحح الامتداد تلقائيًا
                // (مثلًا صورة WebP أو PNG محفوظة باسم .jpg كانت تُرفض سابقًا)
                $realExt = detectFileType($f['tmp_name']);
                if ($realExt === '') {
                    $err = "الملف ليس صورة (JPG / PNG / WebP) أو PDF صالحًا.";
                } else {
                    $ext  = $realExt;
                    $name = 'inv_' . $cid . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    $dest = uploadDir('invoices') . '/' . $name;
                    $invHash = (string)@hash_file('sha256', $f['tmp_name']);
                    if (!move_uploaded_file($f['tmp_name'], $dest)) {
                        $err = "تعذر حفظ الفاتورة. تأكد من صلاحيات مجلد uploads.";
                    } else {
                        // تسجيل المصروف + خصمه من الخزينة + التصنيف والفحص الذكي (كلها في معاملة واحدة)
                        $res = recordExpense($c, $cid, (int)$cu['employee_id'], $amount, $date, $desc, $name, $invHash);
                        if ($res[0]) { $msg = $res[1]; }
                        else { @unlink($dest); $err = $res[1]; }
                    }
                }
            }

        } elseif ($action === 'delete') {
            $eid = (int)($_POST['expense_id'] ?? 0);
            $paths = [];
            // كل خطوات الحذف تنجح معًا أو تتراجع معًا
            $c->begin_transaction();
            try {
                $ex = $c->query("SELECT ex.custody_id, ex.status, cu.status AS cstatus
                                 FROM expense ex JOIN custody cu ON ex.custody_id = cu.custody_id
                                 WHERE ex.expense_id = $eid FOR UPDATE")->fetch_assoc();
                if ($ex && $ex['status'] === 'قيد المراجعة' && $ex['cstatus'] === 'مصروفة') {
                    $files = $c->query("SELECT file_path FROM invoice WHERE expense_id = $eid");
                    while ($fr = $files->fetch_row()) { $paths[] = uploadDir('invoices') . '/' . basename($fr[0]); }
                    $c->query("DELETE FROM invoice WHERE expense_id = $eid");
                    $c->query("DELETE FROM expense WHERE expense_id = $eid");
                    treasuryRefund($c, $eid, "إلغاء المصروف رقم $eid (حذف)");
                    recalcRemaining($c, $ex['custody_id']);
                    logAct($c, "حذف المصروف رقم $eid");
                    $c->commit();
                    foreach ($paths as $p) { @unlink($p); }   // الملفات تُحذف بعد نجاح الحذف فقط
                    $msg = "تم حذف المصروف.";
                } else {
                    $c->rollback();
                    $err = "لا يمكن حذف هذا المصروف.";
                }
            } catch (Throwable $e) {
                $c->rollback();
                throw $e;
            }
        } elseif ($action === 'edit' && $isFinance) {
            $res = editExpense($c, (int)($_POST['expense_id'] ?? 0), (float)normNumber($_POST['amount'] ?? '0'),
                               $_POST['expense_date'] ?? '', trim($_POST['description'] ?? ''));
            if ($res[0]) { $msg = $res[1]; } else { $err = $res[1]; }
        } elseif ($action === 'review') {
            $eid = (int)($_POST['expense_id'] ?? 0);
            list($ok, $text) = reviewExpense($c, $eid, $_POST['decision'] ?? '', trim($_POST['note'] ?? ''));
            if ($ok) { $msg = $text; logAct($c, "$text رقم $eid"); } else { $err = $text; }
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}

// عُهدي المصروفة (للنموذج)
$myCustodies = null;
if ($canRecord) {
    $myCustodies = spendableCustodies($c);
}

$editRow = null;
if ($view === 'edit' && !empty($_GET['edit'])) {
    $editRow = $c->query("SELECT expense_id, amount, expense_date, description FROM expense WHERE expense_id = " . (int)$_GET['edit'])->fetch_assoc();
}
// شروط ثابتة حسب الإجراء (لا تدخل فيها أي قيمة من المستخدم)
$filters = [
    'review' => "WHERE ex.status = 'قيد المراجعة'",
    'edit'   => "WHERE ex.status <> 'مرفوض' AND cu.status = 'مصروفة'",
];
$where = $filters[$view] ?? "";
if ($isStaff) { $where = "WHERE " . custodyScope($c, $role); }   // الموظف يرى مصروفات عُهده فقط
$pendingCount = (int)$c->query("SELECT COUNT(*) FROM expense WHERE status = 'قيد المراجعة'")->fetch_row()[0];
$rows = $c->query("SELECT ex.expense_id, ex.custody_id, ex.amount, ex.expense_date, ex.description, ex.status, ex.review_note, ex.category, ex.ai_note, ex.risk_score,
                          i.invoice_id, i.file_path AS inv_file, e.full_name, cu.status AS cstatus
                   FROM expense ex
                   JOIN custody cu ON ex.custody_id = cu.custody_id
                   " . SQL_JOIN_EMP . "
                   LEFT JOIN invoice i ON i.expense_id = ex.expense_id
                   $where ORDER BY ex.expense_id DESC LIMIT 200");

$pageTitle = 'المصروفات';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/expenses.php';
