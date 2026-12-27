<?php
// تبديل اللغة (عربي / English).
// الفكرة: الصفحات مكتوبة بالعربية، وعند اختيار English تُترجم مخرجات HTML تلقائيًا
// من القاموس lang_en.php (النصوص الظاهرة والـ placeholder والـ title وغيرها فقط)
// دون المساس بقيم الحقول (value) ولا الروابط ولا منطق الصفحة.
// عبارة بدون ترجمة في القاموس تبقى بالعربية، ولا تتعطل أي صفحة.

if (!function_exists('langIsEn')) {

    define('LANG_COOKIE', 'jlang');

    function langIsEn() { return ($GLOBALS['__lang'] ?? 'ar') === 'en'; }

    // تحديد اللغة: ?lang=ar|en ثم الجلسة ثم الكوكي، والافتراضي العربية
    function langInit() {
        $l = null;
        if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
            $l = $_GET['lang'];
            $_SESSION['lang'] = $l;
            if (!headers_sent()) {
                setcookie(LANG_COOKIE, $l, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax',
                                              'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
            }
        } elseif (isset($_SESSION['lang']) && in_array($_SESSION['lang'], ['ar', 'en'], true)) {
            $l = $_SESSION['lang'];
        } elseif (isset($_COOKIE[LANG_COOKIE]) && in_array($_COOKIE[LANG_COOKIE], ['ar', 'en'], true)) {
            $l = $_COOKIE[LANG_COOKIE];
        }
        $GLOBALS['__lang'] = $l ?: 'ar';
        if ($GLOBALS['__lang'] === 'en' && PHP_SAPI !== 'cli') {
            ob_start('langBuffer');
        }
    }

    // رابط التبديل: نفس الصفحة بنفس المعاملات مع تغيير lang
    function langToggleUrl() {
        $q = $_GET;
        $q['lang'] = langIsEn() ? 'ar' : 'en';
        unset($q['timeout']);
        return basename($_SERVER['SCRIPT_NAME'] ?? 'index.php') . '?' . http_build_query($q);
    }

    function langToggleLabel() { return langIsEn() ? 'العربية' : 'English'; }

    // ---- القاموس (يُفهرس مرة واحدة حسب أول كلمة، والأطول أولًا) ----
    function langIndex() {
        static $idx = null;
        if ($idx !== null) return $idx;
        $f = __DIR__ . '/lang_en.php';
        $d = is_file($f) ? (array)include $f : [];
        $idx = [];
        foreach ($d as $k => $v) {
            if (strpos($k, '، ') === 0) { $k = substr($k, strlen('، ')); $v = ltrim($v, ', '); }
            if (!preg_match('/^([\x{0621}-\x{0652}]+)/u', $k, $m)) continue;
            $idx[$m[1]][$k] = $v;
        }
        foreach ($idx as $w => $list) {
            uksort($list, function ($a, $b) { return strlen($b) <=> strlen($a); });
            $idx[$w] = $list;
        }
        return $idx;
    }

    // ترجمة نص واحد (بدون وسوم): مطابقة الأطول من بداية كل كلمة، وحدّها حرف غير عربي
    function langText($s) {
        if ($s === '' || !preg_match('/[\x{0600}-\x{06FF}]/u', $s)) return $s;
        $idx = langIndex();
        if (!preg_match_all('/[\x{0621}-\x{0652}]+/u', $s, $mm, PREG_OFFSET_CAPTURE)) return $s;
        $out = ''; $pos = 0; $n = strlen($s);
        foreach ($mm[0] as $w) {
            [$word, $off] = $w;
            if ($off < $pos || !isset($idx[$word])) continue;
            foreach ($idx[$word] as $key => $val) {
                $kl = strlen($key);
                if (substr_compare($s, $key, $off, $kl) !== 0) continue;
                if (preg_match('/[\x{0621}-\x{0652}]$/u', $key) && $off + $kl < $n
                    && preg_match('/^[\x{0621}-\x{0652}]/u', substr($s, $off + $kl, 4))) continue;   // وسط كلمة
                $out .= substr($s, $pos, $off - $pos) . $val;
                $pos = $off + $kl;
                break;
            }
        }
        $out .= substr($s, $pos);
        return strtr($out, ['،' => ',', '؟' => '?', '؛' => ';', '٫' => '.', '٬' => ',']);
    }

    // ترجمة صفحة HTML كاملة
    function langHtml($html) {
        // أجزاء: سكربت / ستايل / وسم / نص
        $parts = preg_split('~(<script\b[^>]*>.*?</script>|<style\b[^>]*>.*?</style>|<!--.*?-->|<[^>]+>)~su',
                            $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        $skip = false;                                   // مناطق بين <!--noi18n--> و <!--/noi18n--> تبقى كما هي
        foreach ($parts as $i => $p) {
            if ($p === '') continue;
            if ($p === '<!--noi18n-->')  { $skip = true;  $out .= $p; continue; }
            if ($p === '<!--/noi18n-->') { $skip = false; $out .= $p; continue; }
            if ($skip) { $out .= $p; continue; }
            if ($i % 2 === 0) { $out .= langText($p); continue; }          // نص عادي
            $c = $p[0] === '<' ? ($p[1] ?? '') : '';
            if ($c === '!') { $out .= $p; continue; }                      // تعليق / doctype
            if (stripos($p, '<style') === 0) { $out .= $p; continue; }
            if (stripos($p, '<script') === 0) { $out .= langScript($p); continue; }
            $out .= langTag($p);
        }
        return $out;
    }

    // وسم: نترجم الخصائص المعروضة فقط
    function langTag($tag) {
        $tag = preg_replace('/\blang="ar"/', 'lang="en"', $tag);
        $tag = preg_replace('/\bdir="rtl"/', 'dir="ltr"', $tag);
        if (!preg_match('/[\x{0600}-\x{06FF}]/u', $tag)) return $tag;
        $isBtn = preg_match('/\btype\s*=\s*["\']?(submit|button|reset)/i', $tag);
        return preg_replace_callback('/\b(placeholder|title|alt|aria-label|label|data-confirm|onclick|onsubmit|data-empty|data-label|value)\s*=\s*("([^"]*)"|\'([^\']*)\')/u',
            function ($m) use ($isBtn) {
                $name = strtolower($m[1]);
                if ($name === 'value' && !$isBtn) return $m[0];
                $q = $m[2][0];
                $val = $m[3] !== '' ? $m[3] : ($m[4] ?? '');
                if ($val === '') return $m[0];
                $t = langText($val);
                if ($t === $val) return $m[0];
                // ضمان عدم كسر علامات الاقتباس
                if ($q === '"') $t = str_replace('"', '&quot;', $t); else $t = str_replace("'", '&#39;', $t);
                return $m[1] . '=' . $q . $t . $q;
            }, $tag);
    }

    // سكربت: نترجم النصوص داخل علامات اقتباس فقط (رسائل للمستخدم)
    function langScript($s) {
        return preg_replace_callback('/(["\'])((?:(?!\1)[^\\\\\n])*[\x{0600}-\x{06FF}](?:(?!\1)[^\\\\\n])*)\1/u', function ($m) {
            if (!preg_match('/\s/u', $m[2])) return $m[0];          // كلمة واحدة: غالبًا قيمة تُقارَن في الكود
                    $t = langText($m[2]);
            if (strpos($t, $m[1]) !== false) return $m[0];
            return $m[1] . $t . $m[1];
        }, $s);
    }

    // مُعالج المخزن: لا نترجم إلا ردود HTML
    function langBuffer($buf) {
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) return $buf;
        }
        if (ltrim($buf) === '' || ltrim($buf)[0] !== '<') return $buf;
        return langHtml($buf);
    }
}
