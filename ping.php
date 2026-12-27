<?php
// يجدد الجلسة عند وجود نشاط (يستدعيه الجافاسكربت). النتيجة بلا محتوى.
require_once __DIR__ . '/session.php';
http_response_code(isset($_SESSION['user_id']) ? 204 : 401);
