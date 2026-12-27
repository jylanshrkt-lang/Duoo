<?php
// بريد الشركة
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    require __DIR__ . '/company_mail_view.php';
    exit;
}
require_once __DIR__ . '/session.php';
include 'db.php';
include_once 'functions.php';
requireRole([ROLE_ADMIN, ROLE_SUPERVISOR]);

// الرسائل الواردة تُحفظ محليًا، والإرسال عن طريق SMTP
function cmRedirect($folder) { header('Location: inbox.php?folder=' . urlencode($folder)); exit; }

// جلب النتائج بدون get_result (عشان تشتغل على PHP 7.2)
function cmFetchRows($stmt) {
    $metadata = $stmt->result_metadata();
    if (!$metadata) {
        throw new RuntimeException('Could not read mail query metadata.');
    }
    $row = [];
    $refs = [];
    while ($field = $metadata->fetch_field()) {
        $row[$field->name] = null;
        $refs[] = &$row[$field->name];
    }
    $metadata->free();
    if (!call_user_func_array([$stmt, 'bind_result'], $refs)) {
        throw new RuntimeException('Could not bind mail query result.');
    }
    $all = [];
    while ($stmt->fetch()) {
        $all[] = array_map(function ($value) { return $value; }, $row);
    }
    return $all;
}

