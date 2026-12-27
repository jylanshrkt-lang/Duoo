<?php
// ملف إعدادات خاص بجهازك. لا ترفعه ولا تشاركه (فيه كلمة مرور البريد).
return [
    // ===== قاعدة البيانات =====
    'host'  => 'localhost',
    'port'  => 3307,
    'user'  => 'root',
    'pass'  => 'root',
    'name'  => 'jilan',
    'debug' => false,

    // ===== البريد الصادر =====
    'mail' => [
        'driver'    => 'smtp',
        'host'      => 'smtp.gmail.com',
        'port'      => 587,
        'secure'    => 'tls',
        'user'      => 'jylanshrkt@gmail.com',
        'pass'      => 'mbuy uass eyec srwd',
        'from'      => 'jylanshrkt@gmail.com',
        'from_name' => 'منظومة جيلان',
    ],

    // ===== البريد الوارد =====
    'imap' => ['enabled' => true],
];