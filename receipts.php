<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
require_once __DIR__ . '/lib/table_view.php';
$role = requireRole([ROLE_ADMIN, ROLE_FINANCE]);
$isFinance = ($role == ROLE_FINANCE);
generalEnsure($c);
$err = "";
// رمز يُستعمل مرة واحدة حتى لا يتكرر السند لو انضغط الزر مرتين
if (empty($_SESSION['voucher_token'])) { $_SESSION['voucher_token'] = bin2hex(random_bytes(16)); }
if ($isFinance && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['voucher_token'], (string)($_POST['voucher_token'] ?? ''))) {
        $err = "تم إرسال هذا النموذج من قبل. حدّث الصفحة.";
    } else {
        list($ok, $text, $txn) = createReceipt($c, (float)normNumber($_POST['amount'] ?? '0'),
            trim($_POST['party'] ?? ''), trim($_POST['reason'] ?? ''), ($_POST['kind'] ?? '') === 'opening');
        if ($ok) {
            unset($_SESSION['voucher_token']);
            header("Location: receipts.php?id=$txn");
            exit;
        }
        $err = $text;
    }
}
// سند قبض برقم ثابت: لكل مبلغ دخل الخزينة، ولكل مبلغ استلمه شخص منها
$id = (int)($_GET['id'] ?? 0);
$res = $c->query("SELECT t.txn_id, t.txn_date, t.kind, t.amount, t.note, COALESCE(g.party, x.beneficiary, e.full_name) AS full_name FROM treasury_txn t
        LEFT JOIN general_receipt g ON g.txn_id = t.txn_id LEFT JOIN company_expense x ON x.txn_id = t.txn_id
        LEFT JOIN custody cu ON cu.custody_id = t.custody_id LEFT JOIN employee e ON e.employee_id = cu.employee_id
        WHERE (t.amount > 0 OR t.kind IN ('صرف عهدة', 'صرف عام'))" . ($id ? " AND t.txn_id = $id" : "") . " ORDER BY t.txn_id DESC LIMIT 200");
$list = [];
while ($r = $res->fetch_assoc()) { $list[] = $r; }
$no = function ($r) { return sprintf('RC-%s-%04d', substr($r['txn_date'], 0, 4), $r['txn_id']); };
$pageTitle = 'سندات القبض';
include 'layout_top.php';
if ($id && $list) { $r = $list[0];
    $paidOut = $r['amount'] < 0;   // شخص استلم نقودًا من الخزينة
    $party   = $paidOut ? 'المستلم' : 'استلمنا من'; ?>
<section class="panel">
    <h2>سند قبض <span dir="ltr"><?php echo h($no($r)); ?></span></h2>
    <?php simpleTable(['التاريخ', $party, 'المبلغ (د.ل)', 'وذلك عن'], [[substr($r['txn_date'], 0, 10), $r['full_name'] ?: 'إيداع في الخزينة', money(abs($r['amount'])), $r['note'] ?: $r['kind']]]); ?>
    <p>توقيع المستلم<?php echo $paidOut ? ' (' . h($r['full_name']) . ')' : ''; ?>: ....................&nbsp;&nbsp; توقيع المسلِّم: ....................</p>
    <button type="button" class="btn" onclick="window.print()">طباعة السند</button>
    <a class="btn btn-quiet" href="receipts.php">كل السندات</a>
</section>
<?php } else { ?>
<div class="page-head"><h1>سندات القبض</h1></div>
<?php flashErr($err); ?>
<?php if ($isFinance) { ?>
<section class="panel">
    <h2>إنشاء سند قبض</h2>
    <form method="post" action="receipts.php">
        <input type="hidden" name="voucher_token" value="<?php echo h($_SESSION['voucher_token']); ?>">
        <div class="field"><label for="kind">نوع العملية</label>
            <select id="kind" name="kind"><option value="receipt">سند قبض</option><option value="opening">رصيد افتتاحي</option></select></div>
        <div class="field"><label for="party">استلمنا من</label><input type="text" id="party" name="party" maxlength="100" required></div>
        <div class="field"><label for="amount">المبلغ (د.ل)</label><input type="text" inputmode="decimal" id="amount" name="amount" dir="ltr" required></div>
        <div class="field"><label for="reason">وذلك عن</label><input type="text" id="reason" name="reason" maxlength="200" required></div>
        <div class="form-actions"><button type="submit" class="btn">إنشاء السند</button></div>
    </form>
</section>
<?php } ?>
<section class="panel mt-lg"><div class="table-wrap"><table class="data"><thead><tr><th>رقم السند</th><th>التاريخ</th><th>الاسم</th><th>المبلغ</th><th>البيان</th><th></th></tr></thead><tbody>
<?php foreach ($list as $r) { ?><tr><td dir="ltr"><?php echo h($no($r)); ?></td><td><?php echo h(substr($r['txn_date'], 0, 10)); ?></td><td><?php echo h($r['full_name'] ?: '—'); ?></td><td><?php echo money(abs($r['amount'])); ?></td><td><?php echo h($r['note'] ?: $r['kind']); ?></td><td><a class="btn btn-quiet btn-sm" href="receipts.php?id=<?php echo (int)$r['txn_id']; ?>">عرض</a></td></tr><?php } ?>
</tbody></table></div></section>
<?php }
include __DIR__ . '/layout_bottom.php';
