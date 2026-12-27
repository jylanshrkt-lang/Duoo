<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// لازم يكون مسجل دخول، ومسؤول المخزن فقط
$role = requireRole([ROLE_STORE]);

$msg  = "";
$err  = "";
$edit = null;
itemEnsureArchive($c);

// ===== تنفيذ العمليات =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id     = (int)($_POST['item_id'] ?? 0);
            $name   = trim($_POST['item_name'] ?? '');
            $number = trim($_POST['item_number'] ?? '');
            $type   = trim($_POST['type'] ?? '');
            $unit   = trim($_POST['unit'] ?? '');
            $qty    = (int)($_POST['quantity'] ?? 0);
            $reord  = (int)($_POST['reorder_level'] ?? 0);

            $dup = (int)dbScalar($c, "SELECT COUNT(*) FROM item WHERE item_number = ? AND item_id <> ?", "si", $number, $id);

            if ($name === '' || $number === '' || $type === '' || $unit === '') {
                $err = "أكمل الاسم والرمز والنوع والوحدة.";
            } elseif ($dup > 0) {
                $err = "رمز الصنف مستخدم مسبقًا (تأكد أيضًا من قائمة الأصناف المحذوفة).";
            } elseif ($reord < 0 || $qty < 0) {
                $err = "الكميات لا تكون سالبة.";
            } elseif ($id > 0) {
                $stmt = $c->prepare("UPDATE item SET item_name = ?, item_number = ?, `type` = ?, unit = ?, reorder_level = ? WHERE item_id = ?");
                $stmt->bind_param("ssssii", $name, $number, $type, $unit, $reord, $id);
                $stmt->execute();
                $stmt->close();
                logAct($c, "تعديل صنف: $name");
                $msg = "تم حفظ التعديل.";
            } else {
                $c->begin_transaction();
                $stmt = $c->prepare("INSERT INTO item (item_name, item_number, `type`, unit, quantity, reorder_level) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssii", $name, $number, $type, $unit, $qty, $reord);
                $stmt->execute();
                $newId = $c->insert_id;
                $stmt->close();

                // الكمية الأولى تُسجَّل كحركة وارد (رصيد افتتاحي)
                if ($qty > 0) {
                    $c->query("INSERT INTO stockmovement (item_id, employee_id, movement_type, quantity, movement_date)
                               VALUES ($newId, NULL, 'وارد', $qty, NOW())");
                }
                $c->commit();
                logAct($c, "إضافة صنف: $name");
                $msg = "تمت إضافة الصنف.";
            }
        } elseif ($action === 'delete' || $action === 'restore') {
            $id = (int)($_POST['item_id'] ?? 0);
            list($ok, $text) = $action === 'delete' ? itemDelete($c, $id) : itemRestore($c, $id);
            if ($ok) { $msg = $text; logAct($c, ($action === 'delete' ? "حذف صنف رقم " : "استعادة صنف رقم ") . $id); }
            else { $err = $text; }
        }
    } catch (Throwable $e) {
        try { $c->rollback(); } catch (Throwable $e2) {}
        $err = opFailedMsg($e);
    }
}

// ===== صنف للتعديل =====
if (isset($_GET['edit'])) {
    $res = $c->query("SELECT item_id, item_name, item_number, `type`, unit, quantity, reorder_level
                      FROM item WHERE archived_at IS NULL AND item_id = " . (int)$_GET['edit']);
    $edit = $res ? $res->fetch_assoc() : null;
}

// ===== قائمة الأصناف =====
$rows = $c->query("SELECT i.item_id, i.item_name, i.item_number, i.`type`, i.unit, i.quantity, i.reorder_level,
                          (SELECT COUNT(*) FROM stockmovement m WHERE m.item_id = i.item_id) AS mv
                   FROM item i
                   WHERE i.archived_at IS NULL
                   ORDER BY i.item_name");
$deleted = $c->query("SELECT item_id, item_name, item_number FROM item WHERE archived_at IS NOT NULL ORDER BY item_name");
?>
<?php
$pageTitle = 'إدارة الأصناف';
include 'layout_top.php';
require __DIR__ . '/views/items.php';
