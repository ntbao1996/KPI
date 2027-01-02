<?php

return [
    // Chu kỳ tự tải (1-59 phút), 0 là tắt.
    'sync_interval' => (int) env('ATTENDANCE_SYNC_INTERVAL', 15),

    // Chương trình 32-bit gọi SDK của hãng, mã nguồn ở ../KPIDeviceBridge.
    'bridge_path' => env('ATTENDANCE_BRIDGE_PATH') ?: base_path('bin/ChamCong.DeviceBridge.exe'),
    'test_timeout' => (int) env('ATTENDANCE_TEST_TIMEOUT', 30),
    'read_timeout' => (int) env('ATTENDANCE_READ_TIMEOUT', 300),

    // Thứ Hai đầu tiên phải chốt lịch tuần. Các tuần trước tính theo lịch cố định.
    'weekly_from' => '2027-01-04',

    // Báo đi trễ, về sớm cho nhân viên từ ngày này.
    'notice_from' => '2027-01-01',

    // File nguồn cho lệnh hr:import.
    'hr_sql' => env('ATTENDANCE_HR_SQL') ?: base_path('../Dữ liệu phân tích/quan_ly_nhan_su.sql'),
    'hr_codes' => env('ATTENDANCE_HR_CODES') ?: base_path('../Dữ liệu phân tích/Bang_doi_chieu_ma_cham_cong.csv'),

    // Mốc tính công, đơn vị phút. Giờ trong ngày tính từ 00:00.
    'rules' => [
        'duty_start' => 1020, // trực từ 17:00
        'duty_minutes' => 840, // đến 07:00 hôm sau
        'match_window' => 120, // lượt chấm cách mốc quá mức này thì phải xem lại
        'repeat_minutes' => 5, // hai lượt cách nhau trong mức này là chấm lặp
        'ignored_minutes' => 3, // trễ hoặc sớm đến mức này thì bỏ qua; đổi được trên web (MocTreService)
        'light_minutes' => 5, // đến mức này là nhẹ, quá là nặng
        'continuous_minutes' => 1440, // làm liên tục từ mức này thì cảnh báo
        'break_minutes' => 180, // nghỉ giữa hai buổi đến mức này vẫn coi là liên tục
        'standard_day_minutes' => 480, // mức chuẩn mỗi ngày
        // Điểm trừ gợi ý: từ số lần này trở lên => trừ bấy nhiêu điểm.
        'penalties' => [
            'light' => [5 => 2, 6 => 3, 11 => 7],
            'heavy' => [1 => 2, 2 => 3, 3 => 7],
            'max' => 7,
        ],
    ],
];
