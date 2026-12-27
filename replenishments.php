<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// الاستعاضة: الموظف يطلب ← المشرف يعتمد ← المالي يصدر السند ← تسليم المبلغ
$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE, ROLE_STAFF]);
settleEnsure($c);
$isStaff = ($role == ROLE_STAFF);
$msg = $err = "";
$repConfirm = null;   // طلب ينتظر تأكيده بالرقم الوظيفي

$scope = custodyScope($c, $role);
if ($isStaff && $_SERVER['REQUEST_METHOD'] === 'POST' && !canSeeCustody($c, $role, (int)($_POST['custody_id'] ?? 0))) {
    $err = "ليس لديك صلاحية على هذه العُهدة.";
} elseif ($isStaff && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)($_POST['custody_id'] ?? 0);
    $amount = (float)normNumber($_POST['amount'] ?? '0');
    $typed  = ($_POST['action'] ?? '') === 'confirm_replenish' ? (string)($_POST['employee_no'] ?? '') : null;
    $res = replenishWithEmployeeNo($c, $_SESSION['user_id'], $id, $amount, trim($_POST['reason'] ?? ''), $typed);
    $repConfirm = $res[2];
    if ($res[0]) {
        logAct($c, "طلب استعاضة على العُهدة رقم $id بعد التحقق من الرقم الوظيفي");
        notifyRole($c, ROLE_SUPERVISOR, "طلب استعاضة بمبلغ " . money($amount) . " على العُهدة رقم $id", "custody_view.php?id=$id");
        $msg = $res[1];
    } else { $err = $res[1]; }
}

// العُهد المفعّلة التي لا يوجد عليها طلب مفتوح
$open = $c->query("SELECT cu.custody_id, cu.amount, cu.remaining_amount, e.full_name FROM " . SQL_CUSTODY_EMP . "
    WHERE cu.status = 'مصروفة' AND $scope
      AND NOT EXISTS (SELECT 1 FROM custody_replenishment r WHERE r.custody_id = cu.custody_id AND r.status IN ('قيد المراجعة','معتمدة'))
      AND NOT EXISTS (SELECT 1 FROM custody_settlement s WHERE s.custody_id = cu.custody_id AND s.status = 'قيد المراجعة')
    ORDER BY cu.custody_id DESC");
$list = $c->query("SELECT r.custody_id, r.amount, r.reason, r.status, r.requested_at, r.voucher_id, e.full_name
    FROM custody_replenishment r JOIN custody cu ON cu.custody_id = r.custody_id " . SQL_JOIN_EMP . "
    WHERE $scope
    ORDER BY r.replenishment_id DESC LIMIT 200");
$pick = (int)($_GET['c'] ?? 0);

$pageTitle = 'الاستعاضة';
include 'layout_top.php';
include 'merged_tabs.php';
?>
<div class="page-head"><h1>الاستعاضة</h1><p>مبلغ إضافي على عُهدة قائمة: طلب، اعتماد المشرف، سند صرف، ثم تسليم.</p></div>
<?php flashErr($err); flashOk($msg); ?>
<div class="<?php echo $isStaff ? 'layout-2' : 'layout-1'; ?>">
<?php if ($isStaff && $repConfirm) { ?>
<section class="panel">
    <h2>تأكيد الاستعاضة</h2>
    <?php $repAction = 'replenishments.php'; include __DIR__ . '/parts/replenish_confirm.php'; ?>
</section>
<?php } elseif ($isStaff) { ?>
<section class="panel">
    <h2>طلب استعاضة</h2>
    <?php if ($open->num_rows) { ?>
    <form method="post" action="replenishments.php">
        <div class="field"><label for="custody_id">العُهدة</label>
            <select id="custody_id" name="custody_id" required>
                <option value="">اختر العُهدة</option>
                <?php while ($o = $open->fetch_assoc()) { $oid = (int)$o['custody_id']; ?>
                <option value="<?php echo $oid; ?>" <?php echo $oid === $pick ? 'selected' : ''; ?>><?php echo h("#$oid - " . $o['full_name'] . " | المبلغ " . money($o['amount']) . " | المصروف " . money($o['amount'] - $o['remaining_amount']) . " | المتبقي " . money($o['remaining_amount'])); ?></option>
                <?php } ?>
            </select></div>
        <div class="field"><label for="amount">المبلغ المطلوب (د.ل)</label><input type="text" id="amount" name="amount" inputmode="decimal" dir="ltr" required></div>
        <div class="field"><label for="reason">سبب الاستعاضة</label><input type="text" id="reason" name="reason" maxlength="255" required></div>
        <button type="submit" class="btn btn-block">إرسال الطلب</button>
    </form>
    <?php } else { ?><p class="hint">لا توجد عُهدة متاحة: يلزم عُهدة مصروفة بدون طلب استعاضة أو تسوية مفتوح.</p><?php } ?>
</section>
<?php } ?>
<section class="panel">
    <h2>طلبات الاستعاضة</h2>
    <div class="table-wrap"><table class="data">
        <thead><tr><th>العُهدة</th><th>الموظف</th><th>المبلغ</th><th>السبب</th><th>التاريخ</th><th>الحالة</th><th></th></tr></thead>
        <tbody>
        <?php while ($r = $list->fetch_assoc()) { ?>
            <tr>
                <td><?php echo (int)$r['custody_id']; ?></td>
                <td><?php echo h($r['full_name']); ?></td>
                <td class="num-cell"><?php echo money($r['amount']); ?></td>
                <td class="reason-cell"><?php echo h($r['reason']); ?></td>
                <td class="muted"><?php echo h(substr($r['requested_at'], 0, 10)); ?></td>
                <td><span class="status <?php echo stClass($r['status']); ?>"><?php echo h($r['status']); ?></span></td>
                <td><a class="btn btn-quiet btn-sm" href="custody_view.php?id=<?php echo (int)$r['custody_id']; ?>">فتح</a>
                    <?php if ($r['voucher_id'] && !$isStaff) { ?><a class="btn btn-quiet btn-sm" target="_blank" href="voucher.php?id=<?php echo (int)$r['voucher_id']; ?>">السند</a><?php } ?></td>
            </tr>
        <?php } if (!$list->num_rows) { ?><tr><td colspan="7" class="empty">لا توجد طلبات بعد.</td></tr><?php } ?>
        </tbody>
    </table></div>
</section>
</div>
<?php include __DIR__ . '/layout_bottom.php'; ?>
