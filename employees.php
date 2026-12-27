<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// لازم يكون مسجل دخول، ومسؤول النظام فقط
$role = requireRole([ROLE_ADMIN]);

$msg  = "";
$err  = "";
$edit = null;
employeeNoSync($c);

// ===== تنفيذ العمليات =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id    = (int)($_POST['employee_id'] ?? 0);
            $name  = trim($_POST['full_name'] ?? '');
            $dept  = (int)($_POST['department_id'] ?? 0);
            $job   = trim($_POST['job_title'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');

            // توحيد المسافات عشان ما يتكرر نفس الاسم
            $name = jylanEmployeeName($name);
            if ($name === '') {
                $err = "اسم الموظف مطلوب.";
            } elseif ($dept <= 0) {
                $err = "اختر القسم.";
            } elseif (!jylanValidEmployeePhone($phone)) {
                $err = "رقم الهاتف لازم يكون 10 أرقام ويبدأ بـ 091 أو 092 أو 093 أو 094.";
            } elseif ($email === '' || !preg_match('/\A[A-Za-z0-9._%+\-]+@(?:gmail\.com|icloud\.com)\z/i', $email)) {
                $err = "البريد الإلكتروني مطلوب ولازم يكون من نوع @gmail.com أو @icloud.com فقط.";
            } else {
                // فحص تكرار الاسم ورقم الهاتف (مع استثناء الموظف نفسه عند التعديل)
                $existing = $c->prepare("SELECT employee_id, full_name, phone FROM employee WHERE employee_id <> ?");
                if (!$existing) { throw new RuntimeException('Failed to prepare duplicate check'); }
                $existing->bind_param("i", $id);
                $existing->execute();
                $existing->bind_result($existingId, $existingName, $existingPhone);
                $duplicateName = false;
                $duplicatePhone = false;
                while ($existing->fetch()) {
                    $normalized = jylanEmployeeName($existingName);
                    if (function_exists('mb_strtolower')) {
                        $duplicateName = $duplicateName || mb_strtolower($normalized, 'UTF-8') === mb_strtolower($name, 'UTF-8');
                    } else {
                        $duplicateName = $duplicateName || $normalized === $name;
                    }
                    if (trim((string)$existingPhone) === $phone) { $duplicatePhone = true; }
                }
                $existing->close();
                if ($duplicateName) {
                    $err = "هذا الموظف مسجل مسبقًا بنفس الاسم، لا يمكن إضافته مرتين.";
                } elseif ($duplicatePhone) {
                    $err = "رقم الهاتف مستخدم مسبقًا لموظف آخر.";
                } elseif ($id > 0) {
                    $stmt = $c->prepare("UPDATE employee SET full_name = ?, department_id = ?, job_title = ?, phone = ?, email = ? WHERE employee_id = ?");
                    $stmt->bind_param("sisssi", $name, $dept, $job, $phone, $email, $id);
                    $stmt->execute();
                    $stmt->close();
                    logAct($c, "تعديل موظف: $name");
                    $msg = "تم حفظ التعديل.";
                } else {
                    $stmt = $c->prepare("INSERT INTO employee (full_name, department_id, job_title, phone, email, status) VALUES (?, ?, ?, ?, ?, 'نشط')");
                    $stmt->bind_param("sisss", $name, $dept, $job, $phone, $email);
                    $stmt->execute();
                    $newId = (int)$c->insert_id;
                    $stmt->close();
                    employeeNoSync($c);   // الرقم الوظيفي يتولد تلقائيًا
                    $no = (int)dbScalar($c, "SELECT employee_no FROM employee WHERE employee_id = ?", "i", $newId);
                    logAct($c, "إضافة موظف: $name");
                    $msg = "تمت إضافة الموظف. الرقم الوظيفي: $no";
                }
            }
        } elseif ($action === 'toggle') {
            // الموظف لا يُحذف، يُوقف فقط للحفاظ على سجلاته
            $id = (int)($_POST['employee_id'] ?? 0);
            $c->query("UPDATE employee SET status = IF(status = 'نشط', 'موقوف', 'نشط') WHERE employee_id = $id");
            logAct($c, "تغيير حالة موظف رقم $id");
            $msg = "تم تغيير حالة الموظف.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}

// ===== موظف للتعديل =====
if (isset($_GET['edit'])) {
    $res = $c->query("SELECT employee_id, full_name, department_id, job_title, phone, email
                      FROM employee WHERE employee_id = " . (int)$_GET['edit']);
    $edit = $res ? $res->fetch_assoc() : null;
}

// ===== الأقسام (للقائمة المنسدلة) =====
$depts = $c->query("SELECT department_id, department_name FROM department WHERE status = 'نشط' ORDER BY department_name");

// ===== قائمة الموظفين =====
$rows = $c->query("SELECT e.employee_id, e.employee_no, e.full_name, e.job_title, e.phone, e.email, e.status, d.department_name
                   FROM employee e
                   " . SQL_JOIN_DEPT . "
                   ORDER BY e.employee_id DESC");
?>
<?php
$pageTitle = 'إدارة الموظفين';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/employees.php';
