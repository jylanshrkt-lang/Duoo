<?php
if (basename($_SERVER["SCRIPT_FILENAME"]) === basename(__FILE__)) { http_response_code(403); exit("Forbidden"); }   // منع فتح هذا الملف مباشرة من المتصفح

// شريط تعريفي أعلى كل صفحة: اسم القسم + جملة توضّح وظيفة الصفحة + رسمة بألوان شعار جيلان (النيلي والبرتقالي).
// تُدرج تلقائيًا من layout_top.php، فلا حاجة لتعديل كل صفحة.

// صندوق ثلاثي الأبعاد: واجهة + سطح + جانب
function paBox($x, $y, $w, $h, $d, $f, $t, $s, $extra = '') {
    $dy = round($d * 0.55, 1);
    return '<g>' . '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" fill="' . $f . '"/>'
        . '<polygon points="' . $x . ',' . $y . ' ' . ($x + $d) . ',' . ($y - $dy) . ' ' . ($x + $w + $d) . ',' . ($y - $dy) . ' ' . ($x + $w) . ',' . $y . '" fill="' . $t . '"/>'
        . '<polygon points="' . ($x + $w) . ',' . $y . ' ' . ($x + $w + $d) . ',' . ($y - $dy) . ' ' . ($x + $w + $d) . ',' . ($y + $h - $dy) . ' ' . ($x + $w) . ',' . ($y + $h) . '" fill="' . $s . '"/>' . $extra . '</g>';
}
function paCoin($cx, $cy, $rx, $h, $face = '#F2813F', $side = '#B8501C') {
    $ry = round($rx * 0.38, 1);
    return '<g><path d="M' . ($cx - $rx) . ' ' . $cy . 'v' . $h . 'a' . $rx . ' ' . $ry . ' 0 0 0 ' . (2 * $rx) . ' 0v-' . $h . 'z" fill="' . $side . '"/>'
        . '<ellipse cx="' . $cx . '" cy="' . $cy . '" rx="' . $rx . '" ry="' . $ry . '" fill="' . $face . '"/><ellipse cx="' . $cx . '" cy="' . $cy . '" rx="' . round($rx * 0.62, 1) . '" ry="' . round($ry * 0.62, 1) . '" fill="none" stroke="#fff" stroke-opacity=".45" stroke-width="1.5"/></g>';
}

