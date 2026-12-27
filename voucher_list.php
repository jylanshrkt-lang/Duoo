<?php
require_once __DIR__ . '/session.php';
include 'db.php';
include_once 'functions.php';
$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE]);
$isFinance = ($role == ROLE_FINANCE);
$msg = "";
$err = "";

generalEnsure($c);
if (empty($_SESSION['voucher_token'])) { $_SESSION['voucher_token'] = bin2hex(random_bytes(16)); }

// عرض فاتورة مصروف شركة (الأدوار المسموحة أعلاه فقط)
if (isset($_GET['invoice'])) {
    $name = (string)dbScalar($c, "SELECT invoice_file FROM company_expense WHERE expense_no = ?", "i", (int)$_GET['invoice']);
    $path = uploadDir('invoices') . '/' . basename($name);
    $type = $name !== '' && is_file($path) ? detectFileType($path) : '';
    if ($type === '') { http_response_code(404); exit("ملف الفاتورة غير موجود."); }
    header('Content-Type: ' . ($type === 'pdf' ? 'application/pdf' : 'image/' . ($type === 'jpg' ? 'jpeg' : $type)));
    readfile($path);
    exit;
}

if ($isFinance && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'company') {
    if (!hash_equals($_SESSION['voucher_token'], (string)($_POST['voucher_token'] ?? ''))) {
        $err = "تم إرسال هذا النموذج من قبل. حدّث الصفحة.";
    } else {
        list($file, $err) = saveCompanyInvoice($_FILES['invoice'] ?? null);
        if ($err === '') {
            list($ok, $text) = createCompanyExpense($c, (float)normNumber($_POST['amount'] ?? '0'), $_POST['category'] ?? '',
                trim($_POST['beneficiary'] ?? ''), trim($_POST['reason'] ?? ''), $file);
            if ($ok) { $msg = $text; $_SESSION['voucher_token'] = bin2hex(random_bytes(16)); }
            else { $err = $text; @unlink(uploadDir('invoices') . '/' . $file); }
        }
    }
}

// إصدار يدوي: فقط للعُهد المعتمدة التي تعذر إصدار سندها تلقائيًا
if ($isFinance && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'voucher') {
    try {
        $id  = (int)($_POST['custody_id'] ?? 0);
        $res = issueVoucher($c, $id, '');
        if ($res[0]) {
            logAct($c, "إصدار سند الصرف " . $res[2] . " للعُهدة رقم $id");
            $emp = (int)$c->query("SELECT employee_id FROM custody WHERE custody_id = $id")->fetch_row()[0];
            $ou  = userIdOfEmployee($c, $emp);
            if ($ou) { notifyUsers($c, [$ou], "صدر سند صرف العُهدة رقم $id برقم " . $res[2] . ".", "custody_view.php?id=$id"); }
            $msg = $res[1];
        } else { $err = $res[1]; }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}
$toPay = $isFinance ? $c->query("SELECT cu.custody_id, cu.amount, cu.reason, e.full_name
                    FROM " . SQL_CUSTODY_EMP . "
                    WHERE cu.status = 'معتمدة' AND NOT EXISTS (SELECT 1 FROM paymentvoucher v WHERE v.custody_id = cu.custody_id)
                    ORDER BY cu.custody_id") : null;
$company = $c->query("SELECT expense_no, voucher_date, beneficiary, amount, category, reason, txn_id FROM company_expense ORDER BY expense_no DESC LIMIT 100");
$pageTitle = 'سندات الصرف';
$vouchers = $c->query('SELECT voucher_id, voucher_no, voucher_date, beneficiary, amount, custody_id FROM paymentvoucher ORDER BY voucher_id DESC LIMIT 100');
include 'layout_top.php';
require __DIR__ . '/views/voucher_list.php';
