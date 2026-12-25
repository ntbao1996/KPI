<?php

return [
    'required' => 'Chưa nhập :attribute.',
    'string' => ':Attribute không hợp lệ.',
    'integer' => ':Attribute phải là số nguyên.',
    'between' => ['numeric' => ':Attribute phải từ :min đến :max.'],
    'max' => ['string' => ':Attribute tối đa :max ký tự.', 'file' => ':Attribute tối đa :max KB.'],
    'in' => ':Attribute không hợp lệ.',
    'exists' => ':Attribute không tồn tại.',
    'file' => ':Attribute phải là một file.',
    'uploaded' => 'Tải :attribute lên không thành công, có thể file quá lớn.',
    'attributes' => [
        'name' => 'tên', 'department' => 'phòng ban', 'driver' => 'loại máy', 'host' => 'địa chỉ máy', 'port' => 'cổng',
        'machine_number' => 'số máy', 'comm_password' => 'mật khẩu kết nối', 'device_id' => 'máy chấm công', 'file' => 'file',
    ],
];
