<?php
// عرض بريد Gmail (قراءة فقط)
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/lib/inbox_lib.php';
requireRole([ROLE_ADMIN, ROLE_SUPERVISOR]);
$composeMode = isset($_GET['compose']);
$mailFlashError = $_SESSION['company_mail_error'] ?? '';
$mailOldInput = $_SESSION['company_mail_old_input'] ?? [];
unset($_SESSION['company_mail_old_input']);
unset($_SESSION['company_mail_error']);
cmCsrf();
$en = jylanIsEnglish();
// نحرر قفل الجلسة قبل أي اتصال بـ Gmail حتى لا تتأخر بقية صفحات المنظومة أثناء انتظار الشبكة
if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
function glFolderName($name) {
    // أسماء مجلدات Gmail مشفرة بـ UTF-7
    if (function_exists('imap_mutf7_to_utf8')) {
        $decoded = @imap_mutf7_to_utf8($name);
        if (is_string($decoded) && $decoded !== '') return $decoded;
    }
    if (function_exists('mb_convert_encoding')) {
        try { $decoded = @mb_convert_encoding($name, 'UTF-8', 'UTF7-IMAP'); if ($decoded !== '') return $decoded; } catch (Throwable $e) {}
    }
    return $name;
}
function glLabel($name) {
    $plain = glFolderName($name);
    $last = preg_replace('~^\[(?:Gmail|Google Mail)\]/~iu', '', $plain);
    $lower = jylanLower(trim($last));
    $known = [
        'inbox'=>['الوارد','Inbox'], 'الوارد'=>['الوارد','Inbox'],
        'sent mail'=>['المرسلة','Sent'], 'sent'=>['المرسلة','Sent'],
        'المرسلة'=>['المرسلة','Sent'], 'بريد مرسل'=>['المرسلة','Sent'],
        'البريد المرسل'=>['المرسلة','Sent'], 'الرسائل المرسلة'=>['المرسلة','Sent'],
        'drafts'=>['المسودات','Drafts'], 'المسودات'=>['المسودات','Drafts'], 'مسودات'=>['المسودات','Drafts'],
        'trash'=>['المهملات','Trash'], 'المهملات'=>['المهملات','Trash'],
        'spam'=>['غير المرغوب فيها','Spam'], 'junk'=>['غير المرغوب فيها','Spam'],
        'البريد العشوائي'=>['غير المرغوب فيها','Spam'], 'الرسائل غير المرغوب فيها'=>['غير المرغوب فيها','Spam'],
        'غير المرغوب فيها'=>['غير المرغوب فيها','Spam'],
        'all mail'=>['كل الرسائل','All Mail'], 'كل البريد'=>['كل الرسائل','All Mail'],
        'كل الرسائل'=>['كل الرسائل','All Mail'],
        'starred'=>['المميزة بنجمة','Starred'], 'المميزة بنجمة'=>['المميزة بنجمة','Starred'],
        'الرسائل المميزة بنجمة'=>['المميزة بنجمة','Starred'],
        'important'=>['المهمة','Important'], 'المهمة'=>['المهمة','Important'], 'مهم'=>['المهمة','Important']
    ];
    return isset($known[$lower]) ? jylanTranslate(...$known[$lower]) : $last;
}
function glIcon($name) {
    $s = strtolower(glFolderName($name));
    if ($s === 'inbox') return '✉';
    if (strpos($s,'sent') !== false || strpos($s,'مرسل') !== false) return '➤';
    if (strpos($s,'draft') !== false || strpos($s,'مسود') !== false) return '▤';
    if (strpos($s,'spam') !== false || strpos($s,'junk') !== false || strpos($s,'عشوائ') !== false || strpos($s,'مرغوب') !== false) return '⚠';
    if (strpos($s,'trash') !== false || strpos($s,'مهمل') !== false) return '▥';
    if (strpos($s,'star') !== false || strpos($s,'مميز') !== false) return '☆';
    return '▣';
}
function glUrl($folder, $page=1, $uid=0) {
    global $en;
    return 'inbox.php?' . http_build_query(['folder'=>$folder,'page'=>$page,'uid'=>$uid,'lang'=>$en?'en':'ar']);
}
function glDecodeText($data, $encoding) {
    if ($encoding === 3) return base64_decode($data, true) ?: '';
    if ($encoding === 4) return quoted_printable_decode($data);
    return $data;
}
function glBody($stream, $num) {
    $structure = @imap_fetchstructure($stream, $num);
    $section = '1'; $encoding = 0; $charset = 'UTF-8';
    if ($structure && !empty($structure->parts)) {
        foreach ($structure->parts as $index => $part) {
            if (($part->type ?? -1) !== 0 || strtoupper($part->subtype ?? '') !== 'PLAIN') continue;
            $section = (string)($index + 1); $encoding = (int)($part->encoding ?? 0);
            foreach ($part->parameters ?? [] as $p) if (strtolower($p->attribute ?? '') === 'charset') $charset = $p->value;
            break;
        }
    } elseif ($structure) {
        $encoding = (int)($structure->encoding ?? 0);
        foreach ($structure->parameters ?? [] as $p) if (strtolower($p->attribute ?? '') === 'charset') $charset = $p->value;
    }
    $raw = @imap_fetchbody($stream, $num, $section, FT_PEEK);
    if ($raw === false || $raw === '') $raw = @imap_body($stream, $num, FT_PEEK);
    $text = glDecodeText((string)$raw, $encoding);
    if (function_exists('mb_convert_encoding') && strcasecmp($charset, 'UTF-8') !== 0) {
        try { $text = @mb_convert_encoding($text, 'UTF-8', $charset); } catch (Throwable $e) {}
    }
    return function_exists('mb_substr') ? mb_substr(trim(strip_tags($text)), 0, 15000) : substr(trim(strip_tags($text)), 0, 15000);
}
// حفظ الصفحات المفتوحة محليًا عشان تظهر بدون إنترنت
function glCacheKey($account, $folder, $page, $uid) {
    return hash('sha256', strtolower($account) . "\n" . $folder . "\n" . $page . "\n" . $uid);
}
function glCacheRead($db, $key, $maxAge = 0) {
    if (!($db instanceof mysqli)) return null;
    try {
        $st=$db->prepare('SELECT payload, TIMESTAMPDIFF(SECOND, updated_at, NOW()) FROM company_mail_offline_cache WHERE cache_key=? LIMIT 1');
        $st->bind_param('s',$key); $st->execute(); $st->bind_result($payload, $ageSeconds);
        $found=$st->fetch(); $st->close();
        if (!$found) return null;
        // نسخة قديمة أكثر من المدة المسموحة: تُتجاهل ليُجلب البريد الحي من Gmail.
        if ($maxAge > 0 && $ageSeconds !== null && (int)$ageSeconds > (int)$maxAge) return null;
        $value=json_decode($payload,true);
        return is_array($value) ? $value : null;
    } catch (Throwable $e) { error_log('JYLAN offline mail cache read failed'); return null; }
}
function glCacheWrite($db, $key, $data) {
    if (!($db instanceof mysqli)) return;
    try {
        $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json===false) return;
        $st=$db->prepare('INSERT INTO company_mail_offline_cache (cache_key,payload,updated_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE payload=VALUES(payload),updated_at=NOW()');
        $st->bind_param('ss',$key,$json); $st->execute(); $st->close();
    } catch (Throwable $e) { error_log('JYLAN offline mail cache write failed'); }
}
try {
    inboxEnsureOfflineCache($c);
} catch (Throwable $e) { error_log('JYLAN offline cache schema unavailable'); }
$cfg = inboxConfig();
$error = ''; $folders = []; $messages = []; $body = null; $opened = null; $count = 0; $openedMessage = null;
$selected = (string)($_GET['folder'] ?? 'INBOX');
$page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
$base = '{' . $cfg['host'] . ':' . $cfg['port'] . '/imap/ssl}';
// حفظ قائمة المجلدات
$accountKey = (string)($cfg['user'] ?? '');
$folderIndexKey = glCacheKey($accountKey, '__folder_index__', 1, 0);
$storedIndex = glCacheRead($c, $folderIndexKey);
$defaultFolders = ['INBOX','[Gmail]/Sent Mail','[Gmail]/Drafts','[Gmail]/Starred','[Gmail]/Spam','[Gmail]/Trash'];
$folders = is_array($storedIndex) && !empty($storedIndex['folders']) ? $storedIndex['folders'] : $defaultFolders;
// مهلة قصيرة لو الإنترنت مقطوع
if (function_exists('imap_timeout')) {
    @imap_timeout(IMAP_OPENTIMEOUT, 5);
    @imap_timeout(IMAP_READTIMEOUT, 7);
    @imap_timeout(IMAP_WRITETIMEOUT, 7);
    @imap_timeout(IMAP_CLOSETIMEOUT, 3);
}

