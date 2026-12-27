        </main>
        
    </div>
</div>

<script>
    // إضافة رمز الحماية لكل نموذج POST
    (function () {
        var token = <?php echo json_encode($_SESSION['csrf'] ?? ''); ?>;
        document.querySelectorAll('form').forEach(function (f) {
            if ((f.getAttribute('method') || '').toLowerCase() !== 'post') { return; }
            if (f.querySelector('input[name="_csrf"]')) { return; }
            var i = document.createElement('input');
            i.type = 'hidden'; i.name = '_csrf'; i.value = token;
            f.appendChild(i);
        });
    })();

    // فتح وإغلاق القائمة الجانبية على الجوال
    (function () {
        var btn = document.getElementById('menuBtn');
        var scrim = document.getElementById('scrim');
        function toggle() { document.body.classList.toggle('nav-open'); }
        if (btn) { btn.addEventListener('click', toggle); }
        if (scrim) { scrim.addEventListener('click', toggle); }
    })();

    // إعادة إرسال رسائل البريد المعلّقة (لو انقطع النت وقت الإرسال) في الخلفية، وفورًا عند عودة الاتصال
    (function () {
        var busy = false;
        function retry() {
            if (busy) { return; }
            busy = true;
            fetch('retry_mail.php', {method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: '_csrf=' + encodeURIComponent(<?php echo json_encode($_SESSION['csrf'] ?? ''); ?>)})
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    // وصلت رسائل جديدة والمستخدم في صفحة البريد الوارد: نحدّث الصفحة لتظهر
                    if (j && j.inbox && j.inbox.new > 0 && /inbox\.php$/.test(location.pathname) && !document.querySelector('form:focus-within')) { location.reload(); }
                })
                .catch(function () {})
                .then(function () { busy = false; });
        }
        setTimeout(retry, 5000);
        setInterval(retry, 60000);
        window.addEventListener('online', retry);
    })();

    // قايمة الإشعارات
    (function () {
        var b = document.getElementById('bellBtn'), m = document.getElementById('bellMenu');
        if (!b || !m) { return; }
        b.addEventListener('click', function (e) {
            e.stopPropagation();
            m.hidden = !m.hidden;
            b.setAttribute('aria-expanded', String(!m.hidden));
        });
        document.addEventListener('click', function (e) { if (!m.contains(e.target)) { m.hidden = true; } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { m.hidden = true; } });
    })();

    // تحديث عدّاد الجرس تلقائيًا كل دقيقة
    (function () {
        var wrap = document.getElementById('bellBtn');
        if (!wrap) { return; }
        function upd() {
            if (document.hidden) { return; }
            fetch('bell.php', {credentials: 'same-origin', cache: 'no-store'})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (j) {
                    if (!j) { return; }
                    var bd = wrap.querySelector('.bell-badge');
                    if (j.unread > 0) {
                        if (!bd) { bd = document.createElement('span'); bd.className = 'bell-badge'; wrap.appendChild(bd); }
                        bd.textContent = j.unread > 9 ? '9+' : String(j.unread);
                    } else if (bd) { bd.remove(); }
                }).catch(function () {});
        }
        setInterval(upd, 60000);
    })();

    // الوضع الليلي
    (function () {
        var b = document.getElementById('themeBtn');
        if (!b) { return; }
        b.addEventListener('click', function () {
            var root = document.documentElement;
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('jtheme', next); } catch (e) {}
        });
    })();

    // التواريخ تبقى مرتبة (سنة-شهر-يوم ثم الساعة) حتى وسط الجمل العربية
    (function () {
        var re = /(\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}(?::\d{2})?)?)/g;
        function esc(t) { return t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
        document.querySelectorAll('.content *').forEach(function (el) {
            if (el.children.length > 0 || /^(SCRIPT|STYLE|TEXTAREA|INPUT|OPTION|SELECT)$/.test(el.tagName)) { return; }
            var t = el.textContent;
            if (re.test(t)) { re.lastIndex = 0; el.innerHTML = esc(t).replace(re, '<bdi dir="ltr">$1</bdi>'); }
            re.lastIndex = 0;
        });
    })();

    // عدّ الأرقام من الصفر
    (function () {
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
        document.querySelectorAll('.stat .num').forEach(function (el) {
            if (!/^\d+$/.test(el.textContent.trim())) { return; }
            var end = parseInt(el.textContent, 10);
            if (end === 0) { return; }
            var start = null, dur = 900;
            function step(ts) {
                if (start === null) { start = ts; }
                var p = Math.min((ts - start) / dur, 1);
                el.textContent = Math.round(end * (1 - Math.pow(1 - p, 3)));
                if (p < 1) { requestAnimationFrame(step); }
            }
            el.textContent = '0';
            requestAnimationFrame(step);
        });
    })();
    // انتهاء الجلسة بعد خمول: تنبيه قبل دقيقة ثم خروج تلقائي
    (function () {
        var limit = <?php echo (int)IDLE_LIMIT; ?> * 1000, warn = 60000;
        var last = Date.now(), lastPing = Date.now();
        var box = document.createElement('div');
        box.className = 'idle-box';
        box.style.display = 'none';
        box.innerHTML = '<b>ستنتهي الجلسة بعد <span id="idleSec">60</span> ثانية بسبب عدم النشاط</b><button type="button" class="btn" id="idleStay">البقاء داخل النظام</button>';
        document.body.appendChild(box);
        function ping() { lastPing = Date.now(); try { fetch('ping.php', {credentials: 'same-origin', cache: 'no-store'}); } catch (e) {} }
        function active() {
            last = Date.now();
            box.style.display = 'none';
            if (Date.now() - lastPing > 120000) { ping(); }
        }
        ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(function (ev) {
            document.addEventListener(ev, function () { if (box.style.display === 'none') { active(); } }, {passive: true});
        });
        document.getElementById('idleStay').addEventListener('click', function () { active(); ping(); });
        setInterval(function () {
            var left = limit - (Date.now() - last);
            if (left <= 0) { window.location.href = 'logout.php'; return; }
            if (left <= warn) {
                box.style.display = 'flex';
                document.getElementById('idleSec').textContent = Math.ceil(left / 1000);
            }
        }, 1000);
    })();
</script>
</body>
</html>
