<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
include_once "datepick.php";
generalEnsure($c);

// كشف الحساب المحاسبي التلقائي: مسؤول النظام والمشرف والموظف المالي
$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE]);

$from = $_GET['from'] ?? '';
$to   = $_GET['to'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01'); }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $to = date('Y-m-d'); }
if ($from > $to) { $t = $from; $from = $to; $to = $t; }

// القيد المحاسبي المشتق من حركة الخزينة (مدين / دائن)
function journalOf($kind, $amount, $cat) {
    $cash = 'الخزينة';
    $exp  = 'مصروفات - ' . ($cat ?: 'عامة');
    switch ($kind) {
        case 'إيداع':      return [$cash, 'تمويل من الإدارة'];
        case 'رصيد افتتاحي': return [$cash, 'رصيد افتتاحي'];
        case 'قبض عام':    return [$cash, 'مقبوضات عامة'];
        case 'صرف عام':    return [$exp, $cash];
        case 'صرف عهدة':   return ['عُهد لدى الموظفين', $cash];
        case 'استرجاع عهدة': return [$cash, 'عُهد لدى الموظفين'];
        case 'صرف مصروف':  return [$exp, $cash];      // بيانات قديمة
        case 'استرجاع':    return [$cash, $exp];      // بيانات قديمة
        default:           return $amount >= 0 ? [$cash, 'فروقات جرد الخزينة'] : ['فروقات جرد الخزينة', $cash];
    }
}

$open = (float)$c->query("SELECT COALESCE(SUM(amount),0) FROM treasury_txn WHERE txn_date < '$from 00:00:00' OR (kind = 'رصيد افتتاحي' AND txn_date <= '$to 23:59:59')")->fetch_row()[0];
$rows = [];
$res = $c->query("SELECT t.txn_date, t.kind, t.amount, t.note, t.custody_id, COALESCE(x.category, g.category) AS category
                  FROM treasury_txn t LEFT JOIN expense x ON t.expense_id = x.expense_id
                  LEFT JOIN company_expense g ON g.txn_id = t.txn_id
                  WHERE t.txn_date >= '$from 00:00:00' AND t.txn_date <= '$to 23:59:59' AND t.kind <> 'رصيد افتتاحي' ORDER BY t.txn_id");
$run = $open; $totDr = 0.0; $totIn = 0.0; $totOut = 0.0; $cats = [];
while ($r = $res->fetch_assoc()) {
    $a = (float)$r['amount'];
    $run += $a;
    $j = journalOf($r['kind'], $a, $r['category']);
    $r['dr'] = $j[0]; $r['cr'] = $j[1]; $r['abs'] = abs($a); $r['run'] = $run;
    $totDr += abs($a);
    if ($a >= 0) { $totIn += $a; } else { $totOut += -$a; }
    $rows[] = $r;
}
$close = $run;
// المصروفات المعتمدة حسب البند (من جدول المصروفات نفسه، لأن الخزينة تُدفع عند سند العُهدة)
$cr = $c->query("SELECT COALESCE(NULLIF(category,''),'عامة') AS cat, SUM(amount) AS s FROM expense
                 WHERE status = 'معتمد' AND expense_date >= '$from' AND expense_date <= '$to' GROUP BY cat");
while ($x = $cr->fetch_assoc()) { $cats[$x['cat']] = (float)$x['s']; }
$cr = $c->query("SELECT category, SUM(amount) FROM company_expense WHERE voucher_date >= '$from' AND voucher_date <= '$to' GROUP BY category");
while ($x = $cr->fetch_row()) { $cats[$x[0]] = ($cats[$x[0]] ?? 0) + (float)$x[1]; }
arsort($cats);
$spentNet = array_sum($cats);

// تقرير نصي تلقائي
$story = "في الفترة من $from إلى $to: الرصيد الافتتاحي " . money($open) . "، المقبوضات " . money($totIn) . "، المدفوعات " . money($totOut) . "، فيكون الرصيد الختامي " . money($close) . ".";
if ($cats && $spentNet > 0) {
    $catNames = array_keys($cats);
    $topCat = $catNames[0];
    $story .= " أكبر بند مصروف: «{$topCat}» بنسبة " . round($cats[$topCat] / $spentNet * 100) . "% من المصروفات المعتمدة (" . money($spentNet) . ").";
}
$pendX = (int)$c->query("SELECT COUNT(*) FROM expense WHERE status = 'قيد المراجعة'")->fetch_row()[0];
if ($pendX > 0) { $story .= " يوجد $pendX مصروف لم تتم مراجعته بعد، وهو محسوب على متبقي العُهدة وسيعود إليه لو رُفض."; }
$allBal = treasuryBalance($c);
$match = (abs($allBal - $close) < 0.005 || $to < date('Y-m-d'));

// تصدير Excel
if (($_GET['export'] ?? '') === 'xlsx') {
    logAct($c, "تصدير كشف الحساب المحاسبي");
    $head = ['التاريخ', 'النوع', 'البيان', 'مدين', 'دائن', 'المبلغ', 'الرصيد'];
    $data = [['', 'رصيد افتتاحي', '', '', '', '', $open]];
    foreach ($rows as $r) { $data[] = [substr($r['txn_date'], 0, 16), $r['kind'], $r['note'], $r['dr'], $r['cr'], $r['abs'], $r['run']]; }
    outputTable('xlsx', 'accounting_' . $from . '_' . $to, $head, $data);
}

$keep = http_build_query(['from' => $from, 'to' => $to]);
$pageTitle = 'كشف الحساب المحاسبي';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/accounting.php';