// نعرض المحفوظ محليًا، ونتصل بـ Gmail فقط عند التحديث أو لو الرسالة مش محفوظة
$forceRefresh = (($_GET['refresh'] ?? '') === '1') || isset($_GET['mail_notice']);
// bg=1: طلب خلفي من الصفحة نفسها يجدّد النسخة المحفوظة من Gmail بدون أن ينتظره المستخدم
$bgRefresh = (($_GET['bg'] ?? '') === '1');
$cachedPageKey = glCacheKey($accountKey, $selected, $page, 0);
// أي نسخة محفوظة تُعرض فورًا؛ والطلب الخلفي يجلب الحي فقط لو مرّت 20 ثانية على آخر تحديث
$fastPage = !$forceRefresh && !$composeMode ? glCacheRead($c, $cachedPageKey, $bgRefresh ? 20 : 0) : null;
$requestedUid = max(0, (int)($_GET['uid'] ?? 0));
$fastMessage = ($fastPage !== null && $requestedUid > 0)
    ? glCacheRead($c, glCacheKey($accountKey, $selected, $page, $requestedUid)) : null;
$usingFastCache = $fastPage !== null && ($requestedUid === 0 || $fastMessage !== null);
if ($usingFastCache) {
    $folders = $fastPage['folders'] ?? $folders;
    $messages = $fastPage['messages'] ?? [];
    $count = (int)($fastPage['count'] ?? count($messages));
    if ($requestedUid > 0) {
        $body = $fastMessage['body'] ?? '';
        $openedMessage = $fastMessage['openedMessage'] ?? null;
        $opened = $requestedUid;
    }
}
// صفحة كتابة رسالة ما تحتاجش اتصال IMAP
if ($composeMode) {
    // عرض القائمة بدون اتصال
    $folders = is_array($storedIndex) && !empty($storedIndex['folders']) ? $storedIndex['folders'] : $defaultFolders;
} elseif ($usingFastCache) {
    // المحتوى من النسخة المحفوظة
} elseif (!extension_loaded('imap')) $error = jylanTranslate('يلزم تفعيل امتداد PHP IMAP.','Enable PHP IMAP.');
elseif (!inboxEnabled()) $error = jylanTranslate('يلزم إعداد اتصال Gmail.','Configure Gmail IMAP first.');
else {
    $root = @imap_open($base . 'INBOX', $cfg['user'], $cfg['pass'], OP_READONLY, 1);
    if (!$root) $error = jylanTranslate('تعذر الاتصال بحساب Gmail. راجعي الإعدادات.','Could not connect to Gmail. Check settings.');
    else {
        // اكتشاف المجلدات (يكلّف عدة اتصالات) يتم أول مرة أو مرة كل يوم فقط، وغير ذلك نستعمل الفهرس المحفوظ
        $needDiscovery = !is_array($storedIndex) || empty($storedIndex['folders'])
            || (time() - (int)($storedIndex['at'] ?? 0) > 86400);
        $mailboxInfo = $needDiscovery ? (@imap_getmailboxes($root, $base, '*') ?: []) : [];
        if ($needDiscovery && !$mailboxInfo) {
            error_log('JYLAN Gmail: IMAP returned no mailbox list.');
        }
        // Gmail ممكن يعرض نفس المجلد بأكثر من اسم (عربي/إنجليزي)، فنربطهم بمجلد واحد
        $roleOf = static function ($name) {
            $raw = trim(glFolderName($name));
            $last = preg_replace('~^\[(?:gmail|google mail)\]/~iu', '', $raw);
            $last = jylanLower(trim($last));
            $last = preg_replace('/[\x{064B}-\x{065F}\x{0640}]/u', '', $last);
            $roles = [
                'inbox'=>'inbox', 'الوارد'=>'inbox', 'البريد الوارد'=>'inbox',
                'sent mail'=>'sent', 'sent'=>'sent', 'البريد المرسل'=>'sent',
                'الرسائل المرسلة'=>'sent', 'المرسلة'=>'sent', 'بريد مرسل'=>'sent',
                'drafts'=>'drafts', 'المسودات'=>'drafts', 'مسودات'=>'drafts',
                'trash'=>'trash', 'المهملات'=>'trash', 'سلة المهملات'=>'trash', 'المحذوفات'=>'trash', 'البريد المحذوف'=>'trash', 'deleted messages'=>'trash', 'deleted items'=>'trash',
                'spam'=>'spam', 'junk'=>'spam', 'البريد العشوائي'=>'spam',
                'الرسائل غير المرغوب فيها'=>'spam', 'غير المرغوب فيها'=>'spam',
                'البريد غير المرغوب فيه'=>'spam',
                'all mail'=>'all', 'كل البريد'=>'all', 'كل الرسائل'=>'all',
                'starred'=>'starred', 'المميزة بنجمة'=>'starred',
                'الرسائل المميزة بنجمة'=>'starred', 'المميزة'=>'starred',
                'important'=>'important', 'المهمة'=>'important', 'مهم'=>'important'
            ];
            return $roles[$last] ?? 'custom:' . $last;
        };
        $byRole = [];
        if (!$needDiscovery) {
            foreach ($storedIndex['folders'] as $savedName) {
                $savedRole = $roleOf($savedName);
                if (!isset($byRole[$savedRole])) $byRole[$savedRole] = $savedName;
            }
        }
        foreach ($mailboxInfo as $b) {
            if ($b->attributes & LATT_NOSELECT) continue;
            $name = substr($b->name, strlen($base));
            $role = $roleOf($name);
            if (!isset($byRole[$role])) $byRole[$role] = $name;
        }
        $byRole['inbox'] = $byRole['inbox'] ?? 'INBOX';
        // نبحث عن المجلدات الناقصة فقط
        foreach (['spam'=>'[Gmail]/Spam', 'trash'=>'[Gmail]/Trash',
                  'all'=>'[Gmail]/All Mail', 'sent'=>'[Gmail]/Sent Mail',
                  'drafts'=>'[Gmail]/Drafts', 'starred'=>'[Gmail]/Starred'] as $role=>$candidate) {
            if (!$needDiscovery || isset($byRole[$role])) continue;
            $probe = @imap_open($base . $candidate, $cfg['user'], $cfg['pass'], OP_READONLY, 1);
            if ($probe) { $byRole[$role] = $candidate; imap_close($probe); }
        }
        // البحث عن مجلدات Gmail بأسمائها المحلية (بدون إنشاء مجلدات جديدة)
        if ($needDiscovery && !isset($byRole['trash'])) {
            $trashNames = ['[Gmail]/Trash', '[Google Mail]/Trash',
                '[Gmail]/المهملات', '[Gmail]/سلة المهملات',
                '[Google Mail]/المهملات'];
            foreach ($trashNames as $candidate) {
                $encoded = $candidate;
                if (function_exists('imap_utf8_to_mutf7')) {
                    $encoded = imap_utf8_to_mutf7($candidate);
                } elseif (function_exists('mb_convert_encoding')) {
                    $encoded = mb_convert_encoding($candidate, 'UTF7-IMAP', 'UTF-8');
                }
                $test = @imap_open($base . $encoded, $cfg['user'], $cfg['pass'], OP_READONLY, 1);
                if ($test) {
                    $byRole['trash'] = $encoded;
                    imap_close($test);
                    break;
                }
            }
        }
        $folders = array_values($byRole);
        if ($needDiscovery) glCacheWrite($c, $folderIndexKey, ['folders'=>$folders, 'at'=>time()]);
        // الروابط القديمة: نحولها لنفس المجلد
        $selectedRole = $roleOf($selected);
        if (isset($byRole[$selectedRole])) $selected = $byRole[$selectedRole];
        elseif (!in_array($selected, $folders, true)) {
            // لو طلب المحذوفات ما نعرضش الوارد بدلها
            if ($selectedRole === 'trash') {
                $error = jylanTranslate('مجلد المهملات الحقيقي غير متاح عبر IMAP. افتحي Gmail من المتصفح، ثم الإعدادات > التصنيفات، وفعّلي إظهاره في IMAP إن كان الخيار متاحًا. لم تُحذف أي رسالة.',
                    'Gmail Trash is not available through IMAP. Check Gmail web settings > Labels and enable Show in IMAP if available. No messages were deleted.');
            } else {
                $selected = $byRole['inbox'];
            }
        }
        usort($folders, static function($a,$b) use ($roleOf) {
            $priority = ['inbox'=>0,'starred'=>1,'important'=>2,'sent'=>3,
                         'drafts'=>4,'all'=>5,'spam'=>6,'trash'=>7];
            return ($priority[$roleOf($a)] ?? 30) <=> ($priority[$roleOf($b)] ?? 30);
        });
        $stream = $error ? false : ($selected === 'INBOX' ? $root : (@imap_reopen($root, $base . $selected, OP_READONLY, 1) ? $root : false));
        if (!$stream && !$error) $error = jylanTranslate('تعذر فتح مجلد Gmail المطلوب. تأكدي من إعدادات IMAP.','Could not open the requested Gmail folder. Check IMAP settings.');
        else {
            $count = imap_num_msg($stream);
            $last = max(0, $count - ($page - 1) * 25);
            $first = max(1, $last - 24);
            // طلب واحد لكل الرسائل الـ25 بدل طلب منفصل لكل رسالة
            $overview = ($count > 0 && $last >= $first) ? (@imap_fetch_overview($stream, $first . ':' . $last, 0) ?: []) : [];
            if ($overview) {
                usort($overview, static function ($a, $b) { return (int)$b->msgno <=> (int)$a->msgno; });
                foreach ($overview as $o) {
                    $ad = @imap_rfc822_parse_adrlist((string)($o->from ?? ''), '');
                    $from = isset($ad[0]) ? ($ad[0]->mailbox ?? '') . '@' . ($ad[0]->host ?? '') : '';
                    $subject = @iconv_mime_decode($o->subject ?? '', ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
                    $messages[] = ['uid'=>(int)$o->uid, 'unread'=>empty($o->seen) || !empty($o->recent), 'from'=>$from,
                        'subject'=>$subject ?: jylanTranslate('(بدون موضوع)','(No subject)'), 'date'=>$o->date ?? ''];
                }
            } else {
                // احتياطي: الطريقة القديمة لو لم يرجع الخادم النظرة العامة
                for ($i=$last; $i >= $first; $i--) {
                    $h = @imap_headerinfo($stream, $i);
                    if (!$h) continue;
                    $from = isset($h->from[0]) ? ($h->from[0]->mailbox ?? '') . '@' . ($h->from[0]->host ?? '') : '';
                    $subject = @iconv_mime_decode($h->subject ?? '', ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
                    $messages[] = ['uid'=>imap_uid($stream,$i), 'unread'=>!empty($h->Unseen) || (!empty($h->Recent)), 'from'=>$from,
                        'subject'=>$subject ?: jylanTranslate('(بدون موضوع)','(No subject)'), 'date'=>$h->date ?? ''];
                }
            }
            $uid = max(0,(int)($_GET['uid'] ?? 0));
            if ($uid) {
                $num = imap_msgno($stream,$uid);
                if ($num > 0) { $body = glBody($stream,$num); $opened = $uid; foreach ($messages as $candidate) { if ((int)$candidate['uid'] === $uid) { $openedMessage = $candidate; break; } } if (!$openedMessage) { $head = @imap_headerinfo($stream,$num); if ($head) { $openedMessage = ['subject'=>@iconv_mime_decode($head->subject ?? '', ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8'), 'from'=>isset($head->from[0]) ? ($head->from[0]->mailbox ?? '') . '@' . ($head->from[0]->host ?? '') : '', 'date'=>$head->date ?? '']; } } }
            }
            if ($stream !== $root) imap_close($stream);
        }
        imap_close($root);
    }
}
// حفظ الصفحة عند الاتصال، وعرضها بدون اتصال
$cacheKey=glCacheKey($accountKey,$selected,$page,0);
// نفس المجلد في حالة عدم الاتصال
if ($error !== '' && is_array($storedIndex) && !empty($storedIndex['folders'])) {
    $requested = strtolower(trim(preg_replace('~^\[(?:gmail|google mail)\]/~i', '', $selected)));
    foreach ($storedIndex['folders'] as $savedFolder) {
        $savedRole = strtolower(trim(preg_replace('~^\[(?:gmail|google mail)\]/~i', '', $savedFolder)));
        if ($savedRole === $requested) { $selected = $savedFolder; break; }
    }
    $cacheKey=glCacheKey($accountKey,$selected,$page,0);
}

$uidRequested=max(0,(int)($_GET['uid'] ?? 0));
if (!$composeMode && $error === '' && !$usingFastCache) {
    glCacheWrite($c,$cacheKey,['folders'=>$folders,'messages'=>$messages,'count'=>$count]);
    if ($uidRequested && $opened !== null) {
        glCacheWrite($c,glCacheKey((string)($cfg['user'] ?? ''),$selected,$page,$uidRequested),
            ['body'=>$body,'openedMessage'=>$openedMessage]);
    }
}
$offlineMode=false;
$cachedMode=$usingFastCache;
if (!$composeMode && $error !== '') {
    $cached=glCacheRead($c,$cacheKey);
    if ($cached !== null) {
        $folders=$cached['folders'] ?? $folders;
        $messages=$cached['messages'] ?? [];
        $count=(int)($cached['count'] ?? count($messages));
        $offlineMode=true; $error='';
        if ($uidRequested) {
            $cachedBody=glCacheRead($c,glCacheKey((string)($cfg['user'] ?? ''),$selected,$page,$uidRequested));
            if ($cachedBody !== null) {
                $body=$cachedBody['body'] ?? '';
                $openedMessage=$cachedBody['openedMessage'] ?? null;
                $opened=$uidRequested;
            }
        }
    }
    // ما فيش صفحة محفوظة: نعرض الصفحة فاضية
    if (!$offlineMode && $c instanceof mysqli) {
        $offlineMode = true;
        $offlineEmpty = true;
        $error = '';
        $count = 0;
        $messages = [];
    }
}
// توقيع القائمة المعروضة: تستعمله الصفحة لتعرف هل جاء بريد جديد في التحديث الخلفي
$pageSig = '';
foreach ($messages as $mm) { $pageSig .= ($mm['uid'] ?? 0) . ':' . (!empty($mm['unread']) ? 1 : 0) . ','; }
$pageSig = md5($count . '|' . $pageSig);
if ($bgRefresh) {
    header('Content-Type: application/json; charset=utf-8');
    $changed = !$usingFastCache && !$offlineMode && $error === '' && !$composeMode
        && $pageSig !== (string)($_GET['sig'] ?? '');
    echo json_encode(['changed' => $changed]);
    exit;
}
require __DIR__ . '/views/company_mail_view.php';
