<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// لازم يكون مسجل دخول: الموظف (استعلام) ومسؤول المخزن (استعلام + حركات)
$role = requireRole([ROLE_STAFF, ROLE_STORE]);

$isKeeper = ($role === ROLE_STORE);

$msg = "";
$err = "";
itemEnsureArchive($c);

// ربط الوارد بمصروف معتمد (مصدر الشراء). يعمل فقط لو العمود موجود (موجود في قاعدة البيانات).
$hasExpLink = false;
try { $hasExpLink = $c->query("SHOW COLUMNS FROM stockmovement LIKE 'expense_id'")->num_rows > 0; } catch (Throwable $e) {}

// ===== تسجيل حركة (مسؤول المخزن فقط) =====
$action = $_POST['action'] ?? '';
if ($isKeeper && $_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'move_edit' || $action === 'move_cancel')) {
    try {
        $newQty = $action === 'move_cancel' ? null : (int)normNumber($_POST['quantity'] ?? '0');
        $res = movementCorrect($c, (int)($_POST['movement_id'] ?? 0), $newQty, (int)($_POST['employee_id'] ?? 0), $_POST['reason'] ?? '', $_SESSION['user_id']);
        if ($res[0]) { $msg = $res[1]; } else { $err = $res[1]; }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
} elseif ($isKeeper && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $item = (int)($_POST['item_id'] ?? 0);
    $type = $_POST['movement_type'] ?? '';
    $qty  = (int)($_POST['quantity'] ?? 0);
    $emp  = (int)($_POST['employee_id'] ?? 0);
    $exp  = $hasExpLink ? (int)($_POST['expense_id'] ?? 0) : 0;

    try {
        if ($item <= 0) {
            $err = "اختر الصنف.";
        } elseif (!in_array($type, ['وارد', 'صرف'])) {
            $err = "اختر نوع الحركة.";
        } elseif ($qty <= 0) {
            $err = "الكمية لازم تكون أكبر من صفر.";
        } elseif ($emp <= 0) {
            $err = $type === 'وارد' ? "اختر الموظف اللي جاب الصنف." : "اختر الموظف المستلم.";
        } elseif ($type === 'وارد' && $exp > 0 && (int)$c->query("SELECT COUNT(*) FROM expense WHERE expense_id = $exp AND status = 'معتمد'")->fetch_row()[0] === 0) {
            $err = "المصروف المختار غير موجود أو غير معتمد.";
        } else {
            $c->begin_transaction();

            if ($type === 'وارد') {
                $stmt = $c->prepare("UPDATE item SET quantity = quantity + ? WHERE item_id = ? AND archived_at IS NULL");
                $stmt->bind_param("ii", $qty, $item);
                $stmt->execute();
                $ok = ($stmt->affected_rows === 1);
                $stmt->close();
            } else {
                // الصرف ينجح فقط لو الكمية المتاحة تكفي
                $stmt = $c->prepare("UPDATE item SET quantity = quantity - ? WHERE item_id = ? AND quantity >= ? AND archived_at IS NULL");
                $stmt->bind_param("iii", $qty, $item, $qty);
                $stmt->execute();
                $ok = ($stmt->affected_rows === 1);
                $stmt->close();
            }

            if (!$ok) {
                $c->rollback();
                $err = ($type === 'صرف') ? "الكمية المتاحة لا تكفي." : "الصنف غير موجود.";
            } else {
                if ($type === 'وارد' && $hasExpLink) {
                    $expParam = $exp > 0 ? $exp : null;   // مصدر الشراء (اختياري)
                    $stmt = $c->prepare("INSERT INTO stockmovement (item_id, employee_id, expense_id, movement_type, quantity, movement_date)
                                         VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt->bind_param("iiisi", $item, $emp, $expParam, $type, $qty);
                } else {
                    $stmt = $c->prepare("INSERT INTO stockmovement (item_id, employee_id, movement_type, quantity, movement_date)
                                         VALUES (?, ?, ?, ?, NOW())");
                    $stmt->bind_param("iisi", $item, $emp, $type, $qty);
                }
                $stmt->execute();
                $stmt->close();
                $c->commit();
                logAct($c, "حركة مخزون ($type) للصنف رقم {$item}، الكمية {$qty}" . ($exp > 0 ? "، مصدرها المصروف رقم $exp" : ""));
                $msg = ($type === 'وارد') ? "تم تسجيل الوارد." : "تم تسجيل الصرف.";

                // تنبيه مسؤولي المخزن لو الصنف وصل حدّ إعادة الطلب
                if ($type === 'صرف') {
                    $r = $c->query("SELECT item_name, quantity, reorder_level FROM item WHERE item_id = $item")->fetch_assoc();
                    if ($r && (int)$r['quantity'] <= (int)$r['reorder_level']) {
                        notifyRole($c, ROLE_STORE, "الصنف «" . $r['item_name'] . "» وصل حدّ إعادة الطلب (المتبقي " . (int)$r['quantity'] . ")", "inventory.php");
                    }
                }
            }
        }
    } catch (Throwable $e) {
        try { $c->rollback(); } catch (Throwable $e2) {}
        $err = opFailedMsg($e);
    }
}

// ===== الأصناف =====
$items = $c->query("SELECT item_id, item_name, item_number, `type`, unit, quantity, reorder_level
                    FROM item WHERE archived_at IS NULL ORDER BY item_name");

if ($isKeeper) {
    // قائمة الأصناف للنموذج (نسخة ثانية من الاستعلام)
    $itemOptions = $c->query("SELECT item_id, item_name, unit, quantity FROM item WHERE archived_at IS NULL ORDER BY item_name");
    $emps = $c->query("SELECT employee_id, full_name FROM employee WHERE status = 'نشط' ORDER BY full_name");
    $expOptions = $hasExpLink ? $c->query("SELECT expense_id, description, amount, expense_date FROM expense WHERE status = 'معتمد' ORDER BY expense_id DESC LIMIT 50") : null;
    $moves = $c->query("SELECT m.movement_id, m.cancelled_at, m.cancel_reason, m.movement_date, m.movement_type, m.quantity, i.item_name, i.unit, e.full_name" . ($hasExpLink ? ", m.expense_id" : ", NULL AS expense_id") . "
                        FROM stockmovement m
                        JOIN item i ON m.item_id = i.item_id
                        LEFT JOIN employee e ON m.employee_id = e.employee_id
                        ORDER BY m.movement_id DESC LIMIT 50");
    // الحركة المختارة للتعديل
    $editMove = null;
    if (isset($_GET['move'])) {
        $editMove = $c->query("SELECT m.movement_id, m.employee_id, m.movement_type, m.quantity, m.movement_date, i.item_name, i.unit
                               FROM stockmovement m JOIN item i ON i.item_id = m.item_id
                               WHERE m.cancelled_at IS NULL AND m.movement_id = " . (int)$_GET['move'])->fetch_assoc();
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $msg !== '') { $editMove = null; }
    }
    $allEmps = $editMove ? $c->query("SELECT employee_id, full_name FROM employee ORDER BY full_name") : null;
}
?>
<?php
$pageTitle = 'المخزون';
include 'layout_top.php';
require __DIR__ . '/views/inventory.php';
