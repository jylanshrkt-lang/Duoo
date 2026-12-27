<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// سند الصرف: عرض جاهز للطباعة أو الحفظ كـ PDF من المتصفح
$role = requireLogin();
$me   = myEmployeeId($c);
$id   = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit("رقم السند غير صالح.");
}

$voucherResult = $c->query("SELECT v.*, cu.employee_id, cu.approved_by, e.full_name, e.job_title, d.department_name,
                       fe.full_name AS issuer
                FROM paymentvoucher v
                JOIN custody cu ON v.custody_id = cu.custody_id
                " . SQL_JOIN_EMP . "
                " . SQL_JOIN_DEPT . "
                LEFT JOIN user fu ON v.issued_by = fu.user_id
                LEFT JOIN employee fe ON fu.employee_id = fe.employee_id
                WHERE v.voucher_id = $id");
if (!$voucherResult) {
    error_log("Voucher query failed: " . $c->error);
    http_response_code(500);
    exit("تعذر تحميل السند حاليًا.");
}
$v = $voucherResult->fetch_assoc();
if (!$v) { http_response_code(404); exit("السند غير موجود."); }
if (!((int)$v['employee_id'] === $me || roleInList($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE]) || ($role === ROLE_STAFF && canSeeCustody($c, $role, $v['custody_id'])))) { http_response_code(403); exit("ليس لديك صلاحية لعرض هذا السند."); }

$signatureResult = $c->query("SELECT s.signature_id, e.full_name
                  FROM signature s JOIN user u ON s.user_id = u.user_id JOIN employee e ON u.employee_id = e.employee_id
                  WHERE s.custody_id = " . (int)$v['custody_id'] . " ORDER BY s.signature_id DESC LIMIT 1");
if (!$signatureResult) {
    error_log("Voucher signature query failed: " . $c->error);
}
$sig = $signatureResult ? $signatureResult->fetch_assoc() : null;
// لو ملف التوقيع غير موجود على الجهاز لا نعرض صورة مكسورة
$sigImg = false;
if ($sig) {
    $sp = $c->query("SELECT signature_path FROM signature WHERE signature_id = " . (int)$sig['signature_id'])->fetch_row();
    $sigImg = $sp && is_file(__DIR__ . '/uploads/signatures/' . basename(str_replace('\\', '/', (string)$sp[0])));
}

$pageTitle = 'سند صرف ' . $v['voucher_no'];
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/voucher.php';
