<?php
// يستقبل سؤال المستخدم ويجيب عليه من المحرك المحلي (ai_engine.php) حسب دوره.
// بدون إنترنت وبدون مفتاح. مرشد فقط: لا ينفذ أي عملية ولا يعدّل بيانات.
require_once __DIR__ . "/session.php";
header('Content-Type: application/json; charset=utf-8');

function out($arr, $status = 200) {
    http_response_code($status);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id'])) { out(['error' => true, 'reply' => (langIsEn() ? 'Please sign in first.' : 'يرجى تسجيل الدخول أولًا.')], 401); }

include "db.php";          // يفحص رمز CSRF
ini_set('display_errors', 0);
include_once __DIR__ . "/functions.php";
include_once __DIR__ . "/lib/ai_engine.php";
include_once __DIR__ . "/lib/ai_english.php";
$aiEn = langIsEn();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { out(['error' => true, 'reply' => ($aiEn ? 'Invalid request.' : 'طلب غير صالح.')], 405); }

$role    = (int)$_SESSION['role_id'];
$message = jylanTextCut(trim((string)($_POST['message'] ?? '')), 0, 400);
if ($message === '') { out(['error' => true, 'reply' => ($aiEn ? 'Enter a question first.' : 'اكتب سؤالًا أولًا.')], 400); }

// حد 12 سؤالًا في الدقيقة لكل جلسة
$now = time();
$_SESSION['ai_hits'] = array_values(array_filter($_SESSION['ai_hits'] ?? [], function ($t) use ($now) { return $t > $now - 60; }));
if (count($_SESSION['ai_hits']) >= 12) { out(['error' => true, 'reply' => ($aiEn ? 'Too many questions. Please wait a minute.' : 'أسئلة كثيرة في وقت قصير، انتظر دقيقة وحاول مرة ثانية.')], 429); }
$_SESSION['ai_hits'][] = $now;

// صفحات كل دور (نفس menu.php) للتحقق من الرابط
$PAGES = [
    'employees.php' => [1], 'departments.php' => [1], 'users.php' => [1], 'approvals.php' => [2], 'finance.php' => [3],
    'treasury.php' => [1, 2, 3], 'accounting.php' => [1, 2, 3], 'custody.php' => [1, 2, 3, 4], 'expenses.php' => [1, 2, 3, 4],
    'inventory.php' => [4, 5], 'items.php' => [5], 'reports.php' => [1, 2, 3], 'logs.php' => [1, 2], 'backup.php' => [1],
    'profile.php' => [1, 2, 3, 4, 5], 'notifications.php' => [1, 2, 3, 4, 5],
    'budgets.php' => [1, 2, 3], 'contact.php' => [1, 2, 3, 4, 5], 'outbox.php' => [1], 'inbox.php' => [1, 2], 'login_history.php' => [1],
];

// بيانات حيّة للقراءة فقط (الموظف يرى بياناته هو فقط)
function aiLive($c, $kind, $role) {
    try {
        if ($kind === 'my_custody' && $role === ROLE_STAFF) {
            $emp = myEmployeeId($c); $lines = [];
            $st = $c->prepare("SELECT status, COUNT(*), COALESCE(SUM(remaining_amount),0) FROM custody WHERE employee_id = ? GROUP BY status");
            $st->bind_param("i", $emp); $st->execute(); $st->bind_result($s, $n, $rem);
            while ($st->fetch()) { $lines[] = "- عُهد «$s»: $n" . ($s === 'مصروفة' ? " (المتبقي " . money($rem) . " د.ل)" : ""); }
            $st->close();
            return $lines ? "وضعك الآن:\n" . implode("\n", $lines) : "ما عندك عُهد حتى الآن.";
        }
        if ($kind === 'balance' && roleInList($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_FINANCE])) { return "رصيد الخزينة الحالي: **" . money(treasuryBalance($c)) . " د.ل**"; }
        if ($kind === 'pending_approvals' && $role === ROLE_SUPERVISOR) { return "طلبات بانتظار اعتمادك: **" . (int)$c->query("SELECT COUNT(*) FROM custody WHERE status = 'قيد المراجعة'")->fetch_row()[0] . "**"; }
        if ($kind === 'pending_expenses' && $role === ROLE_FINANCE) { return "مصروفات بانتظار مراجعتك: **" . (int)$c->query("SELECT COUNT(*) FROM expense WHERE status = 'قيد المراجعة'")->fetch_row()[0] . "**"; }
        if ($kind === 'low_stock' && roleInList($role, [ROLE_STAFF, ROLE_STORE])) {
            itemEnsureArchive($c);
            $r = $c->query("SELECT item_name, quantity FROM item WHERE archived_at IS NULL AND quantity <= reorder_level ORDER BY quantity LIMIT 10");
            $low = []; while ($x = $r->fetch_assoc()) { $low[] = $x['item_name'] . " (" . $x['quantity'] . ")"; }
            return $low ? "أصناف وصلت حد إعادة الطلب: " . implode("، ", $low) : "لا توجد أصناف وصلت حد إعادة الطلب.";
        }
    } catch (Throwable $e) {}
    return '';
}

