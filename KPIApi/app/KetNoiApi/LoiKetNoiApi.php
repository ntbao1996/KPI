<?php

namespace App\KetNoiApi;

use RuntimeException;

/** Lỗi khi gọi hệ thống khác. Nội dung hiện được cho người dùng, không chứa mật khẩu hay token. */
final class LoiKetNoiApi extends RuntimeException {}
