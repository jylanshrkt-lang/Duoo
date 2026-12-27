<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// الموظف: يطلب ويتابع عُهده. المشرف والمالي ومسؤول النظام: يستعرضون كل العُهد.
$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE, ROLE_STAFF]);

$isStaff = ($role == ROLE_STAFF);
$me  = myEmployeeId($c);
$msg = "";
$err = "";
$confirm = null;   // بيانات الطلب المنتظر تأكيده بالرقم الوظيفي
employeeNoSync($c);
$scope = custodyScope($c, $role);
// رمز يُستعمل مرة واحدة عشان الطلب ما يتكررش لو انضغط الزر مرتين
if ($isStaff && empty($_SESSION['custody_request_token'])) {
    $_SESSION['custody_request_token'] = bin2hex(random_bytes(32));
}

// ===== العمليات =====
if ($isStaff && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'request' || $action === 'confirm_request') {
            $amount = (float)normNumber($_POST['amount'] ?? '0');
            $reason = trim($_POST['reason'] ?? '');
            $beneficiary = (int)($_POST['employee_id'] ?? 0);   // صاحب العُهدة
            $knownEmployee = (int)dbScalar($c, "SELECT COUNT(*) FROM employee WHERE employee_id = ? AND status <> 'موقوف'", "i", $beneficiary);

            $requestToken = (string)($_POST['custody_request_token'] ?? '');
            if (!hash_equals($_SESSION['custody_request_token'], $requestToken)) {
                $err = "طلب العهدة موجود مسبقاً أو انتهت صلاحية النموذج. حدّث الصفحة.";
            } elseif (!$knownEmployee) {
                $err = "اختر الموظف صاحب العُهدة.";
            } elseif ($amount <= 0) {
                $err = "اكتب مبلغًا صحيحًا أكبر من صفر.";
            } elseif ($amount > 99999999) {
                $err = "المبلغ كبير جدًا.";
            } elseif ($reason === '') {
                $err = "اكتب سبب طلب العُهدة.";
            } elseif (jylanTextLength($reason) > 255) {
                $err = "السبب طويل (255 حرفًا كحد أقصى).";
            } elseif ($action === 'confirm_request'
                      && ($err = employeeNoProblem($c, $_SESSION['user_id'], $beneficiary, $_POST['employee_no'] ?? '')) === '') {
                $stmt = $c->prepare("INSERT INTO custody (employee_id, amount, reason, request_date, status, remaining_amount, requested_by)
                                     VALUES (?, ?, ?, NOW(), 'قيد المراجعة', 0, ?)");
                $requester = (int)$_SESSION['user_id'];
                $stmt->bind_param("idsi", $beneficiary, $amount, $reason, $requester);
                $stmt->execute();
                $newId = $c->insert_id;
                $stmt->close();
                $_SESSION['custody_request_token'] = bin2hex(random_bytes(32));
                logAct($c, "طلب عُهدة رقم $newId بمبلغ " . money($amount) . " بعد التحقق من الرقم الوظيفي");
                $ownerName = (string)dbScalar($c, "SELECT full_name FROM employee WHERE employee_id = ?", "i", $beneficiary);
                notifyRole($c, ROLE_SUPERVISOR, "طلب عُهدة جديد من " . $ownerName . " بمبلغ " . money($amount), "custody_view.php?id=" . $newId);
                $msg = "تم إرسال طلبك للمشرف. ستصلك إشعارات بالقرار.";
            } else {
                // الخطوة الأولى (أو رقم خاطئ): نعرض رسالة التأكيد
                $confirm = [
                    'employee_id' => $beneficiary, 'amount' => $amount, 'reason' => $reason,
                    'name' => (string)dbScalar($c, "SELECT full_name FROM employee WHERE employee_id = ?", "i", $beneficiary),
                ];
            }
        } elseif ($action === 'cancel') {
            $id = (int)($_POST['custody_id'] ?? 0);
            if (canSeeCustody($c, $role, $id) && cancelPendingCustody($c, $id, (int)dbScalar($c, "SELECT employee_id FROM custody WHERE custody_id = ?", "i", $id))) {
                $msg = "تم إلغاء الطلب.";
            } else {
                $err = "لا يمكن إلغاء هذا الطلب (تمت مراجعته أو ليس طلبك).";
            }
        }
    } catch (Throwable $e) {
        $err = ($action === 'request' && $e instanceof mysqli_sql_exception && (int)$e->getCode() === 1062)
            ? "رقم العهدة موجود مسبقاً." : opFailedMsg($e);
    }
}

// ===== القائمة =====
$filter = $_GET['s'] ?? '';
$valid  = ['قيد المراجعة', 'معتمدة', 'مرفوضة', 'مصروفة', 'مغلقة'];
if (!in_array($filter, $valid)) { $filter = ''; }

$where = [$scope];
if ($filter !== '') { $where[] = "cu.status = '" . $c->real_escape_string($filter) . "'"; }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$rows = $c->query("SELECT cu.custody_id, cu.amount, cu.reason, cu.request_date, cu.status, cu.remaining_amount, e.full_name
                   FROM " . SQL_CUSTODY_EMP . "
                   $sqlWhere ORDER BY cu.custody_id DESC LIMIT 200");

$counts = [];
$cr = $c->query("SELECT cu.status, COUNT(*) FROM custody cu WHERE $scope GROUP BY cu.status");
while ($r = $cr->fetch_row()) { $counts[$r[0]] = (int)$r[1]; }
$totalAll = array_sum($counts);

$pageTitle = 'العُهد المالية';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/custody.php';