$err = ''; $msg = '';
$folders = ['inbox','sent','drafts','starred','spam','trash'];
$requestedFolder = $_GET['folder'] ?? 'inbox';
$folder = in_array($requestedFolder, $folders, true) ? $requestedFolder : 'inbox';
try {
    inboxEnsureSchema($c);
    $c->query("INSERT IGNORE INTO inbox_sync (id) VALUES (1)");
    inboxEnsureLocalFolders($c);
} catch (Throwable $e) { $err = jylanTranslate('تعذر تجهيز البريد. راجعي اتصال قاعدة البيانات.','Could not initialize mail storage. Check database connection.'); }
$enabled = inboxEnabled();
$mailCfg = appConfig('mail', []);
$realSend = in_array($mailCfg['driver'] ?? 'log', ['smtp','mail'], true);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$err) {
    if (!hash_equals(cmCsrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); $err = jylanTranslate('انتهت صلاحية الطلب. حدّثي الصفحة.','Invalid request. Refresh the page.'); }
    else {
        $act = $_POST['action'] ?? '';
        try {
            if ($act === 'poll' && $enabled) {
                $r = chInboxPoll($c, true);
                $msg = $r['error'] ?: jylanTranslate('تم فحص البريد.','Mailbox checked.');
            } elseif ($act === 'read_all') {
                $c->query('UPDATE inbox_mail SET is_read = 1 WHERE is_read = 0');
            } elseif (in_array($act, ['read','star','move'], true) && ctype_digit((string)($_POST['id'] ?? ''))) {
                $id = (int)$_POST['id'];
                if ($act === 'read') {
                    $st=$c->prepare('UPDATE inbox_mail SET is_read=1 WHERE mail_id=?'); $st->bind_param('i',$id); $st->execute(); $st->close();
                } else {
                    $c->query("INSERT IGNORE INTO company_mail_state (mail_id) SELECT mail_id FROM inbox_mail WHERE mail_id=".$id);
                    if ($act === 'star') {
                        $st=$c->prepare('UPDATE company_mail_state SET starred=1-starred WHERE mail_id=?'); $st->bind_param('i',$id);
                    } else {
                        $target=in_array($_POST['target'] ?? '', ['inbox','spam','trash'],true) ? $_POST['target'] : 'inbox';
                        $st=$c->prepare('UPDATE company_mail_state SET folder=? WHERE mail_id=?'); $st->bind_param('si',$target,$id);
                    }
                    $st->execute(); $st->close();
                }
            } elseif (in_array($act,['send','draft'],true)) {
                $to=trim((string)($_POST['to'] ?? '')); $subject=trim((string)($_POST['subject'] ?? '')); $body=trim((string)($_POST['body'] ?? ''));
                if (strlen($to)>190 || strlen($subject)>255 || strlen($body)>50000 || ($act==='send' && (!filter_var($to,FILTER_VALIDATE_EMAIL) || $subject==='' || $body===''))) {
                    $err=jylanTranslate('راجعي العنوان والموضوع ونص الرسالة.','Check recipient, subject and message.');
                } elseif ($act==='send' && !$realSend) {
                    $err=jylanTranslate('الإرسال الحقيقي غير مفعّل. اضبطي SMTP أولًا.','Real sending is not configured. Enable SMTP first.');
                } else {
                    $delivery=''; $target='drafts';
                    if ($act==='send') {
                        $sendErr='';
                        $ok=chSendMail($mailCfg,$to,$subject,$body,$sendErr);
                        if (!$ok) $err=jylanTranslate('فشل الإرسال: ','Send failed: ').$sendErr;
                        else { $target='sent'; $delivery='sent'; }
                    }
                    if (!$err) {
                        $st=$c->prepare('INSERT INTO company_mail_items (recipient,subject,body,folder,delivery) VALUES (?,?,?,?,?)');
                        $st->bind_param('sssss',$to,$subject,$body,$target,$delivery); $st->execute(); $st->close();
                        $msg=$target==='sent' ? jylanTranslate('تم إرسال الرسالة.','Message sent.') : jylanTranslate('تم حفظ المسودة.','Draft saved.');
                        $folder=$target;
                    }
                }
            } elseif ($act==='item_move' && ctype_digit((string)($_POST['id'] ?? ''))) {
                $id=(int)$_POST['id']; $target=in_array($_POST['target'] ?? '',['drafts','trash'],true) ? $_POST['target'] : 'trash';
                $st=$c->prepare("UPDATE company_mail_items SET folder=? WHERE id=? AND folder IN ('drafts','trash')"); $st->bind_param('si',$target,$id); $st->execute(); $st->close();
            }
        } catch (Throwable $e) { $err=jylanTranslate('تعذر تنفيذ العملية.','Operation failed.'); }
    }
}
// بعد الإرسال نرجع لصفحة البريد
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($err !== '') {
        $_SESSION['company_mail_error'] = $err;
        if (in_array($_POST['action'] ?? '', ['send','draft'], true)) {
            $_SESSION['company_mail_old_input'] = [
                'to' => substr((string)($_POST['to'] ?? ''), 0, 190),
                'subject' => substr((string)($_POST['subject'] ?? ''), 0, 255),
                'body' => substr((string)($_POST['body'] ?? ''), 0, 50000),
            ];
        }
        header('Location: inbox.php?compose=1');
    } elseif (in_array($_POST['action'] ?? '', ['send','draft'], true)) {
        unset($_SESSION['company_mail_old_input']);
        header('Location: inbox.php?mail_notice=' . (($_POST['action'] === 'send') ? 'sent' : 'draft'));
    } else {
        header('Location: inbox.php');
    }
    exit;
}
$queryText = trim((string)($_GET['q'] ?? ''));
$search = function_exists('mb_substr') ? mb_substr($queryText, 0, 100, 'UTF-8') : substr($queryText, 0, 100);
$rows=[]; $items=[]; $unread=0;
try {
    $unread=(int)$c->query("SELECT COUNT(*) FROM inbox_mail m LEFT JOIN company_mail_state s ON s.mail_id=m.mail_id WHERE m.is_read=0 AND COALESCE(s.folder,'inbox')='inbox'")->fetch_row()[0];
    if (in_array($folder,['inbox','starred','spam','trash'],true)) {
        $sql="SELECT m.*, COALESCE(s.folder,'inbox') AS local_folder, COALESCE(s.starred,0) AS starred FROM inbox_mail m LEFT JOIN company_mail_state s ON s.mail_id=m.mail_id WHERE ";
        $sql.= $folder==='starred' ? "s.starred=1 AND COALESCE(s.folder,'inbox')<>'trash'" : "COALESCE(s.folder,'inbox')='".$folder."'";
        if ($search!=='') $sql.=" AND (m.subject LIKE ? OR m.from_addr LIKE ? OR m.body LIKE ?)";
        $sql.=' ORDER BY m.mail_id DESC LIMIT 100';
        $st=$c->prepare($sql);
        if ($search!=='') { $like='%'.$search.'%'; $st->bind_param('sss',$like,$like,$like); }
        $st->execute(); $rows = cmFetchRows($st); $st->close();
    } else {
        $sql='SELECT * FROM company_mail_items WHERE folder=?';
        if ($search!=='') $sql.=' AND (subject LIKE ? OR recipient LIKE ? OR body LIKE ?)';
        $sql.=' ORDER BY id DESC LIMIT 100'; $st=$c->prepare($sql);
        if ($search!=='') { $like='%'.$search.'%'; $st->bind_param('ssss',$folder,$like,$like,$like); } else $st->bind_param('s',$folder);
        $st->execute(); $items = cmFetchRows($st); $st->close();
    }
} catch (Throwable $e) {
    error_log('JYLAN Mail Error: ' . $e->getMessage());
    $err = jylanTranslate('تعذر تحميل الرسائل.','Unable to load messages.');
}
$pageTitle='بريد الشركة'; include 'layout_top.php';
$labels=['inbox'=>['الوارد','Inbox'],'sent'=>['المرسل','Sent'],'drafts'=>['المسودات','Drafts'],'starred'=>['المميزة','Starred'],'spam'=>['غير المرغوب فيها','Spam'],'trash'=>['المهملات','Trash']];
require __DIR__ . '/views/inbox.php';
