<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
require_once __DIR__ . '/lib/table_view.php';
require_once __DIR__ . '/lib/report_definitions.php';
require_once __DIR__ . '/lib/stock_report.php';
require_once __DIR__ . '/datepick.php';

requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_STORE]);
itemEnsureArchive($c);

$f = stockFilters($_GET);
$sections = []; $err = '';
try {
    $sections = stockReport($c, $f);
} catch (Throwable $e) {
    error_log($e->getMessage());
    $err = 'تعذر تحميل التقرير: ' . $e->getMessage();
}

if (isset($_GET['export']) && $err === '') {
    $sheets = [];
    foreach ($sections as $s) {
        $sheets[] = ['name' => $s['title'], 'head' => $s['head'], 'rows' => $s['rows'] ?: [['لا توجد بيانات.']]];
    }
    outputWorkbook('stock_report_' . date('Y-m-d'), $sheets);
}

$items = $c->query("SELECT item_id, item_name FROM item ORDER BY item_name");
$emps  = $c->query("SELECT employee_id, full_name FROM employee ORDER BY full_name");

$pageTitle = 'تقرير حركة المخزون';
include 'layout_top.php';
include 'merged_tabs.php';
?>
<style>@media print { .no-print, nav, aside { display: none !important; } }</style>
<div class="page-head"><h1>تقرير حركة المخزون</h1><p>الوارد والصرف حسب الفترة والصنف والموظف.</p></div>
<?php flashErr($err); ?>
<form method="get" action="stock_report.php" id="stockForm" class="panel report-filters no-print">
    <div class="filter-grid">
        <?php dpField('من تاريخ', 'from', $f['from']); dpField('إلى تاريخ', 'to', $f['to']); ?>
        <div class="field"><label for="f_type">الحركة</label><select id="f_type" name="type">
            <option value="">كل الحركات</option>
            <?php foreach (['وارد', 'صرف'] as $t) { ?><option value="<?php echo h($t); ?>" <?php echo $f['type'] === $t ? 'selected' : ''; ?>><?php echo h($t); ?></option><?php } ?>
        </select></div>
        <div class="field"><label for="f_item">الصنف</label><select id="f_item" name="item">
            <option value="">كل الأصناف</option>
            <?php while ($r = $items->fetch_row()) { ?><option value="<?php echo (int)$r[0]; ?>" <?php echo $f['item'] === (int)$r[0] ? 'selected' : ''; ?>><?php echo h($r[1]); ?></option><?php } ?>
        </select></div>
        <div class="field"><label for="f_emp">الموظف</label><select id="f_emp" name="emp">
            <option value="">كل الموظفين</option>
            <?php while ($r = $emps->fetch_row()) { ?><option value="<?php echo (int)$r[0]; ?>" <?php echo $f['emp'] === (int)$r[0] ? 'selected' : ''; ?>><?php echo h($r[1]); ?></option><?php } ?>
        </select></div>
    </div>
    <div class="filter-actions">
        <button class="btn">عرض التقرير</button>
        <button class="btn btn-quiet" name="export" value="1">تصدير Excel</button>
        <button class="btn btn-quiet" type="button" onclick="window.print()">طباعة / PDF</button>
        <a class="btn btn-quiet" href="stock_report.php">مسح الفلاتر</a>
    </div>
</form>
<?php dpScript('stockForm', ['from', 'to']); ?>
<?php foreach ($sections as $s) { ?>
<section class="panel mt-lg">
    <h2><?php echo h($s['title']); ?></h2>
    <?php simpleTable($s['head'], $s['rows']); ?>
    <p>عدد السجلات: <?php echo count($s['rows']); ?></p>
</section>
<?php }
include __DIR__ . '/layout_bottom.php';
