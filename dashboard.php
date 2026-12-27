<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// لازم يكون مسجل دخول
$role = requireLogin();

function one($c, $sql) { return (int)$c->query($sql)->fetch_row()[0]; }

// ===== أرقام اللوحة حسب الدور (لو فشل أي استعلام تختفي الأرقام ولا تتعطل الصفحة) =====
$stats  = [];   // [العنوان، الرقم، الأيقونة، لون الأيقونة]
$recent = null;
$days   = [];   // آخر 7 أيام: [اسم اليوم، العدد]
$low    = null; // أصناف منخفضة لمسؤول المخزن والموظف
$donut  = null; // رسم دائري: عنوان، وصف، أجزاء [الاسم، العدد، اللون]
$pal    = ['#7034B5','#F58B22','#B18AE8','#1D4ED8','#B42318','#7C3AED'];

try {
    itemEnsureArchive($c);
    if ($role == ROLE_ADMIN) {
        $stats[] = ["موظفون نشطون",     one($c, "SELECT COUNT(*) FROM employee WHERE status = 'نشط'"),   'users',   ''];
        $stats[] = ["حسابات مفعّلة",     one($c, "SELECT COUNT(*) FROM user WHERE status = 'مفعّل'"),    'account', 'ok'];
        $stats[] = ["أقسام",             one($c, "SELECT COUNT(*) FROM department WHERE status = 'نشط'"), 'dept',    'sun'];
        $stats[] = ["عمليات اليوم",      one($c, "SELECT COUNT(*) FROM activitylog WHERE DATE(log_date) = CURDATE()"), 'log', ''];
    } elseif ($role == ROLE_SUPERVISOR) {
        $stats[] = ["عمليات اليوم",      one($c, "SELECT COUNT(*) FROM activitylog WHERE DATE(log_date) = CURDATE()"), 'log', ''];
        $stats[] = ["حسابات مفعّلة",     one($c, "SELECT COUNT(*) FROM user WHERE status = 'مفعّل'"),    'account', 'ok'];
    } elseif ($role == ROLE_STORE) {
        $stats[] = ["أصناف مسجلة",       one($c, "SELECT COUNT(*) FROM item WHERE archived_at IS NULL"),                            'tag',     ''];
        $stats[] = ["أصناف منخفضة",      one($c, "SELECT COUNT(*) FROM item WHERE archived_at IS NULL AND quantity <= reorder_level"), 'alert', 'warn'];
        $stats[] = ["حركات اليوم",       one($c, "SELECT COUNT(*) FROM stockmovement WHERE cancelled_at IS NULL AND DATE(movement_date) = CURDATE()"), 'box', 'ok'];
    } elseif ($role == ROLE_STAFF) {
        $stats[] = ["أصناف مسجلة",       one($c, "SELECT COUNT(*) FROM item WHERE archived_at IS NULL"),                            'tag',     ''];
        $stats[] = ["أصناف منخفضة",      one($c, "SELECT COUNT(*) FROM item WHERE archived_at IS NULL AND quantity <= reorder_level"), 'alert', 'warn'];
    }

    if ($role == ROLE_ADMIN || $role == ROLE_SUPERVISOR) {
        $names = ['الأحد','الاثنين','الثلاثاء','الأربعاء','الخميس','الجمعة','السبت'];
        $cnt = [];
        $res = $c->query("SELECT DATE(log_date) AS d, COUNT(*) AS n FROM activitylog
                          WHERE log_date >= CURDATE() - INTERVAL 6 DAY GROUP BY DATE(log_date)");
        while ($r = $res->fetch_assoc()) { $cnt[$r['d']] = (int)$r['n']; }
        for ($i = 6; $i >= 0; $i--) {
            $t = strtotime("-$i day");
            $days[] = [$names[(int)date('w', $t)], $cnt[date('Y-m-d', $t)] ?? 0, $i == 0];
        }
    }

    if ($role == ROLE_ADMIN || $role == ROLE_SUPERVISOR) {
        $parts = [];
        $res = $c->query("SELECT d.department_name, COUNT(e.employee_id) AS n
                          FROM department d
                          LEFT JOIN employee e ON e.department_id = d.department_id AND e.status = 'نشط'
                          WHERE d.status = 'نشط' GROUP BY d.department_id, d.department_name ORDER BY n DESC LIMIT 8");
        $i = 0;
        while ($r = $res->fetch_assoc()) { $parts[] = [$r['department_name'], (int)$r['n'], $pal[$i++ % 6]]; }
        $donut = ['الموظفون حسب القسم', 'الموظفون النشطون', $parts];
    }

    if ($role == ROLE_STAFF || $role == ROLE_STORE) {
        $tot = one($c, "SELECT COUNT(*) FROM item WHERE archived_at IS NULL");
        $out = one($c, "SELECT COUNT(*) FROM item WHERE archived_at IS NULL AND quantity <= 0");
        $lw  = one($c, "SELECT COUNT(*) FROM item WHERE archived_at IS NULL AND quantity > 0 AND quantity <= reorder_level");
        $donut = ['حالة المخزون', 'كل الأصناف', [
            ['متوفر', max(0, $tot - $out - $lw), '#15803D'],
            ['منخفض', $lw, '#D9672B'],
            ['نفد',   $out, '#B42318'],
        ]];
        $low = $c->query("SELECT item_name, quantity, unit, reorder_level FROM item
                          WHERE archived_at IS NULL AND quantity <= reorder_level ORDER BY quantity LIMIT 5");
    }

    if ($role == ROLE_ADMIN || $role == ROLE_SUPERVISOR) {
        $recent = $c->query("SELECT l.log_date, l.action, e.full_name
                             FROM activitylog l
                             LEFT JOIN user u ON l.user_id = u.user_id
                             LEFT JOIN employee e ON u.employee_id = e.employee_id
                             ORDER BY l.log_id DESC LIMIT 6");
    }
} catch (Throwable $e) {
    $stats  = [];
    $recent = null;
    $days   = [];
    $low    = null;
    $donut  = null;
}
// ===== بيانات العُهد (في try مستقل: لو الجداول غير مجهزة بعد تبقى باقي اللوحة تعمل) =====
$todo = [];   // بانتظار إجراء: [النص، التفصيل، الرابط]
try {
    $cnt = function ($sql) use ($c) { return (int)$c->query($sql)->fetch_row()[0]; };
    $me  = myEmployeeId($c);

    if ($role == ROLE_ADMIN) {
        $stats[] = ["طلبات قيد المراجعة", $cnt("SELECT COUNT(*) FROM custody WHERE status = 'قيد المراجعة'"), 'check', 'sun'];
        $stats[] = ["عُهد مفتوحة",        $cnt("SELECT COUNT(*) FROM custody WHERE status = 'مصروفة'"),       'case',  ''];
    }

    if ($role == ROLE_SUPERVISOR || $role == ROLE_FINANCE) {
        $parts = [];
        $col = ['قيد المراجعة' => '#D9672B', 'معتمدة' => '#15803D', 'مصروفة' => '#1D4ED8', 'مغلقة' => '#64748B', 'مرفوضة' => '#B42318'];
        $res = $c->query("SELECT status, COUNT(*) FROM custody GROUP BY status");
        $by = [];
        while ($r = $res->fetch_row()) { $by[$r[0]] = (int)$r[1]; }
        foreach ($col as $st => $cl) { if (!empty($by[$st])) { $parts[] = [$st, $by[$st], $cl]; } }
        $donut = ['العُهد حسب الحالة', 'كل العُهد', $parts];
    }

    if ($role == ROLE_SUPERVISOR) {
        array_unshift($stats, ["بانتظار اعتمادك", $cnt("SELECT COUNT(*) FROM custody WHERE status = 'قيد المراجعة'"), 'check', 'sun']);
        $stats[] = ["عُهد مفتوحة", $cnt("SELECT COUNT(*) FROM custody WHERE status = 'مصروفة'"), 'case', ''];
        $res = $c->query("SELECT cu.custody_id, cu.amount, e.full_name FROM " . SQL_CUSTODY_EMP . "
                          WHERE cu.status = 'قيد المراجعة' ORDER BY cu.custody_id LIMIT 5");
        while ($r = $res->fetch_assoc()) { $todo[] = ["طلب عُهدة من " . $r['full_name'], "بمبلغ " . money($r['amount']), "custody_view.php?id=" . (int)$r['custody_id']]; }
    }

    if ($role == ROLE_FINANCE) {
        $n = $cnt("SELECT COUNT(*) FROM expense WHERE status = 'قيد المراجعة'");
        if ($n > 0) { $todo[] = ["$n فاتورة بانتظار المراجعة", "اعتماد أو إرجاع", "expenses.php?view=review"]; }
    }

    if ($role == ROLE_FINANCE) {
        $stats = [];
        $stats[] = ["عُهد تعذر تفعيلها",   $cnt("SELECT COUNT(*) FROM custody WHERE status = 'معتمدة'"),         'wallet', 'sun'];
        $stats[] = ["مصروفات للمراجعة",    $cnt("SELECT COUNT(*) FROM expense WHERE status = 'قيد المراجعة'"),   'receipt', 'warn'];
        $stats[] = ["عُهد مفتوحة",         $cnt("SELECT COUNT(*) FROM custody WHERE status = 'مصروفة'"),         'case', ''];
        $rem = (float)$c->query("SELECT COALESCE(SUM(remaining_amount),0) FROM custody WHERE status = 'مصروفة'")->fetch_row()[0];
        $stats[] = ["المتبقي في العُهد (د.ل)", money($rem), 'chart', 'ok'];
        $res = $c->query("SELECT cu.custody_id, cu.amount, e.full_name FROM " . SQL_CUSTODY_EMP . "
                          WHERE cu.status = 'معتمدة' ORDER BY cu.custody_id LIMIT 4");
        while ($r = $res->fetch_assoc()) { $todo[] = ["إصدار سند صرف لـ " . $r['full_name'], "عُهدة معتمدة بمبلغ " . money($r['amount']), "voucher_list.php"]; }
    }

    if (roleInList($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE])) {
        array_unshift($stats, ["رصيد الخزينة (د.ل)", money(treasuryBalance($c)), 'wallet', treasuryBalance($c) < 500 ? 'warn' : 'ok']);
        $rk = (int)$c->query("SELECT COUNT(*) FROM expense WHERE status = 'قيد المراجعة' AND risk_score >= 3")->fetch_row()[0];
        if ($rk > 0 && $role == ROLE_FINANCE) { $todo[] = ["$rk مصروف عالي الخطر", "علّمها الذكاء وتحتاج مراجعتك", "expenses.php?view=review"]; }
        try {   // أقسام تجاوزت ميزانيتها أو قاربت (لو الميزانيات مفعّلة)
            if (budgetAvailable($c)) {
                foreach (budgetSummary($c) as $b) {
                    if ($b['level'] === 'over' || $b['level'] === 'warn') {
                        $todo[] = ["ميزانية قسم " . $b['name'] . ($b['level'] === 'over' ? " متجاوزة" : " قاربت على النفاد"),
                                   money($b['approved']) . " من " . money($b['budget']) . " د.ل هذا الشهر", "budgets.php"];
                    }
                }
            }
        } catch (Throwable $e) {}
    }
    if ($role == ROLE_ADMIN) {
        $rc = $c->query("SELECT recovery_hash FROM user WHERE user_id = " . (int)$_SESSION['user_id'])->fetch_row();
        if (empty($rc[0])) { $todo[] = ["ولّد رمز استرجاع كلمة المرور", "ضروري لو نسيت كلمة المرور", "profile.php"]; }
    }
    if ($role == ROLE_SUPERVISOR && (int)$c->query("SELECT COUNT(*) FROM signature_ref WHERE user_id = " . (int)$_SESSION['user_id'])->fetch_row()[0] == 0) {
        $todo[] = ["سجّل توقيعك المرجعي", "مطلوب قبل اعتماد أي عُهدة", "profile.php"];
    }

    if ($role == ROLE_STAFF) {
        $scope = custodyScope($c, $role);
        $rem = (float)$c->query("SELECT COALESCE(SUM(remaining_amount),0) FROM custody cu WHERE status = 'مصروفة' AND $scope")->fetch_row()[0];
        array_unshift($stats,
            ["العُهد المفتوحة", $cnt("SELECT COUNT(*) FROM custody cu WHERE status = 'مصروفة' AND $scope"), 'case', ''],
            ["المتبقي في العُهد (د.ل)", money($rem), 'wallet', 'ok'],
            ["طلبات قيد المراجعة", $cnt("SELECT COUNT(*) FROM custody cu WHERE status = 'قيد المراجعة' AND $scope"), 'check', 'sun']);
        $res = $c->query("SELECT custody_id, remaining_amount FROM custody cu WHERE status = 'مصروفة' AND remaining_amount > 0 AND $scope LIMIT 4");
        while ($r = $res->fetch_assoc()) { $todo[] = ["سلّم فواتير العُهدة رقم " . $r['custody_id'] . " للمالي", "المتبقي " . money($r['remaining_amount']), "custody_view.php?id=" . (int)$r['custody_id']]; }
        $res = $c->query("SELECT ex.expense_id, ex.amount, ex.custody_id FROM expense ex JOIN custody cu ON ex.custody_id = cu.custody_id
                          WHERE ex.status = 'مرفوض' AND cu.status = 'مصروفة' AND $scope LIMIT 4");
        while ($r = $res->fetch_assoc()) { $todo[] = ["مصروف مرفوض بمبلغ " . money($r['amount']), "راجع السبب وأعد التسجيل", "custody_view.php?id=" . (int)$r['custody_id']]; }
    }
} catch (Throwable $e) {
    // جداول العُهد غير موجودة: استورد قاعدة البيانات أولًا
}

$donutTotal = 0; $grad = '';
if ($donut) {
    foreach ($donut[2] as $p) { $donutTotal += $p[1]; }
    if ($donutTotal > 0) {
        $acc = 0; $stops = [];
        foreach ($donut[2] as $p) {
            $from = $acc / $donutTotal * 100; $acc += $p[1]; $to = $acc / $donutTotal * 100;
            $stops[] = $p[2] . ' ' . round($from, 2) . '% ' . round($to, 2) . '%';
        }
        $grad = 'conic-gradient(' . implode(',', $stops) . ')';
    }
}
$maxDay = 1;
foreach ($days as $d) { $maxDay = max($maxDay, $d[1]); }

// ===== المصروفات المعتمدة: آخر 6 أشهر + أعلى البنود (للمسؤول والمشرف والمالي) =====
$spend = []; $spendMax = 1; $cats = []; $catMax = 1;
if (roleInList($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE])) {
    try {
        $start = date('Y-m-01', strtotime('-5 months'));
        $byMonth = [];
        $res = $c->query("SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, SUM(amount) AS s
                          FROM expense WHERE status = 'معتمد' AND expense_date >= '$start' GROUP BY ym");
        while ($r = $res->fetch_assoc()) { $byMonth[$r['ym']] = (float)$r['s']; }
        for ($i = 5; $i >= 0; $i--) {
            $t = strtotime("-$i months", strtotime(date('Y-m-01')));
            $v = $byMonth[date('Y-m', $t)] ?? 0;
            $spend[] = [date('m/Y', $t), $v, $i === 0];
            $spendMax = max($spendMax, $v);
        }
        $res = $c->query("SELECT COALESCE(NULLIF(category, ''), 'غير مصنّف') AS cat, SUM(amount) AS s
                          FROM expense WHERE status = 'معتمد' GROUP BY cat ORDER BY s DESC LIMIT 5");
        while ($r = $res->fetch_assoc()) { $cats[] = [$r['cat'], (float)$r['s']]; $catMax = max($catMax, (float)$r['s']); }
    } catch (Throwable $e) { $spend = []; $cats = []; }
}

$pageTitle = 'الرئيسية';
include 'layout_top.php';
require __DIR__ . '/views/dashboard.php';
