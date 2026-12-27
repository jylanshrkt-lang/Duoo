<?php
require_once __DIR__ . "/session.php";
include "db.php";
include_once __DIR__ . "/functions.php";
include_once __DIR__ . "/lib/ai_engine.php";
include_once __DIR__ . "/lib/ai_english.php";
$aiEn = langIsEn();

$role = requireLogin();

// أسئلة ثابتة خاصة بدور المستخدم تغطي كل ما في المنظومة (معرّفة في ai_engine.php ← aiQuestions)
$groups = aiQuestions($role);

$pageTitle = $aiEn ? 'Guidance Assistant' : 'المساعد الإرشادي';
include 'layout_top.php';
require __DIR__ . '/views/ai_assistant.php';
