<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// الميزانيات: العرض للمسؤول والمشرف والمالي، وتحديد الميزانية لمسؤول النظام فقط
$role  = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE]);
$canEdit = ($role === ROLE_ADMIN);

$msg = "";
$err = "";
$ready = true;
try { budgetEnsureSchema($c); } catch (Throwable $e) { $ready = false; $err = "تعذر تجهيز جداول الميزانيات: " . $e->getMessage(); }

// ===== حفظ ميزانية قسم =====
if ($ready && $canEdit && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set') {
    $id  = (int)($_POST['department_id'] ?? 0);
    $raw = normNumber($_POST['monthly_budget'] ?? '');
    $exists = (int)$c->query("SELECT COUNT(*) FROM department WHERE department_id = $id")->fetch_row()[0];
    if (!$exists) {
        $err = "القسم غير موجود.";
    } elseif ($raw !== '' && (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 99999999.99)) {
        $err = "اكتب ميزانية صحيحة (رقم موجب)، أو اتركها فارغة لإلغاء الميزانية.";
    } else {
        $val = ($raw === '' || (float)$raw == 0.0) ? null : round((float)$raw, 2);   // فارغ أو صفر = بلا ميزانية
        $st = $c->prepare("UPDATE department SET monthly_budget = ? WHERE department_id = ?");
        $st->bind_param("di", $val, $id);
        $st->execute();
        $st->close();
        budgetResetAlerts($c, $id);
        logAct($c, "تحديد ميزانية القسم رقم $id: " . ($val === null ? "بلا ميزانية" : money($val) . " د.ل شهريًا"));
        // لو القسم تجاوز أو قارب الحدّ الجديد فورًا ننبّه
        if ($val !== null) { try { budgetCheckNotify($c, $id); } catch (Throwable $e) {} }
        $msg = $val === null ? "أُلغيت ميزانية القسم." : "تم حفظ الميزانية الشهرية للقسم.";
    }
}

list($ym, $start, $end) = budgetMonth($_GET['ym'] ?? null);
$prev = date('Y-m', strtotime($start . ' -1 month'));
$next = date('Y-m', strtotime($start . ' +1 month'));
$rows = $ready ? budgetSummary($c, $ym) : [];

$totBudget = 0; $totSpent = 0; $over = 0; $warn = 0;
foreach ($rows as $r) {
    if ($r['budget'] !== null) { $totBudget += $r['budget']; $totSpent += $r['approved']; }
    if ($r['level'] === 'over') { $over++; }
    if ($r['level'] === 'warn') { $warn++; }
}

$label = ['none' => ['بلا ميزانية', 'off'], 'ok' => ['ضمن الميزانية', 'approved'], 'warn' => ['اقتربت من الحدّ', 'pending'], 'over' => ['تجاوزت الميزانية', 'rejected']];

$pageTitle = 'ميزانيات الأقسام';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/budgets.php';
