<?php

return [
    // Chu kỳ tự tải (1-59 phút), 0 là tắt.
    'sync_interval' => (int) env('ATTENDANCE_SYNC_INTERVAL', 15),

    // Chương trình 32-bit gọi SDK của hãng, mã nguồn ở ../src/ChamCong.DeviceBridge.
    'bridge_path' => env('ATTENDANCE_BRIDGE_PATH') ?: base_path('bin/ChamCong.DeviceBridge.exe'),
    'test_timeout' => (int) env('ATTENDANCE_TEST_TIMEOUT', 30),
    'read_timeout' => (int) env('ATTENDANCE_READ_TIMEOUT', 300),

    // File nguồn cho lệnh hr:import.
    'hr_sql' => env('ATTENDANCE_HR_SQL') ?: base_path('../../Dữ liệu phân tích/quan_ly_nhan_su.sql'),
    'hr_codes' => env('ATTENDANCE_HR_CODES') ?: base_path('../../Dữ liệu phân tích/Bang_doi_chieu_ma_cham_cong.csv'),
];
