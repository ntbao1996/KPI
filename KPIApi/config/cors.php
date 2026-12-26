<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT'],
    // Địa chỉ mở KPIWeb. Trang khác không gọi được API từ trình duyệt.
    'allowed_origins' => array_map(trim(...), explode(',', env('WEB_ORIGINS') ?: 'http://127.0.0.1:8080,http://localhost:8080')),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type', 'X-Requested-With'],
    'exposed_headers' => [],
    'max_age' => 600,
    // Để trình duyệt gửi cookie đăng nhập. Không được đặt allowed_origins là '*'.
    'supports_credentials' => true,
];
