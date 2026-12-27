<?php
// يعمل من سطر الأوامر فقط (جدولة ويندوز كل دقيقة): يفحص البريد الوارد ويعيد إرسال الرسائل المعلّقة
// حتى لو ما فيه أحد فاتح المنظومة. لا يُفتح من المتصفح.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
chdir(__DIR__);
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
set_time_limit(50);
ob_start();                                   // لا نطبع شيئًا
include __DIR__ . '/db.php';
include_once __DIR__ . '/functions.php';
ob_end_clean();

$line = date('Y-m-d H:i:s') . ' ';
try {
    $r = chRetryPending($c, 3);
    $i = chInboxPoll($c);
    $line .= 'outbox sent=' . $r['sent'] . ' failed=' . $r['failed'] . ' | inbox ran=' . (int)$i['ran'] . ' new=' . $i['new'] . ($i['error'] !== '' ? ' error=' . $i['error'] : '');
} catch (Throwable $e) {
    $line .= 'ERROR ' . $e->getMessage();
}
@file_put_contents(__DIR__ . '/cron_poll.log', $line . "\n", FILE_APPEND);
// نُبقي آخر 200 سطرًا فقط
if (@filesize(__DIR__ . '/cron_poll.log') > 60000) {
    $l = @file(__DIR__ . '/cron_poll.log'); if ($l) { @file_put_contents(__DIR__ . '/cron_poll.log', implode('', array_slice($l, -200))); }
}
