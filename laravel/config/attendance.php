<?php

return [
    // Chu kỳ tự tải (1-59 phút), 0 là tắt.
    'sync_interval' => (int) env('ATTENDANCE_SYNC_INTERVAL', 15),

    // Chương trình 32-bit gọi SDK của hãng, mã nguồn ở ../src/ChamCong.DeviceBridge.
    'bridge_path' => env('ATTENDANCE_BRIDGE_PATH') ?: base_path('bin/ChamCong.DeviceBridge.exe'),
    'test_timeout' => (int) env('ATTENDANCE_TEST_TIMEOUT', 30),
    'read_timeout' => (int) env('ATTENDANCE_READ_TIMEOUT', 300),
];
