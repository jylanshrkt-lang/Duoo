<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
require_once __DIR__ . "/lib/Totp.php";
totpEnsureSchema($c);

// مسؤول النظام يدير الحسابات؛ المشرف يطّلع على السجل فقط.
$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR]);
$canManageUsers = ((int)$role === ROLE_ADMIN);

$me   = (int)$_SESSION['user_id'];
$msg  = "";
$err  = "";
$edit = null;

// ===== تنفيذ العمليات =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canManageUsers) {
    http_response_code(403);
    exit('ليس لديك صلاحية لتعديل حسابات المستخدمين.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id       = (int)($_POST['user_id'] ?? 0);
            $emp      = (int)($_POST['employee_id'] ?? 0);
            $role     = (int)($_POST['role_id'] ?? 0);
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';

            // لا يغيّر المسؤول دور حسابه بنفسه حتى لا يفقد صلاحياته
            if ($id > 0 && $id === $me) {
                $role = (int)$_SESSION['role_id'];
            }

            $dup = (int)dbScalar($c, "SELECT COUNT(*) FROM user WHERE username = ? AND user_id <> ?", "si", $username, $id);

            if ($username === '') {
                $err = "اسم المستخدم مطلوب.";
            } elseif (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username)) {
                $err = "اسم المستخدم حروف إنجليزية وأرقام فقط (3 أحرف على الأقل).";
            } elseif ($dup > 0) {
                $err = "اسم المستخدم مستخدم مسبقًا.";
            } elseif ($role <= 0) {
                $err = "اختر الصلاحية.";
            } elseif (($taken = roleTaken($c, $role, $id)) !== '') {
                $err = $taken;
            } elseif ($id == 0 && $emp <= 0) {
                $err = "اختر الموظف.";
            } elseif (($id == 0 || $password !== '') && passwordProblem($password) != "") {
                $err = passwordProblem($password);
            } elseif ($id == 0) {
                $hasAcc = dbScalar($c, "SELECT COUNT(*) FROM user WHERE employee_id = ?", "i", $emp);
                if ($hasAcc > 0) {
                    $err = "هذا الموظف لديه حساب بالفعل.";
                } else {
                    $hash = password_hash(loginCanonPassword($password), PASSWORD_DEFAULT);
                    $stmt = $c->prepare("INSERT INTO user (employee_id, role_id, username, password, status) VALUES (?, ?, ?, ?, 'مفعّل')");
                    $stmt->bind_param("iiss", $emp, $role, $username, $hash);
                    $stmt->execute();
                    $stmt->close();
                    logAct($c, "إضافة مستخدم: $username");
                    $msg = "تم إنشاء الحساب.";
                }
            } else {
                if ($password !== '') {
                    $hash = password_hash(loginCanonPassword($password), PASSWORD_DEFAULT);
                    $stmt = $c->prepare("UPDATE user SET role_id = ?, username = ?, password = ? WHERE user_id = ?");
                    $stmt->bind_param("issi", $role, $username, $hash, $id);
                } else {
                    $stmt = $c->prepare("UPDATE user SET role_id = ?, username = ? WHERE user_id = ?");
                    $stmt->bind_param("isi", $role, $username, $id);
                }
                $stmt->execute();
                $stmt->close();
                logAct($c, "تعديل مستخدم: $username");
                $msg = "تم حفظ التعديل.";
            }
        } elseif ($action === 'resetpin') {
            $id = (int)($_POST['user_id'] ?? 0);
            dbExecute($c, "UPDATE user SET pin_hash = NULL, login_fails = 0, login_locked_until = NULL WHERE user_id = ?", "i", $id);
            logAct($c, "إعادة تعيين الرمز السري وفك قفل الحساب رقم $id");
            $msg = "تم مسح الرمز السري وفك قفل الحساب. سيسجّل المستخدم رمزًا جديدًا عند دخوله.";
        } elseif ($action === 'resettotp') {
            $id = (int)($_POST['user_id'] ?? 0);
            dbExecute($c, "UPDATE user SET totp_secret = NULL, totp_enabled = 0, totp_fails = 0, totp_locked_until = NULL, totp_last_step = 0 WHERE user_id = ?", "i", $id);
            logAct($c, "إلغاء ربط رمز الهاتف للمستخدم رقم $id");
            $msg = "تم إلغاء ربط الهاتف لهذا المستخدم. يربط هاتفه من جديد من «حسابي».";
        } elseif ($action === 'resetsig') {
            $id = (int)($_POST['user_id'] ?? 0);
            $st = $c->prepare("SELECT path1, path2 FROM signature_ref WHERE user_id = ?");
            try {
                $st->bind_param("i", $id);
                $st->execute();
                $st->bind_result($path1, $path2);
                $r = $st->fetch() ? [$path1, $path2] : null;
            } finally { $st->close(); }
            if ($r) {
                foreach ($r as $f) { @unlink(__DIR__ . '/uploads/signatures/' . basename($f)); }
                dbExecute($c, "DELETE FROM signature_ref WHERE user_id = ?", "i", $id);
                logAct($c, "إعادة تعيين التوقيع المرجعي للمستخدم رقم $id");
                $msg = "تمت إعادة تعيين التوقيع المرجعي، وعلى المشرف تسجيله من جديد.";
            } else { $err = "لا يوجد توقيع مرجعي لهذا المستخدم."; }
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['user_id'] ?? 0);
            if ($id === $me) {
                $err = "لا يمكنك إيقاف حسابك الحالي.";
            } elseif (($u = $c->query("SELECT role_id, status FROM user WHERE user_id = $id")->fetch_assoc()) && $u['status'] !== 'مفعّل' && ($taken = roleTaken($c, (int)$u['role_id'], $id)) !== '') {
                $err = $taken;
            } else {
                dbExecute($c, "UPDATE user SET status = IF(status = 'مفعّل', 'موقوف', 'مفعّل') WHERE user_id = ?", "i", $id);
                logAct($c, "تغيير حالة مستخدم رقم $id");
                $msg = "تم تغيير حالة الحساب.";
            }
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}

// ===== حساب للتعديل =====
if ($canManageUsers && isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $st = $c->prepare("SELECT u.user_id, u.employee_id, u.role_id, u.username, e.full_name
                      FROM user u LEFT JOIN employee e ON u.employee_id = e.employee_id
                      WHERE u.user_id = ?");
    try {
        $st->bind_param("i", $editId);
        $st->execute();
        $st->bind_result($editUser, $editEmployee, $editRole, $editName, $editFullName);
        $edit = $st->fetch() ? ['user_id' => $editUser, 'employee_id' => $editEmployee,
            'role_id' => $editRole, 'username' => $editName, 'full_name' => $editFullName] : null;
    } finally { $st->close(); }
}

// ===== الأدوار =====
$roles = $c->query("SELECT role_id, role_name FROM role ORDER BY role_id");

// ===== موظفون نشطون بدون حساب =====
$free = $c->query("SELECT employee_id, full_name FROM employee
                   WHERE status = 'نشط' AND employee_id NOT IN (SELECT employee_id FROM user)
                   ORDER BY full_name");

// ===== قائمة المستخدمين =====
$rows = $c->query("SELECT u.user_id, u.role_id, u.username, u.status, e.full_name, r.role_name
                   FROM user u
                   LEFT JOIN employee e ON u.employee_id = e.employee_id
                   LEFT JOIN role r ON u.role_id = r.role_id
                   ORDER BY u.user_id");
?>
<?php
$pageTitle = 'إدارة المستخدمين';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/users.php';