function pageArtSvgs() {
    static $s = null;
    if ($s !== null) { return $s; }
    $W = '#FFFFFF'; $L = '#E8E5FA'; $L2 = '#CFCAF1'; $O = '#F2813F'; $O2 = '#D9672B'; $O3 = '#B8501C'; $I = '#6C60D6'; $I2 = '#4B3FB8'; $I3 = '#2C2273';
    $s = [];

    // المخازن: كومة صناديق + رف + بطاقة مستوى المخزون
    $s['warehouse'] =
        '<rect x="180" y="30" width="6" height="112" rx="2" fill="' . $L2 . '"/><rect x="290" y="30" width="6" height="112" rx="2" fill="' . $L2 . '"/>'
        . '<rect x="180" y="82" width="116" height="6" rx="3" fill="' . $L . '"/><rect x="180" y="138" width="116" height="6" rx="3" fill="' . $L . '"/>'
        . paBox(192, 54, 34, 28, 10, $O, '#F8A06A', $O3) . paBox(234, 62, 28, 20, 10, $L, $W, $L2) . paBox(268, 50, 18, 32, 8, $I, '#8C82E8', $I2)
        . paBox(190, 110, 40, 28, 10, $W, '#fff', $L2) . paBox(238, 116, 30, 22, 10, $O, '#F8A06A', $O3)
        . '<ellipse cx="90" cy="148" rx="74" ry="9" fill="#0E0A30" opacity=".25"/>'
        . paBox(30, 112, 52, 34, 14, $L, $W, $L2, '<rect x="30" y="124" width="52" height="8" fill="' . $O2 . '" opacity=".85"/>')
        . paBox(90, 112, 52, 34, 14, $O, '#F8A06A', $O3, '<rect x="90" y="124" width="52" height="8" fill="#fff" opacity=".5"/>')
        . paBox(58, 74, 56, 38, 14, $W, '#fff', $L2, '<rect x="58" y="88" width="56" height="9" fill="' . $I . '" opacity=".9"/><rect x="76" y="76" width="20" height="5" rx="2" fill="' . $L2 . '"/>')
        . '<g filter="url(#sh)"><rect x="118" y="20" width="92" height="46" rx="10" fill="' . $W . '"/><rect x="128" y="30" width="44" height="6" rx="3" fill="' . $L2 . '"/><rect x="128" y="44" width="72" height="8" rx="4" fill="' . $L . '"/><rect x="128" y="44" width="46" height="8" rx="4" fill="' . $O . '"/></g>';

    // المالية: عملات + لوحة نمو
    $s['finance'] =
        '<ellipse cx="86" cy="148" rx="70" ry="8" fill="#0E0A30" opacity=".25"/>'
        . paCoin(70, 128, 34, 8) . paCoin(70, 118, 34, 8, $L, $L2) . paCoin(70, 108, 34, 8) . paCoin(70, 98, 34, 8, $L, $L2) . paCoin(70, 88, 34, 8)
        . '<ellipse cx="70" cy="88" rx="22" ry="8" fill="none"/><text x="70" y="92" text-anchor="middle" font-size="12" font-weight="700" fill="#fff" font-family="IBM Plex Sans Arabic,Arial,sans-serif">د.ل</text>'
        . paCoin(130, 140, 22, 6, $L, $L2) . paCoin(130, 133, 22, 6)
        . '<g filter="url(#sh)"><rect x="168" y="30" width="128" height="104" rx="14" fill="' . $W . '"/>'
        . '<rect x="182" y="96" width="16" height="26" rx="3" fill="' . $L2 . '"/><rect x="206" y="80" width="16" height="42" rx="3" fill="' . $I . '"/><rect x="230" y="88" width="16" height="34" rx="3" fill="' . $L2 . '"/><rect x="254" y="62" width="16" height="60" rx="3" fill="' . $O . '"/>'
        . '<path d="M182 76l26-18 24 8 40-26" fill="none" stroke="' . $I3 . '" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M262 42h10v10" fill="none" stroke="' . $I3 . '" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<rect x="182" y="40" width="44" height="6" rx="3" fill="' . $L . '"/></g>';

    // كشف الحساب: ورقة جدول + آلة حاسبة
    $s['ledger'] =
        '<g filter="url(#sh)"><rect x="40" y="18" width="130" height="128" rx="12" fill="' . $W . '"/><rect x="40" y="18" width="130" height="28" rx="12" fill="' . $I . '"/><rect x="40" y="34" width="130" height="12" fill="' . $I . '"/>'
        . '<rect x="54" y="26" width="46" height="7" rx="3.5" fill="#fff" opacity=".85"/>'
        . '<g fill="' . $L . '"><rect x="54" y="58" width="102" height="12" rx="4"/><rect x="54" y="78" width="102" height="12" rx="4"/><rect x="54" y="98" width="102" height="12" rx="4"/></g>'
        . '<g fill="' . $L2 . '"><rect x="60" y="62" width="40" height="4" rx="2"/><rect x="60" y="82" width="52" height="4" rx="2"/><rect x="60" y="102" width="34" height="4" rx="2"/></g>'
        . '<g fill="' . $O . '"><rect x="124" y="62" width="26" height="4" rx="2"/><rect x="124" y="82" width="26" height="4" rx="2"/><rect x="124" y="102" width="26" height="4" rx="2"/></g>'
        . '<rect x="54" y="120" width="102" height="14" rx="5" fill="' . $I3 . '"/><rect x="124" y="126" width="26" height="4" rx="2" fill="#fff"/></g>'
        . '<g filter="url(#sh)"><rect x="196" y="36" width="82" height="108" rx="12" fill="' . $I3 . '"/><rect x="206" y="46" width="62" height="26" rx="6" fill="' . $L . '"/><rect x="236" y="54" width="26" height="6" rx="3" fill="' . $I . '"/>'
        . '<g fill="' . $I . '"><rect x="206" y="82" width="16" height="14" rx="4"/><rect x="226" y="82" width="16" height="14" rx="4"/><rect x="246" y="82" width="22" height="14" rx="4" fill="' . $O . '"/><rect x="206" y="102" width="16" height="14" rx="4"/><rect x="226" y="102" width="16" height="14" rx="4"/><rect x="246" y="102" width="22" height="34" rx="4" fill="' . $O . '"/><rect x="206" y="122" width="36" height="14" rx="4"/></g></g>';

    // الخزينة
    $s['vault'] =
        '<ellipse cx="160" cy="152" rx="96" ry="9" fill="#0E0A30" opacity=".25"/>'
        . '<g filter="url(#sh)"><rect x="96" y="20" width="128" height="124" rx="16" fill="' . $I . '"/><rect x="106" y="30" width="108" height="104" rx="11" fill="' . $I2 . '"/>'
        . '<circle cx="160" cy="82" r="38" fill="' . $L . '"/><circle cx="160" cy="82" r="28" fill="' . $W . '"/><circle cx="160" cy="82" r="10" fill="' . $O . '"/>'
        . '<path d="M160 82V60M160 82l20 12M160 82l-20 12" stroke="' . $I3 . '" stroke-width="5" stroke-linecap="round"/><rect x="116" y="112" width="16" height="6" rx="3" fill="' . $L2 . '"/></g>'
        . '<rect x="112" y="144" width="16" height="8" rx="3" fill="' . $I3 . '"/><rect x="192" y="144" width="16" height="8" rx="3" fill="' . $I3 . '"/>'
        . paBox(240, 112, 52, 22, 10, $O, '#F8A06A', $O3, '<rect x="258" y="112" width="16" height="22" fill="#fff" opacity=".4"/>') . paBox(236, 90, 52, 22, 10, $O, '#F8A06A', $O3, '<rect x="254" y="90" width="16" height="22" fill="#fff" opacity=".4"/>')
        . paCoin(54, 134, 22, 6) . paCoin(54, 127, 22, 6, $L, $L2) . paCoin(54, 120, 22, 6);

    // العهد: محفظة وبطاقات
    $s['wallet'] =
        '<ellipse cx="160" cy="152" rx="100" ry="9" fill="#0E0A30" opacity=".25"/>'
        . '<g filter="url(#sh)"><rect x="120" y="22" width="90" height="56" rx="10" fill="' . $L . '" transform="rotate(-10 165 50)"/><rect x="130" y="30" width="90" height="56" rx="10" fill="' . $O . '" transform="rotate(-4 175 58)"/><rect x="140" y="42" width="30" height="8" rx="3" fill="#fff" opacity=".7" transform="rotate(-4 175 58)"/></g>'
        . '<g filter="url(#sh)"><rect x="70" y="60" width="180" height="86" rx="16" fill="' . $I . '"/><rect x="70" y="60" width="180" height="86" rx="16" fill="url(#gI)"/><rect x="198" y="88" width="64" height="34" rx="12" fill="' . $W . '"/><circle cx="218" cy="105" r="7" fill="' . $O . '"/><path d="M84 74h90" stroke="#fff" stroke-opacity=".25" stroke-width="3" stroke-linecap="round"/></g>'
        . paCoin(278, 70, 22, 6) . '<text x="278" y="74" text-anchor="middle" font-size="11" font-weight="700" fill="#fff" font-family="IBM Plex Sans Arabic,Arial,sans-serif">د.ل</text>';

    // المصروفات: إيصال وختم
    $s['receipt'] =
        '<g filter="url(#sh)"><path d="M86 14h124v132l-15.5-10-15.5 10-15.5-10-15.5 10-15.5-10-15.5 10-15.5-10z" fill="' . $W . '"/>'
        . '<rect x="102" y="30" width="62" height="10" rx="5" fill="' . $I . '"/><g fill="' . $L . '"><rect x="102" y="54" width="92" height="8" rx="4"/><rect x="102" y="70" width="92" height="8" rx="4"/><rect x="102" y="86" width="60" height="8" rx="4"/></g>'
        . '<rect x="102" y="106" width="92" height="12" rx="5" fill="' . $I3 . '"/><rect x="156" y="110" width="30" height="4" rx="2" fill="#fff"/></g>'
        . '<g filter="url(#sh)" transform="rotate(-14 236 96)"><circle cx="236" cy="96" r="34" fill="' . $O . '"/><circle cx="236" cy="96" r="27" fill="none" stroke="#fff" stroke-width="2.5" stroke-dasharray="4 3"/><path d="M222 97l10 10 19-22" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/></g>'
        . '<g filter="url(#sh)"><rect x="40" y="62" width="14" height="70" rx="5" fill="' . $I . '" transform="rotate(24 47 97)"/><path d="M36 138l6-12 8 5z" fill="' . $O . '" transform="rotate(24 47 97)"/></g>';

    // الميزانيات / التقارير
    $s['chart'] =
        '<g filter="url(#sh)"><rect x="30" y="24" width="168" height="120" rx="14" fill="' . $W . '"/><g fill="' . $L . '"><rect x="44" y="38" width="60" height="7" rx="3.5"/></g>'
        . '<path d="M44 124h140M44 100h140M44 76h140" stroke="' . $L . '" stroke-width="2"/>'
        . '<rect x="52" y="92" width="18" height="32" rx="4" fill="' . $L2 . '"/><rect x="80" y="74" width="18" height="50" rx="4" fill="' . $I . '"/><rect x="108" y="84" width="18" height="40" rx="4" fill="' . $L2 . '"/><rect x="136" y="58" width="18" height="66" rx="4" fill="' . $O . '"/><rect x="164" y="68" width="18" height="56" rx="4" fill="' . $I . '"/></g>'
        . '<g filter="url(#sh)"><circle cx="248" cy="76" r="48" fill="' . $W . '"/><circle cx="248" cy="76" r="34" fill="' . $L . '"/>'
        . '<path d="M248 76V42a34 34 0 0 1 32.3 23.4z" fill="' . $O . '"/><path d="M248 76l32.3-10.6A34 34 0 0 1 262 106z" fill="' . $I . '"/><circle cx="248" cy="76" r="17" fill="' . $W . '"/></g>'
        . '<g filter="url(#sh)"><rect x="204" y="124" width="84" height="26" rx="10" fill="' . $I3 . '"/><rect x="214" y="133" width="36" height="6" rx="3" fill="#fff"/><circle cx="270" cy="137" r="6" fill="' . $O . '"/></g>';

    // الاعتمادات
    $s['approve'] =
        '<g filter="url(#sh)"><rect x="70" y="22" width="130" height="130" rx="14" fill="' . $W . '"/><rect x="108" y="12" width="54" height="22" rx="9" fill="' . $I . '"/>'
        . '<g><rect x="86" y="52" width="20" height="20" rx="6" fill="' . $O . '"/><path d="M91 62l4 4 7-8" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><rect x="116" y="56" width="70" height="6" rx="3" fill="' . $L2 . '"/><rect x="116" y="66" width="44" height="5" rx="2.5" fill="' . $L . '"/></g>'
        . '<g><rect x="86" y="84" width="20" height="20" rx="6" fill="' . $O . '"/><path d="M91 94l4 4 7-8" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><rect x="116" y="88" width="70" height="6" rx="3" fill="' . $L2 . '"/><rect x="116" y="98" width="52" height="5" rx="2.5" fill="' . $L . '"/></g>'
        . '<g><rect x="86" y="116" width="20" height="20" rx="6" fill="' . $L . '"/><rect x="116" y="120" width="70" height="6" rx="3" fill="' . $L . '"/><rect x="116" y="130" width="40" height="5" rx="2.5" fill="' . $L . '"/></g></g>'
        . '<g filter="url(#sh)"><circle cx="240" cy="96" r="34" fill="' . $O . '"/><path d="M224 97l12 12 22-26" fill="none" stroke="#fff" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/></g>';

    // الموظفون
    $s['people'] =
        '<ellipse cx="160" cy="152" rx="110" ry="9" fill="#0E0A30" opacity=".25"/>'
        . '<g filter="url(#sh)"><rect x="40" y="52" width="76" height="96" rx="14" fill="' . $W . '"/><circle cx="78" cy="82" r="17" fill="' . $O . '"/><path d="M50 138c0-17 12-28 28-28s28 11 28 28z" fill="' . $O . '"/><rect x="56" y="120" width="44" height="4" rx="2" fill="#fff" opacity=".4"/></g>'
        . '<g filter="url(#sh)"><rect x="204" y="52" width="76" height="96" rx="14" fill="' . $W . '"/><circle cx="242" cy="82" r="17" fill="' . $I . '"/><path d="M214 138c0-17 12-28 28-28s28 11 28 28z" fill="' . $I . '"/></g>'
        . '<g filter="url(#sh)"><rect x="112" y="26" width="96" height="122" rx="16" fill="' . $W . '"/><rect x="112" y="26" width="96" height="30" rx="16" fill="' . $I3 . '"/><rect x="112" y="42" width="96" height="14" fill="' . $I3 . '"/><circle cx="160" cy="76" r="20" fill="' . $I2 . '"/><path d="M126 140c0-20 15-33 34-33s34 13 34 33z" fill="' . $I2 . '"/><rect x="136" y="34" width="48" height="6" rx="3" fill="#fff" opacity=".8"/></g>';

    // الأقسام
    $s['org'] =
        '<path d="M160 52v18M70 70h180M70 70v18M160 70v18M250 70v18" stroke="' . $L2 . '" stroke-width="4" stroke-linecap="round" fill="none"/>'
        . '<g filter="url(#sh)"><rect x="108" y="14" width="104" height="40" rx="12" fill="' . $I . '"/><circle cx="132" cy="34" r="9" fill="#fff"/><rect x="148" y="26" width="52" height="7" rx="3.5" fill="#fff"/><rect x="148" y="37" width="34" height="5" rx="2.5" fill="#fff" opacity=".6"/></g>'
        . '<g filter="url(#sh)"><rect x="28" y="88" width="84" height="56" rx="12" fill="' . $W . '"/><circle cx="50" cy="108" r="9" fill="' . $O . '"/><rect x="64" y="102" width="38" height="6" rx="3" fill="' . $L2 . '"/><rect x="40" y="124" width="60" height="6" rx="3" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><rect x="118" y="88" width="84" height="56" rx="12" fill="' . $W . '"/><circle cx="140" cy="108" r="9" fill="' . $I . '"/><rect x="154" y="102" width="38" height="6" rx="3" fill="' . $L2 . '"/><rect x="130" y="124" width="60" height="6" rx="3" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><rect x="208" y="88" width="84" height="56" rx="12" fill="' . $W . '"/><circle cx="230" cy="108" r="9" fill="' . $O . '"/><rect x="244" y="102" width="38" height="6" rx="3" fill="' . $L2 . '"/><rect x="220" y="124" width="60" height="6" rx="3" fill="' . $L . '"/></g>';

    // المستخدمون والصلاحيات
    $s['users'] =
        '<g filter="url(#sh)"><path d="M130 18l70 24v40c0 38-28 60-70 76-42-16-70-38-70-76V42z" fill="' . $W . '"/><path d="M130 30l56 19v33c0 30-22 48-56 62-34-14-56-32-56-62V49z" fill="' . $I . '"/></g>'
        . '<circle cx="130" cy="68" r="15" fill="#fff"/><path d="M104 114c0-14 11-24 26-24s26 10 26 24z" fill="#fff"/>'
        . '<g filter="url(#sh)"><rect x="196" y="82" width="90" height="46" rx="12" fill="' . $O . '"/><circle cx="222" cy="105" r="10" fill="#fff"/><circle cx="222" cy="105" r="4" fill="' . $O . '"/><rect x="240" y="98" width="36" height="6" rx="3" fill="#fff"/><rect x="252" y="110" width="8" height="12" rx="2" fill="#fff"/><rect x="266" y="110" width="8" height="9" rx="2" fill="#fff"/></g>';

    // سجل العمليات
    $s['log'] =
        '<path d="M92 24v118" stroke="' . $L2 . '" stroke-width="4" stroke-linecap="round"/>'
        . '<g filter="url(#sh)"><circle cx="92" cy="38" r="9" fill="' . $O . '"/><rect x="112" y="22" width="130" height="32" rx="10" fill="' . $W . '"/><rect x="124" y="32" width="64" height="6" rx="3" fill="' . $L2 . '"/><rect x="124" y="42" width="90" height="5" rx="2.5" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><circle cx="92" cy="86" r="9" fill="' . $I . '"/><rect x="112" y="70" width="130" height="32" rx="10" fill="' . $W . '"/><rect x="124" y="80" width="54" height="6" rx="3" fill="' . $L2 . '"/><rect x="124" y="90" width="76" height="5" rx="2.5" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><circle cx="92" cy="134" r="9" fill="' . $O . '"/><rect x="112" y="118" width="100" height="32" rx="10" fill="' . $W . '"/><rect x="124" y="128" width="48" height="6" rx="3" fill="' . $L2 . '"/><rect x="124" y="138" width="64" height="5" rx="2.5" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><circle cx="246" cy="96" r="32" fill="' . $L . '" stroke="' . $O . '" stroke-width="9"/><path d="M270 120l24 24" stroke="' . $O . '" stroke-width="11" stroke-linecap="round"/><path d="M233 96l9 9 16-18" fill="none" stroke="' . $I3 . '" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/></g>';

    // البريد
    $s['mail'] =
        '<g filter="url(#sh)"><rect x="82" y="22" width="130" height="86" rx="10" fill="' . $L . '" transform="rotate(-6 147 65)"/><rect x="96" y="34" width="60" height="7" rx="3.5" fill="' . $L2 . '" transform="rotate(-6 147 65)"/><rect x="96" y="48" width="96" height="6" rx="3" fill="' . $L2 . '" transform="rotate(-6 147 65)"/></g>'
        . '<g filter="url(#sh)"><rect x="60" y="62" width="180" height="90" rx="14" fill="' . $W . '"/><path d="M66 70l84 56 84-56" fill="none" stroke="' . $I . '" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/><path d="M66 146l62-46M234 146l-62-46" stroke="' . $L2 . '" stroke-width="4" stroke-linecap="round"/></g>'
        . '<g filter="url(#sh)"><circle cx="248" cy="48" r="26" fill="' . $O . '"/><path d="M248 32c-9 0-14 7-14 15v7l-4 6h36l-4-6v-7c0-8-5-15-14-15z" fill="#fff"/><circle cx="248" cy="68" r="4.5" fill="#fff"/><circle cx="262" cy="34" r="8" fill="' . $I3 . '"/></g>';

    // قاعدة البيانات
    $s['db'] =
        '<ellipse cx="130" cy="150" rx="86" ry="8" fill="#0E0A30" opacity=".25"/>'
        . '<g filter="url(#sh)"><path d="M62 38v90c0 12 31 20 68 20s68-8 68-20V38z" fill="' . $I . '"/><ellipse cx="130" cy="38" rx="68" ry="20" fill="' . $L . '"/>'
        . '<path d="M62 70c0 12 31 20 68 20s68-8 68-20M62 100c0 12 31 20 68 20s68-8 68-20" fill="none" stroke="#fff" stroke-opacity=".5" stroke-width="4"/>'
        . '<circle cx="84" cy="70" r="4" fill="' . $O . '"/><circle cx="84" cy="100" r="4" fill="' . $O . '"/><circle cx="84" cy="128" r="4" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><path d="M252 112h-60a22 22 0 0 1-2-44 28 28 0 0 1 54-6 24 24 0 0 1 8 50z" fill="' . $W . '"/><circle cx="224" cy="92" r="20" fill="' . $O . '"/><path d="M224 102V82m-9 9l9-9 9 9" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></g>';

    // المساعد
    $s['chat'] =
        '<g filter="url(#sh)"><rect x="46" y="22" width="150" height="66" rx="18" fill="' . $W . '"/><path d="M78 88l-12 26 36-26z" fill="' . $W . '"/><rect x="64" y="40" width="96" height="8" rx="4" fill="' . $L2 . '"/><rect x="64" y="58" width="62" height="8" rx="4" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><rect x="132" y="84" width="140" height="58" rx="18" fill="' . $O . '"/><path d="M244 142l14 18v-18z" fill="' . $O . '"/><circle cx="170" cy="113" r="6" fill="#fff"/><circle cx="192" cy="113" r="6" fill="#fff"/><circle cx="214" cy="113" r="6" fill="#fff"/></g>'
        . '<g fill="' . $L . '"><path d="M262 24l5 13 13 5-13 5-5 13-5-13-13-5 13-5z"/><path d="M232 46l3 7 7 3-7 3-3 7-3-7-7-3 7-3z" opacity=".7"/></g>';

    // حسابي
    $s['profile'] =
        '<g filter="url(#sh)"><rect x="40" y="34" width="170" height="112" rx="16" fill="' . $W . '"/><rect x="40" y="34" width="170" height="26" rx="16" fill="' . $I . '"/><rect x="40" y="48" width="170" height="12" fill="' . $I . '"/>'
        . '<circle cx="86" cy="94" r="20" fill="' . $O . '"/><path d="M58 142c0-17 12-28 28-28s28 11 28 28z" fill="' . $O . '"/>'
        . '<rect x="124" y="82" width="68" height="8" rx="4" fill="' . $L2 . '"/><rect x="124" y="98" width="52" height="7" rx="3.5" fill="' . $L . '"/><rect x="124" y="113" width="62" height="7" rx="3.5" fill="' . $L . '"/></g>'
        . '<g filter="url(#sh)"><path d="M250 22l40 14v30c0 26-17 42-40 51-23-9-40-25-40-51V36z" fill="' . $O . '"/><path d="M232 68l14 14 24-27" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/></g>';
    return $s;
}