$names = aiRoleNames();
$reply = ''; $link = null; $next = [];

// سؤال من القائمة الثابتة: يصل معرّف الموضوع فنجيب منه مباشرة (بشرط أن يكون لدور السائل)
$m = null; $fromList = false;
$topicId = (string)($_POST['topic'] ?? '');
if ($topicId !== '' && preg_match('/^[a-z_0-9]+$/', $topicId)) {
    $tt = aiTopicById($topicId);
    if ($tt) { $m = ['topic' => $tt, 'allowed' => in_array($role, $tt['roles'])]; $fromList = true; }
}
if (!$m) { $m = aiMatch($message, $role); }
$talk = $fromList ? null : aiSmallTalk($message);

if ($talk === 'greet') {
    $reply = "أهلًا بك! أنا المساعد الإرشادي لمنظومة جيلان، أجاوبك على أسئلة استخدام المنظومة حسب دورك (" . ($names[$role] ?? '') . "). اختر سؤالًا من الأسفل أو اكتب سؤالك.";
    $next = $aiEn ? [] : aiStarters($role);
} elseif ($talk === 'thanks') {
    $reply = "العفو! أي سؤال ثاني أنا موجود.";
} elseif ($talk === 'help' && !$m) {
    $reply = "أجاوبك عن استخدام المنظومة حسب دورك (" . ($names[$role] ?? '') . "): خطوات الشاشات، حالة عُهدك أو رصيد الخزينة (إن كان من صلاحياتك)، والأمان والدخول.";
    $next = $aiEn ? [] : aiStarters($role);
} elseif ($m && $m['allowed']) {
    $t = $m['topic'];
    $reply = $aiEn ? aiEnglishText($t['id'], 'a') : aiAnswerText($t, $role);
    if (!$aiEn && !empty($t['live'])) {
        $live = aiLive($c, $t['live'], $role);
        if ($live !== '') { $reply = ($t['id'] === 'balance' || $t['id'] === 'low_stock' ? $live . "\n\n" . $reply : $reply . "\n\n" . $live); }
    }
    if (!empty($t['link']) && isset($PAGES[$t['link']]) && in_array($role, $PAGES[$t['link']])) { $link = $t['link']; }
    $next = $aiEn ? [] : ($t['next'] ?? []);
} elseif ($m) {
    $t = $m['topic'];
    $reply = "هذا الإجراء ليس من صلاحيات دورك (" . ($names[$role] ?? '') . ")، وهو من صلاحيات: **" . $t['by'] . "**. تواصل معه إذا احتجته.";
    $next = $aiEn ? [] : aiStarters($role);
} else {
    $reply = "ما قدرت أحدد المقصود من سؤالك. جرّب تكتبه بطريقة ثانية، أو اختر أحد الأسئلة المقترحة لدورك.";
    $next = $aiEn ? [] : aiStarters($role);
}

if ($aiEn) {
    if ($talk === 'greet') $reply = 'Welcome! Choose a suggested question below or ask about using the system.';
    elseif ($talk === 'thanks') $reply = 'You are welcome!';
    elseif ($talk === 'help' && !$m) $reply = 'Select a suggested question to learn how to use the system.';
    elseif ($m && !$m['allowed']) $reply = 'Your role does not have permission for this action.';
    elseif (!$m) $reply = 'I could not identify that question. Please choose one of the suggested topics.';
    $next = [];
}
out(['reply' => $reply, 'fallback' => false, 'link' => $link, 'suggestions' => array_slice($next, 0, 3)]);