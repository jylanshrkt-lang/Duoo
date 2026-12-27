<?php
// انسخ هذا الملف باسم config.local.php وعدّل القيم. (ملف config.local.php لا يُرفع ولا يُشارك)
return [
    // ===== قاعدة البيانات =====
    'host'  => 'localhost',
    'port'  => 3307,          // رقم منفذ MySQL كما يظهر في phpMyAdmin (Server: localhost:XXXX). عند جهازك 3307
    'user'  => 'root',
    'pass'  => '',            // كلمة مرور MySQL الخاصة بجهازك (لا تكتبها في أي ملف آخر)
    'name'  => 'jilan',
    'debug' => false,         // true أثناء التطوير فقط

    // ===== البريد الإلكتروني =====
    // driver: 'log' (الافتراضي: محاكاة، يُسجَّل في «سجل الرسائل» ولا يُرسَل) | 'smtp' | 'mail'
    // لتفعيل Gmail فعليًا: غيّر driver إلى 'smtp' وضع بريدك وكلمة مرور التطبيق (انظر README).
    'mail' => [
        'driver'    => 'log',
        'host'      => 'smtp.gmail.com',
        'port'      => 587,
        'secure'    => 'tls',                       // tls = STARTTLS (587) | ssl (465)
        'user'      => 'your.account@gmail.com',    // بريد Gmail الذي سيرسل
        'pass'      => 'xxxx xxxx xxxx xxxx',       // «كلمة مرور التطبيق» (16 حرفًا) وليست كلمة مرور حسابك
        'from'      => 'your.account@gmail.com',    // نفس بريد Gmail
        'from_name' => 'منظومة جيلان',
    ],

    // البريد الوارد (اختياري): تقرأ المنظومة بريد الشركة عبر IMAP للقراءة فقط وتعرضه في صفحة «البريد الوارد».
    // يلزم تفعيل IMAP في Gmail. إن لم تحدد user/pass يُستعمل نفس حساب قسم mail.
    'imap' => [
        'enabled' => false,
        // 'host' => 'imap.gmail.com', 'port' => 993, 'secure' => 'ssl',
        // 'user' => '', 'pass' => '',
    ],
];