// الصفحة => [الرسمة، اسم القسم، جملة توضّح الوظيفة]
function pageArtMap() {
    return [
        'inventory.php'     => ['warehouse', 'قسم المخازن',        'متابعة الكميات وحركة الاستلام والصرف وتنبيهات النقص.'],
        'items.php'         => ['warehouse', 'قسم المخازن',        'تعريف الأصناف وأسعارها وحدود إعادة الطلب.'],
        'voucher_list.php'  => ['finance',   'القسم المالي',       'سندات الصرف وطباعتها.'],
        'accounting.php'    => ['ledger',    'القسم المالي',       'حركات الحساب والأرصدة بشكل محاسبي.'],
        'treasury.php'      => ['vault',     'القسم المالي',       'رصيد الخزينة وحركات الإيداع والصرف.'],
        'custody.php'       => ['wallet',    'العُهد المالية',     'طلب العُهد وصرفها وتسويتها وإقفالها.'],
        'replenishments.php' => ['wallet', 'العُهد المالية', 'طلب مبلغ إضافي على عُهدة قائمة ومتابعته.'],
        'custody_view.php'  => ['wallet',    'العُهد المالية',     'تفاصيل العُهدة ومصروفاتها وحالتها.'],
        'expenses.php'      => ['receipt',   'المصروفات',          'تسجيل مصروفاتك وإرفاق الفواتير ومتابعة اعتمادها.'],
        'budgets.php'       => ['chart',     'الميزانيات',         'ميزانية شهرية لكل قسم وتنبيه عند الاقتراب منها.'],
        'reports.php'       => ['chart',     'التقارير',           'تقارير العُهد والمصروفات مع التصدير.'],
        'stock_report.php'  => ['chart',     'التقارير',           'حركة المخزون: الوارد والصرف مع التصدير.'],
        'approvals.php'     => ['approve',   'الاعتمادات',         'الطلبات المنتظرة قرارك.'],
        'employees.php'     => ['people',    'شؤون الموظفين',      'بيانات الموظفين وأقسامهم.'],
        'departments.php'   => ['org',       'الإدارة',            'هيكل الأقسام وميزانياتها.'],
        'users.php'         => ['users',     'الإدارة',            'حسابات الدخول والصلاحيات.'],
        'logs.php'          => ['log',       'الرقابة',            'سجل ما تم في المنظومة ومن قام به.'],
        'login_history.php' => ['log',       'الرقابة',            'من دخل إلى المنظومة ومتى ومن أي جهاز.'],
        'inbox.php'         => ['mail',      'البريد والإشعارات',  'رسائل البريد التي تصل إلى بريد الشركة.'],
        'outbox.php'        => ['mail',      'البريد والإشعارات',  'رسائل البريد التي أرسلتها المنظومة وحالتها.'],
        'contact.php'       => ['mail',      'البريد والإشعارات',  'إعدادات إشعارات البريد الإلكتروني.'],
        'notifications.php' => ['mail',      'البريد والإشعارات',  'كل التنبيهات الموجهة إليك.'],
        'backup.php'        => ['db',        'النظام',             'حفظ نسخة من قاعدة البيانات واسترجاعها.'],
        'ai_assistant.php'  => ['chat',      'المساعد الإرشادي',   'أسئلة جاهزة لدورك تشرح كل ما في المنظومة.'],
        'profile.php'       => ['profile',   'حسابي',              'بياناتك وكلمة المرور والرمز السري.'],
    ];
}

