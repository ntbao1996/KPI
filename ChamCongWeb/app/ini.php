<?php

// Địa chỉ ChamCongApi. Đổi bằng biến môi trường CHAMCONG_API_URL nếu API chạy ở cổng khác.
return ['api_url' => rtrim(getenv('CHAMCONG_API_URL') ?: 'http://127.0.0.1:8000/api', '/')];
