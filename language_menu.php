<?php
// قائمة اللغة: نرجع لنفس الصفحة بنفس المتغيرات
function jilanLanguageMenu() {
    $en = langIsEn();
    $query = $_GET;
    unset($query['timeout']);
    $page = basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard.php');
    $query['lang'] = 'ar'; $arUrl = $page . '?' . http_build_query($query);
    $query['lang'] = 'en'; $enUrl = $page . '?' . http_build_query($query);
    ?>
<!--noi18n--><details class="jy-language" dir="ltr"><summary><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><ellipse cx="12" cy="12" rx="4" ry="10"/><path d="M2 12h20"/></svg><?= $en ? 'English' : 'العربية' ?> ⌄</summary><nav><a href="<?= h($arUrl) ?>">🇱🇾 العربية <?php echo !$en ? '✓' : ''; ?></a><a href="<?= h($enUrl) ?>">🇬🇧 English <?php echo $en ? '✓' : ''; ?></a></nav></details><!--/noi18n-->
<?php } ?>
