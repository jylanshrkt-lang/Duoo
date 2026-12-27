<?php
// حقول التاريخ بصيغة DD/MM/YYYY وبأرقام إنجليزية دائمًا.
// (حقل date الأصلي في المتصفح يعرض التاريخ بلغة الجهاز، وقد يظهر بأرقام عربية.)
// الاستعمال: dpField('من تاريخ', 'from', $from); dpField('إلى تاريخ', 'to', $to); dpScript('formId', ['from','to']);

if (!function_exists('dpField')) {
    function dpField($label, $name, $value) {
        $disp = '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$value, $m)) { $disp = $m[3] . '/' . $m[2] . '/' . $m[1]; }
        $n = h($name); ?>
        <div class="field">
            <label for="<?php echo $n; ?>_display"><?php echo h($label); ?></label>
            <div class="dp-wrap">
                <input type="text" id="<?php echo $n; ?>_display" class="dp-input" placeholder="DD/MM/YYYY" maxlength="10"
                       inputmode="numeric" autocomplete="off" dir="ltr" lang="en" value="<?php echo h($disp); ?>">
                <button type="button" class="dp-btn" data-picker="<?php echo $n; ?>" aria-label="اختيار التاريخ">📅</button>
                <input type="date" id="<?php echo $n; ?>_picker" class="dp-picker" lang="en" tabindex="-1" aria-hidden="true">
                <input type="hidden" name="<?php echo $n; ?>" id="<?php echo $n; ?>" value="<?php echo h((string)$value); ?>">
            </div>
        </div>
<?php }

    function dpScript($formId, $names) { ?>
<script>
(function () {
    var names = <?php echo json_encode(array_values($names)); ?>;
    function en(v) {
        return v.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
                .replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); });
    }
    function parse(name) {
        var disp = document.getElementById(name + '_display');
        var hid = document.getElementById(name);
        var v = en(disp.value.trim());
        disp.value = v;
        if (v === '') { hid.value = ''; return true; }
        var m = v.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (!m) { alert('اكتب التاريخ بصيغة DD/MM/YYYY'); disp.focus(); return false; }
        var d = +m[1], mo = +m[2], y = +m[3];
        var t = new Date(Date.UTC(y, mo - 1, d));
        if (t.getUTCFullYear() !== y || t.getUTCMonth() !== mo - 1 || t.getUTCDate() !== d) {
            alert('التاريخ الذي أدخلته غير صحيح.'); disp.focus(); return false;
        }
        hid.value = y + '-' + String(mo).padStart(2, '0') + '-' + String(d).padStart(2, '0');
        return true;
    }
    names.forEach(function (name) {
        var disp = document.getElementById(name + '_display');
        var picker = document.getElementById(name + '_picker');
        var btn = document.querySelector('.dp-btn[data-picker="' + name + '"]');
        // كتابة سريعة: يضيف الشرطة المائلة تلقائيًا
        disp.addEventListener('input', function () {
            var d = en(disp.value).replace(/[^\d]/g, '').slice(0, 8), out = d;
            if (d.length > 4) { out = d.slice(0, 2) + '/' + d.slice(2, 4) + '/' + d.slice(4); }
            else if (d.length > 2) { out = d.slice(0, 2) + '/' + d.slice(2); }
            disp.value = out;
        });
        btn.addEventListener('click', function () {
            picker.style.pointerEvents = 'auto';
            picker.value = document.getElementById(name).value;
            try { if (picker.showPicker) { picker.showPicker(); } else { picker.focus(); picker.click(); } }
            catch (e) { picker.focus(); picker.click(); }
        });
        picker.addEventListener('change', function () {
            if (!picker.value) { return; }
            var p = picker.value.split('-');
            disp.value = p[2] + '/' + p[1] + '/' + p[0];
            document.getElementById(name).value = picker.value;
            picker.style.pointerEvents = 'none';
        });
    });
    var form = document.getElementById('<?php echo h($formId); ?>');
    if (form) {
        form.addEventListener('submit', function (e) {
            for (var i = 0; i < names.length; i++) { if (!parse(names[i])) { e.preventDefault(); return; } }
            if (names.length === 2) {
                var a = document.getElementById(names[0]).value, b = document.getElementById(names[1]).value;
                if (a && b && a > b) { e.preventDefault(); alert('تاريخ البداية يجب أن يكون قبل تاريخ النهاية.'); }
            }
        });
    }
})();
</script>
<?php }
}
