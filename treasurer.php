<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
requireRole([ROLE_FINANCE]);
settleEnsure($c);

$msg = ""; $err = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $res = $action === 'custody' ? payCustody($c, $id) : ($action === 'rep' ? payReplenishment($c, $id) : [false, "إجراء غير معروف."]);
    if ($res[0]) {
        logAct($c, $res[1]);
        $uid = (int)$_SESSION['user_id'];   // آخر حركة صرف نفذها هذا المستخدم = سند القبض
        $txn = (int)$c->query("SELECT MAX(txn_id) FROM treasury_txn WHERE user_id = $uid AND kind = 'صرف عهدة'")->fetch_row()[0];
        header("Location: receipts.php?id=$txn");
        exit;
    }
    $err = $res[1];
}

$queues = [
    'عُهد بانتظار التسليم' => ['custody', "SELECT cu.custody_id AS id, cu.custody_id, cu.amount, e.full_name FROM " . SQL_CUSTODY_EMP . "
        WHERE cu.status = 'معتمدة' AND EXISTS (SELECT 1 FROM paymentvoucher v WHERE v.custody_id = cu.custody_id)"],
    'استعاضات بانتظار التسليم' => ['rep', "SELECT r.replenishment_id AS id, cu.custody_id, r.amount, e.full_name FROM custody_replenishment r
        JOIN custody cu ON cu.custody_id = r.custody_id " . SQL_JOIN_EMP . " WHERE r.status = 'معتمدة' AND r.voucher_id IS NOT NULL"],
];

$pageTitle = 'تنفيذ الصرف';
include 'layout_top.php';
include 'merged_tabs.php';
?>
<div class="page-head"><h1><?php echo $pageTitle; ?></h1></div>
<?php flashErr($err); flashOk($msg); ?>
<?php foreach ($queues as $title => $q) { list($action, $sql) = $q; $rows = $c->query($sql); ?>
<section class="panel"><h2><?php echo $title; ?></h2>
    <div class="table-wrap"><table class="data"><thead><tr><th>العُهدة</th><th>الموظف</th><th>المبلغ (د.ل)</th><th></th></tr></thead><tbody>
    <?php while ($r = $rows->fetch_assoc()) { ?>
        <tr><td>#<?php echo (int)$r['custody_id']; ?></td><td><?php echo h($r['full_name']); ?></td><td><?php echo money($r['amount']); ?></td>
        <td><?php if ($action) { ?>
            <form method="post" onsubmit="return confirm('تأكيد تسليم المبلغ؟');">
                <input type="hidden" name="action" value="<?php echo $action; ?>">
                <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                <button class="btn btn-sm">تسليم المبلغ</button>
            </form>
        <?php } else { ?><a class="btn btn-sm" href="settlement.php?id=<?php echo (int)$r['custody_id']; ?>">فتح التسوية</a><?php } ?></td></tr>
    <?php } ?>
    <?php if (!$rows->num_rows) { ?><tr><td colspan="4" class="empty">لا يوجد.</td></tr><?php } ?>
    </tbody></table></div>
</section>
<?php }
include __DIR__ . '/layout_bottom.php';
