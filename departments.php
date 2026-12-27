<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// لازم يكون مسجل دخول، ومسؤول النظام فقط
$role = requireRole([ROLE_ADMIN]);

$msg  = "";
$err  = "";
$edit = null;

// ===== تنفيذ العمليات =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id   = (int)($_POST['department_id'] ?? 0);
            $name = trim($_POST['department_name'] ?? '');

            if ($name === '') {
                $err = "اسم القسم مطلوب.";
            } else {
                $dup  = (int)dbScalar($c, "SELECT COUNT(*) FROM department WHERE department_name = ? AND department_id <> ?", "si", $name, $id);

                if ($dup > 0) {
                    $err = "يوجد قسم بنفس الاسم.";
                } elseif ($id > 0) {
                    $stmt = $c->prepare("UPDATE department SET department_name = ? WHERE department_id = ?");
                    $stmt->bind_param("si", $name, $id);
                    $stmt->execute();
                    $stmt->close();
                    logAct($c, "تعديل قسم: $name");
                    $msg = "تم حفظ التعديل.";
                } else {
                    $stmt = $c->prepare("INSERT INTO department (department_name, status) VALUES (?, 'نشط')");
                    $stmt->bind_param("s", $name);
                    $stmt->execute();
                    $stmt->close();
                    logAct($c, "إضافة قسم: $name");
                    $msg = "تمت إضافة القسم.";
                }
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['department_id'] ?? 0);
            if ((int)dbScalar($c, "SELECT COUNT(*) FROM employee WHERE department_id = ?", "i", $id) > 0) {
                $err = "لا يمكن حذف قسم فيه موظفون. انقلهم أولًا أو أوقف القسم.";
            } else {
                dbExecute($c, "DELETE FROM department WHERE department_id = ?", "i", $id);
                logAct($c, "حذف قسم رقم $id");
                $msg = "تم حذف القسم.";
            }
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['department_id'] ?? 0);
            $c->query("UPDATE department SET status = IF(status = 'نشط', 'موقوف', 'نشط') WHERE department_id = $id");
            logAct($c, "تغيير حالة قسم رقم $id");
            $msg = "تم تغيير حالة القسم.";
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}

// ===== قسم للتعديل =====
if (isset($_GET['edit'])) {
    $res = $c->query("SELECT department_id, department_name FROM department WHERE department_id = " . (int)$_GET['edit']);
    $edit = $res ? $res->fetch_assoc() : null;
}

// ===== قائمة الأقسام =====
$rows = $c->query("SELECT d.department_id, d.department_name, d.status,
                          (SELECT COUNT(*) FROM employee e WHERE e.department_id = d.department_id) AS emp_count
                   FROM department d
                   ORDER BY d.department_id");
?>
<?php
$pageTitle = 'إدارة الأقسام';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/departments.php';
