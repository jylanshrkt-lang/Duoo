<?php
// سجل دخول كل المستخدمين (مسؤول النظام والمشرف، للعرض)
require_once __DIR__ . "/session.php";
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/functions.php";

$role = requireRole([ROLE_ADMIN, ROLE_SUPERVISOR]);
loginHistEnsure($c);

$onlyFail = isset($_GET['fail']);
$sql = "SELECT h.created_at, h.ok, h.device, h.ip, u.username, e.full_name
        FROM login_history h
        LEFT JOIN user u ON u.user_id = h.user_id
        LEFT JOIN employee e ON e.employee_id = u.employee_id"
     . ($onlyFail ? " WHERE h.ok = 0" : "") . " ORDER BY h.id DESC LIMIT 200";
$rows = [];
$res = $c->query($sql);
while ($res && ($r = $res->fetch_assoc())) { $rows[] = $r; }

$pageTitle = 'سجل دخول المستخدمين';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/login_history.php';
