<?php
// بداية الصفحة المشتركة: القائمة الجانبية والشريط العلوي.
// الاستخدام في أي صفحة (بعد session_start وفحص الصلاحية):
//   $pageTitle = 'اسم الصفحة';
//   include 'layout_top.php';
//   ... محتوى الصفحة ...
//   include 'layout_bottom.php';

require_once __DIR__ . '/menu.php';
require_once __DIR__ . '/language_menu.php';

$current   = basename($_SERVER['SCRIPT_NAME']);
// صفحات قسم العُهدة تُظهر القسم نفسه محددًا في القائمة
$menuCurrent = in_array($current, ['replenishments.php', 'settlements.php', 'settlement.php', 'treasurer.php', 'custody_view.php'], true) ? 'custody.php' : ($current === 'stock_report.php' ? 'reports_center.php' : $current);

// شريط تعريف القسم (اسم القسم + وظيفة الصفحة + رسمة) يُدرج قبل ترويسة الصفحة تلقائيًا
require_once __DIR__ . '/page_art.php';
$__paBanner = pageArtBanner($current);
if ($__paBanner !== '') {
    ob_start(function ($html) use ($__paBanner) {
        $p = strpos($html, '<div class="page-head');
        return $p === false ? $html : substr_replace($html, $__paBanner, $p, 0);
    });
}
$pageTitle = $pageTitle ?? '';

// أول دخول بدون رمز سري: لازم يسجّله من «حسابي» قبل أي صفحة ثانية
if (!empty($_SESSION['need_pin']) && $current !== 'profile.php') { header("Location: profile.php"); exit; }

// الحرف الأول من اسم المستخدم للصورة الرمزية
preg_match('/./u', trim($_SESSION['full_name']), $mm);
$initial = $mm[0] ?? '؟';

// ===== الجرس: عدد غير المقروء وآخر 6 إشعارات =====
$unread = 0;
$bell = null;
if (isset($c)) {
    if (function_exists('ensureIndexes')) { ensureIndexes($c); }
    list($unread, $bell) = notificationHeaderData($c, (int)$_SESSION['user_id']);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo h($pageTitle); ?> - منظومة جيلان</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600&family=Noto+Kufi+Arabic:wght@600;800&display=swap" rel="stylesheet">
    <script src="assets/js/theme-init.js?v=1" data-default-theme="light"></script>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 44 44'%3E%3Crect width='44' height='44' rx='10' fill='%23FFFFFF'/%3E%3Cpath d='M8 8h28v12H20v16H8z' fill='%233A2E94'/%3E%3Cpath d='M24 24h12v12H24z' fill='%23D9672B'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="assets/css/app.css?v=4">
    <link rel="stylesheet" href="assets/css/language-menu.css?v=2">
</head>
<body class="jy-page-<?php echo h(pathinfo($_SERVER['SCRIPT_NAME'], PATHINFO_FILENAME)); ?>">
<div class="shell">

    <aside class="sidebar" id="sidebar">
        <a class="side-brand" href="dashboard.php">
            <span class="side-logo"><img src="assets/images/jylan-brand-transparent.png?v=3" alt="جيلان للمصاعد"></span>
            <span class="side-sub">الإدارة والعمليات الداخلية</span>
        </a>

        <nav class="nav" aria-label="القائمة الرئيسية">
            <a class="nav-item <?php echo $current == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                <?php echo icon($icons, 'home'); ?> الرئيسية
            </a>

            <div class="nav-label">الأقسام</div>
            <?php foreach ($mine as $item) {
                $active = ($menuCurrent == $item[1]) ? ' active' : '';
                if ($item['ready']) { ?>
                    <a class="nav-item<?php echo $active; ?>" href="<?php echo h($item[1]); ?>">
                        <?php echo icon($icons, $item[3]); ?> <?php echo h($item[0]); ?>
                    </a>
                <?php } else { ?>
                    <div class="nav-item soon">
                        <?php echo icon($icons, $item[3]); ?> <?php echo h($item[0]); ?>
                        <span class="soon-tag">قريبًا</span>
                    </div>
                <?php }
            } ?>
        </nav>

        <div class="side-user">
            <div class="avatar" aria-hidden="true"><?php echo h($initial); ?></div>
            <div class="who">
                <strong><?php echo h($_SESSION['full_name']); ?></strong>
                <span><?php echo h($_SESSION['role_name']); ?></span>
            </div>
            <a class="logout" href="logout.php" title="تسجيل الخروج" aria-label="تسجيل الخروج">
                <?php echo icon($icons, 'logout'); ?>
            </a>
        </div>
    </aside>
    <div class="scrim" id="scrim"></div>

    <div class="content">
        <header class="topline">
            <button class="menu-btn" id="menuBtn" type="button" aria-label="فتح القائمة">
                <?php echo icon($icons, 'menu'); ?>
            </button>
            <div class="crumbs">
                <a href="dashboard.php">الرئيسية</a>
                <?php if ($current != 'dashboard.php') { ?>
                    <span aria-hidden="true">/</span>
                    <span class="here"><?php echo h($pageTitle); ?></span>
                <?php } ?>
            </div>
            <div class="top-user">
                <?php jilanLanguageMenu(); ?>
                <div class="bell-wrap">
                    <button class="theme-btn bell-btn" id="bellBtn" type="button" aria-label="الإشعارات" aria-expanded="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 20a1.9 1.9 0 0 0 3.4 0"/></svg>
                        <?php if ($unread > 0) { ?><span class="bell-badge"><?php echo $unread > 9 ? '9+' : $unread; ?></span><?php } ?>
                    </button>
                    <div class="bell-menu" id="bellMenu" hidden>
                        <div class="bell-head"><strong>الإشعارات</strong><?php if ($unread > 0) { ?><span><?php echo $unread; ?> جديد</span><?php } ?></div>
                        <?php if ($bell) { foreach ($bell as $bn) { ?>
                            <a class="bell-item <?php echo $bn['is_read'] ? '' : 'unread'; ?>" href="notifications.php?go=<?php echo (int)$bn['notification_id']; ?>">
                                <span class="n-dot"></span>
                                <span class="n-body"><span class="n-msg"><?php echo h($bn['message']); ?></span><span class="n-time"><?php echo h(substr($bn['created_at'], 0, 16)); ?></span></span>
                            </a>
                        <?php } } else { ?>
                            <div class="bell-empty">لا توجد إشعارات.</div>
                        <?php } ?>
                        <a class="bell-all" href="notifications.php">عرض كل الإشعارات</a>
                    </div>
                </div>
                <button class="theme-btn" id="themeBtn" type="button" aria-label="تبديل الوضع الليلي" title="الوضع الليلي">
                    <svg class="i-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z"/></svg>
                    <svg class="i-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                <span class="top-role"><?php echo h($_SESSION['role_name']); ?></span>
                <span class="top-avatar" aria-hidden="true"><?php echo h($initial); ?></span>
            </div>
        </header>

        <main class="page">
