<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once "functions.php";

// المشرف: الطلبات بانتظار قراره + قراراته الأخيرة
$role = requireRole([ROLE_SUPERVISOR]);

$uid = (int)$_SESSION['user_id'];

$pending = $c->query("SELECT cu.custody_id, cu.amount, cu.reason, cu.request_date, e.full_name, d.department_name
                      FROM custody cu
                      " . SQL_JOIN_EMP . "
                      " . SQL_JOIN_DEPT . "
                      WHERE cu.status = 'قيد المراجعة' ORDER BY cu.custody_id ASC");
$done = $c->query("SELECT cu.custody_id, cu.amount, cu.status, cu.decided_at, e.full_name
                   FROM " . SQL_CUSTODY_EMP . "
                   WHERE cu.approved_by = $uid ORDER BY cu.decided_at DESC, cu.custody_id DESC LIMIT 10");
$n = $pending ? $pending->num_rows : 0;

$pageTitle = 'اعتماد الطلبات';
include 'layout_top.php';
require __DIR__ . '/views/approvals.php';
