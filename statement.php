<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
require_once __DIR__ . '/lib/table_view.php';
requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE]);
$emp = (int)($_GET['emp'] ?? 0);   // كشف حساب موظف. حساب الخزينة في accounting.php
if (!$emp) { header('Location: accounting.php'); exit; }
settleEnsure($c);
// مدين = ما استلمه ، دائن = ما صرفه أو أرجعه
    $sql = "SELECT v.voucher_date AS d, CONCAT('سند صرف ', v.voucher_no) AS t, v.amount AS a FROM paymentvoucher v JOIN custody cu ON cu.custody_id = v.custody_id WHERE cu.employee_id = $emp AND cu.status <> 'معتمدة'
        AND NOT EXISTS (SELECT 1 FROM custody_replenishment r WHERE r.voucher_id = v.voucher_id AND r.status = 'معتمدة')
      UNION ALL SELECT x.expense_date, CONCAT('مصروف: ', x.description), -x.amount FROM expense x JOIN custody cu ON cu.custody_id = x.custody_id WHERE cu.employee_id = $emp AND x.status = 'معتمد'
      UNION ALL SELECT DATE(t.txn_date), t.note, -t.amount FROM treasury_txn t JOIN custody cu ON cu.custody_id = t.custody_id WHERE cu.employee_id = $emp AND t.kind = 'استرجاع عهدة'
      ORDER BY d, a DESC";
$res = $c->query($sql);
$rows = []; $bal = 0.0; $in = 0.0; $out = 0.0;
while ($r = $res->fetch_assoc()) {
    $a = (float)$r['a']; $bal += $a; if ($a > 0) { $in += $a; } else { $out -= $a; }
    $rows[] = [$r['d'], $r['t'], $a > 0 ? money($a) : '', $a < 0 ? money(-$a) : '', money($bal)];
}
$head = ['التاريخ', 'البيان', 'مدين', 'دائن', 'الرصيد'];
if (($_GET['export'] ?? '') === 'xlsx') { outputTable('xlsx', 'statement_' . date('Y-m-d'), $head, $rows); }
$emps = $c->query("SELECT employee_id, full_name FROM employee ORDER BY full_name");
$pageTitle = 'كشف الحساب';
include 'layout_top.php';
?>
<?php include 'merged_tabs.php'; ?>
<div class="page-head"><h1>كشف حساب موظف</h1></div>
<section class="panel">
<form method="get" class="field"><select name="emp" onchange="this.form.submit()"><option value="0">حساب الخزينة</option>
<?php while ($e = $emps->fetch_assoc()) { ?><option value="<?php echo (int)$e['employee_id']; ?>" <?php echo $emp == $e['employee_id'] ? 'selected' : ''; ?>><?php echo h($e['full_name']); ?></option><?php } ?>
</select></form>
<p>الإجمالي: <?php echo money($in); ?> · المقابل: <?php echo money($out); ?> · <strong>الرصيد: <?php echo money($bal); ?> د.ل</strong>
 <a class="btn btn-quiet btn-sm" href="statement.php?emp=<?php echo $emp; ?>&amp;export=xlsx">تصدير Excel</a></p>
<?php simpleTable($head, $rows); ?>
</section>
<?php include __DIR__ . '/layout_bottom.php'; ?>
