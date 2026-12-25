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
    'array' => ':Attribute không hợp lệ.',
    'regex' => ':Attribute chỉ gồm chữ, số, gạch nối và gạch dưới.',
    'not_in' => ':Attribute không hợp lệ.',
    'date_format' => ':Attribute không đúng định dạng.',
    'after_or_equal' => ':Attribute không được trước :date.',
    'uploaded' => 'Tải :attribute lên không thành công, có thể file quá lớn.',
    'attributes' => [
        'name' => 'tên', 'code' => 'mã chấm công', 'nickname' => 'tên gọi', 'position' => 'chức vụ', 'department_id' => 'khoa/phòng',
        'work_group_id' => 'nhóm', 'evaluator_id' => 'người chấm ABC', 'punches_per_day' => 'số lượt chấm', 'hired_on' => 'ngày vào làm',
        'left_on' => 'ngày làm cuối cùng', 'note' => 'ghi chú', 'starts_on' => 'ngày áp dụng', 'copy_from' => 'đợt lịch nguồn',
        's' => 'lịch', 's.*.from' => 'giờ vào', 's.*.to' => 'giờ ra', 'groups.*' => 'số lượt chấm', 'departments.*' => 'số lượt chấm',
        'driver' => 'loại máy', 'host' => 'địa chỉ máy', 'port' => 'cổng',
        'machine_number' => 'số máy', 'comm_password' => 'mật khẩu kết nối', 'device_id' => 'máy chấm công', 'file' => 'file',
    ],
];
