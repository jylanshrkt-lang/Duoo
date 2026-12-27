<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";
require_once __DIR__ . '/lib/table_view.php';
require_once __DIR__ . '/lib/report_definitions.php';
require_once __DIR__ . '/datepick.php';
$role = (int)requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE, ROLE_STORE]);
// مسؤول المخزن: تقاريره كلها في صفحة حركة المخزون
if ($role === ROLE_STORE) { header('Location: stock_report.php'); exit; }
settleEnsure($c);

itemEnsureArchive($c);
generalEnsure($c);
$reports = array_filter(reportDefinitions(), function ($d) use ($role) { return in_array($role, $d['roles'], true); });
$key = $_GET['report'] ?? 'all';
if (!is_string($key) || !isset($reports[$key])) { $key = 'all'; }

$filters = [];
foreach (['from', 'to', 'emp', 'dept', 'status'] as $f) { $filters[$f] = is_string($_GET[$f] ?? null) ? trim($_GET[$f]) : ''; }
if ($key === 'all') { $filters['status'] = ''; }

// كل قسم يُحمّل وحده، فلو تعطل تقرير تبقى البقية تعمل ويظهر سبب الخطأ
$sections = [];
foreach ($key === 'all' ? array_diff(array_keys($reports), ['logs']) : [$key] as $k) {
    $d = $reports[$k];
    $s = ['title' => $d['title'], 'head' => array_keys($d['cols']), 'rows' => [], 'totals' => [], 'error' => ''];
    try {
        $s['rows'] = reportRows($c, $d, $filters);
        foreach ($d['sum'] ?? [] as $label) { $s['totals'][$label] = array_sum(array_column($s['rows'], array_search($label, $s['head'], true))); }
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $s['error'] = 'تعذر تحميل «' . $d['title'] . '»: ' . $e->getMessage();
    }
    $sections[] = $s;
}

// تصدير Excel: ورقة لكل تقرير، ولو تقرير تعطل يظهر السبب داخل ورقته بدل ما تطلع فاضية
if (isset($_GET['export'])) {
    $sheets = [];
    foreach ($sections as $s) {
        $rows = $s['error'] !== '' ? [[$s['error']]] : ($s['rows'] ?: [['لا توجد بيانات.']]);
        $sheets[] = ['name' => $s['title'], 'head' => $s['head'], 'rows' => $rows];
    }
    outputWorkbook($key . '_' . date('Y-m-d'), $sheets);
}

function filterSelect($name, $label, $options, $current) {
    echo '<div class="field"><label for="f_' . $name . '">' . h($label) . '</label><select id="f_' . $name . '" name="' . $name . '"><option value="">الكل</option>';
    foreach ($options as $value => $text) {
        echo '<option value="' . h($value) . '"' . ((string)$value === $current ? ' selected' : '') . '>' . h($text) . '</option>';
    }
    echo '</select></div>';
}
function pairs($c, $sql) {
    $out = [];
    $result = $c->query($sql);
    while ($r = $result->fetch_row()) { $out[$r[0]] = $r[1]; }
    return $out;
}

$pageTitle = 'التقارير';
include 'layout_top.php';
include 'merged_tabs.php';
?>
<style>@media print { .no-print, nav, aside { display: none !important; } }</style>
<div class="page-head"><h1>التقارير الشاملة</h1></div>
<form method="get" id="reportForm" class="panel report-filters no-print">
    <div class="filter-grid">
    <?php
    $all = $key === 'all';
    // «كل التقارير» خيار مستقل، فلا يأخذ خيار «الكل» الفارغ
    echo '<div class="field"><label for="f_report">التقرير</label><select id="f_report" name="report">';
    foreach (['all' => 'كل التقارير'] + array_map(function ($d) { return $d['title']; }, $reports) as $v => $t) {
        echo '<option value="' . h($v) . '"' . ($v === $key ? ' selected' : '') . '>' . h($t) . '</option>';
    }
    echo '</select></div>';
    $has = function ($f) use ($all, $reports, $key) { return $all || isset($reports[$key][$f]); };
    if ($has('date')) {
        dpField('من تاريخ', 'from', $filters['from']);
        dpField('إلى تاريخ', 'to', $filters['to']);
    }
    try {
        if ($has('emp')) { filterSelect('emp', 'الموظف', pairs($c, "SELECT employee_id, full_name FROM employee ORDER BY full_name"), $filters['emp']); }
        if ($has('dept')) { filterSelect('dept', 'القسم', pairs($c, "SELECT department_id, department_name FROM department ORDER BY department_name"), $filters['dept']); }
        if (!$all && isset($reports[$key]['status'])) { filterSelect('status', 'الحالة / النوع', pairs($c, "SELECT DISTINCT {$reports[$key]['status']}, {$reports[$key]['status']} FROM {$reports[$key]['from']}"), $filters['status']); }
    } catch (Throwable $e) { flashErr('تعذر تحميل خيارات التصفية: ' . $e->getMessage()); }
    ?>
    </div>
    <div class="filter-actions">
        <button class="btn">عرض التقرير</button>
        <button class="btn btn-quiet" name="export" value="1">تصدير Excel</button>
        <button class="btn btn-quiet" type="button" onclick="window.print()">طباعة / PDF</button>
        <a class="btn btn-quiet" href="reports_center.php">مسح الفلاتر</a>
    </div>
</form>
<?php if (isset($reports[$key]['date']) || $key === 'all') { dpScript('reportForm', ['from', 'to']); } ?>
<?php foreach ($sections as $s) { flashErr($s['error']); ?>
<section class="panel mt-lg">
    <h2><?php echo h($s['title']); ?></h2>
    <?php simpleTable($s['head'], $s['rows']); ?>
    <p>عدد السجلات: <?php echo count($s['rows']); ?>
    <?php foreach ($s['totals'] as $label => $sum) { echo ' | إجمالي ' . h($label) . ': ' . h(money($sum)); } ?></p>
</section>
<?php }
include __DIR__ . '/layout_bottom.php';
