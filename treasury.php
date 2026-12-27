<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// الخزينة: الموظف المالي يضيف ويعدّل الرصيد، والمشرف ومسؤول النظام يعرضون فقط
$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE]);
$canEdit = ($role == ROLE_FINANCE);

$msg = "";
$err = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    $action = $_POST['action'] ?? '';
    $note   = trim($_POST['note'] ?? '');
    try {
        if ($action === 'set') {
            $raw = normNumber($_POST['balance'] ?? '');
            if ($raw === '' || !is_numeric($raw) || (float)$raw < 0) {
                $err = "اكتب الرصيد الصحيح (رقم صفر أو أكبر).";
            } elseif ($note === '') {
                $err = "اكتب سبب التعديل (يُسجَّل في الدفتر للمراجعة).";
            } elseif (jylanTextLength($note) > 200) {
                $err = "السبب طويل (200 حرف كحد أقصى).";
            } else {
                $c->begin_transaction();
                try {
                    $res = treasurySet($c, round((float)$raw, 2), "تعديل يدوي: " . $note);
                    $c->commit();
                    if ($res[0]) { logAct($c, "تعديل رصيد الخزينة إلى " . money($raw) . " ($note)"); $msg = $res[1]; }
                    else { $err = $res[1]; }
                } catch (Throwable $e) { try { $c->rollback(); } catch (Throwable $e2) {} throw $e; }
            }
        }
    } catch (Throwable $e) {
        $err = opFailedMsg($e);
    }
}

$bal = treasuryBalance($c);
$flow = $c->query("SELECT COALESCE(SUM(CASE WHEN kind IN ('رصيد افتتاحي','إيداع','قبض عام','تعديل') THEN amount ELSE 0 END),0),
                          COALESCE(-SUM(CASE WHEN kind IN ('صرف عهدة','صرف مصروف','صرف عام') THEN amount ELSE 0 END),0),
                          COALESCE(SUM(CASE WHEN kind IN ('استرجاع عهدة','استرجاع') THEN amount ELSE 0 END),0)
                   FROM treasury_txn")->fetch_row();
$in30  = (float)$c->query("SELECT COALESCE(SUM(amount),0) FROM treasury_txn WHERE amount > 0 AND kind IN ('إيداع','قبض عام','تعديل') AND txn_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch_row()[0];
$out30 = (float)$c->query("SELECT COALESCE(-SUM(amount),0) FROM treasury_txn WHERE kind IN ('صرف عهدة','صرف مصروف','صرف عام') AND txn_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch_row()[0];
$txns = $c->query("SELECT t.txn_date, t.kind, t.amount, t.balance_after, t.note, t.custody_id, e.full_name
                   FROM treasury_txn t
                   LEFT JOIN user u ON t.user_id = u.user_id
                   LEFT JOIN employee e ON u.employee_id = e.employee_id
                   ORDER BY t.txn_id DESC LIMIT 60");

// تنبيهات بسيطة
$tips = [];
if ($bal < 500) { $tips[] = ['alert', "الرصيد منخفض (أقل من 500). يُنصح بالإيداع."]; }
$pendCus = (int)$c->query("SELECT COUNT(*) FROM custody WHERE status = 'معتمدة'")->fetch_row()[0];
if ($pendCus > 0) { $tips[] = ['alert', "يوجد $pendCus عُهدة معتمدة بانتظار سند الصرف (قد يكون الرصيد غير كافٍ لصرفها)."]; }
$risky = (int)$c->query("SELECT COUNT(*) FROM expense WHERE status = 'قيد المراجعة' AND risk_score >= 3")->fetch_row()[0];
if ($risky > 0) { $tips[] = ['alert', "يوجد $risky مصروف عالي الخطر بانتظار المراجعة."]; }
if (!$tips) { $tips[] = ['ok', "كل شيء سليم: الرصيد كافٍ ولا توجد مصروفات مشبوهة."]; }

$pageTitle = 'الخزينة';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/treasury.php';
