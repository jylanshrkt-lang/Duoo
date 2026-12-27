<?php

require_once __DIR__ . "/session.php";
require_once __DIR__ . "/db.php";
require_once __DIR__ . "/functions.php";
include __DIR__ . '/parts/logs_logic.php';
include 'layout_top.php';
include 'merged_tabs.php';
require __DIR__ . '/views/logs.php';
