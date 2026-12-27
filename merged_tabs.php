<?php
// تبويبات تجمع الصفحات المتشابهة (كل صفحة تتحقق من صلاحيتها)
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($current === 'statement.php') { $current = 'accounting.php'; }   // كشف حساب الموظف جزء من «كشف الحساب»
$groups = [
 ['employees.php','departments.php'],
 ['reports_center.php','stock_report.php','accounting.php'],
 ['custody.php','replenishments.php','settlements.php','treasurer.php'],
 ['expenses.php','budgets.php'],
 ['logs.php','login_history.php'],
];
$labels = [
 'employees.php'=>'الموظفون','departments.php'=>'الأقسام',
 'users.php'=>'المستخدمون','login_history.php'=>'سجل الدخول',
 'reports_center.php'=>'التقارير الشاملة', 'stock_report.php'=>'حركة المخزون', 'all_reports.php'=>'الملخص الشامل','reports.php'=>'العُهد والمصروفات','statement.php'=>'كشف الحساب','accounting.php'=>'كشف الحساب',
 'custody.php'=>'العُهد','replenishments.php'=>'الاستعاضة','settlements.php'=>'تسوية العُهد','treasurer.php'=>'تنفيذ الصرف',
 'treasury.php'=>'الخزينة','voucher_list.php'=>'السندات','voucher.php'=>'عرض السند',
 'expenses.php'=>'المصروفات','budgets.php'=>'الميزانيات',
 'logs.php'=>'سجل العمليات',
];
$roleNow = (int)($_SESSION['role_id'] ?? 0);
$allowed = ['custody.php'=>[1,2,3,4],'replenishments.php'=>[1,2,3,4],'settlements.php'=>[1,2,3,4],'treasurer.php'=>[3], 'employees.php'=>[1],'departments.php'=>[1],'users.php'=>[1,2],'login_history.php'=>[1,2], 'reports_center.php'=>[1,2,3], 'stock_report.php'=>[1,2,5],'all_reports.php'=>[1,2,3,5],'statement.php'=>[1,2,3],'reports.php'=>[1,2,3],'accounting.php'=>[1,2,3], 'treasury.php'=>[1,2,3], 'voucher_list.php'=>[1,2,3], 'voucher.php'=>[1,2,3], 'expenses.php'=>[1,2,3,4], 'budgets.php'=>[1,2,3], 'logs.php'=>[1,2]];
foreach ($groups as $group) {
 if (!in_array($current,$group,true)) continue;
 $visible = array_filter($group, function ($f) use ($allowed, $roleNow, $current) {
  return $f !== 'voucher.php' && is_file(__DIR__.'/'.$f) && (!isset($allowed[$f]) || in_array($roleNow, $allowed[$f], true));
 });
 if (count($visible) < 2) break; // تبويب واحد فقط = لا حاجة لشريط التبويبات
 echo '<nav class="jilan-merged-tabs" aria-label="أقسام ذات صلة">';
 foreach ($group as $file) {
  if ($file === 'voucher.php') continue; // تحتاج رقم سند
  if (!is_file(__DIR__.'/'.$file)) continue;
  // لا نعرض تبويبًا لصفحة لا يملك المستخدم صلاحيتها (كانت تظهر وتعطي «ليس لديك صلاحية»)
  if (isset($allowed[$file]) && !in_array($roleNow, $allowed[$file], true)) continue;
  // الصفحة نفسها تتحقق من الصلاحية
  $active = $file === $current ? ' active' : '';
  echo '<a class="jilan-merged-tab'.$active.'" href="'.h($file).'">'.h($labels[$file]).'</a>';
 }
 echo '</nav>';
 break;
}