function pageArtBanner($script) {
    $map = pageArtMap();
    if (!isset($map[$script])) { return ''; }
    list($key, $tag, $line) = $map[$script];
    // ترجمة شريط المساعد عند اختيار الإنجليزية
    if ($script === 'ai_assistant.php' && (($_GET['lang'] ?? $_SESSION['lang'] ?? 'ar') === 'en')) {
        $tag = 'Guidance Assistant';
        $line = 'Ready-made questions for your role explaining everything in the system.';
    }
    $svgs = pageArtSvgs();
    $esc = function ($t) { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); };
    $defs = '<defs><filter id="sh" x="-20%" y="-20%" width="140%" height="160%"><feDropShadow dx="0" dy="5" stdDeviation="4" flood-color="#0E0A30" flood-opacity=".38"/></filter>'
        . '<linearGradient id="gI" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#7A6EEA"/><stop offset="1" stop-color="#4B3FB8"/></linearGradient></defs>';
    return '<div class="pa-banner no-print" aria-hidden="true"><div class="pa-text"><span class="pa-tag">' . $esc($tag) . '</span><p>' . $esc($line) . '</p></div>'
        . '<svg class="pa-svg" viewBox="0 0 320 170" role="presentation">' . $defs
        . '<circle cx="160" cy="88" r="78" fill="#fff" opacity=".07"/><circle cx="160" cy="88" r="56" fill="#fff" opacity=".06"/>'
        . '<g fill="#fff" opacity=".35"><circle cx="20" cy="30" r="3"/><circle cx="300" cy="150" r="4"/><circle cx="304" cy="26" r="2.5"/><circle cx="14" cy="140" r="2.5"/></g><g fill="#F2813F"><circle cx="40" cy="14" r="4"/><circle cx="300" cy="100" r="3"/></g>'
        . '<g class="jy-art-motion">' . ($svgs[$key] ?? '') . '</g></svg><span class="jy-banner-glow" aria-hidden="true"></span></div>';
}
