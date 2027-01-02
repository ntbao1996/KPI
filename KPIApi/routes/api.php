<?php

use App\Http\Controllers\AnhXaController;
use App\Http\Controllers\BangCongController;
use App\Http\Controllers\BangCongThangController;
use App\Http\Controllers\ChamBuController;
use App\Http\Controllers\ChotThangController;
use App\Http\Controllers\CongCuaToiController;
use App\Http\Controllers\DangNhapController;
use App\Http\Controllers\DonTuController;
use App\Http\Controllers\DonViController;
use App\Http\Controllers\FileLichTrucController;
use App\Http\Controllers\KetNoiApiController;
use App\Http\Controllers\KetQuaCongController;
use App\Http\Controllers\KhoaPhongController;
use App\Http\Controllers\KhoaPhongNgoaiController;
use App\Http\Controllers\KyHieuController;
use App\Http\Controllers\LichLamViecController;
use App\Http\Controllers\LichThucTeController;
use App\Http\Controllers\LichTrucController;
use App\Http\Controllers\LuotChamController;
use App\Http\Controllers\MaChamCongController;
use App\Http\Controllers\MayChamCongController;
use App\Http\Controllers\MocTreController;
use App\Http\Controllers\NgoaiLeController;
use App\Http\Controllers\NhanVienController;
use App\Http\Controllers\NhapLichCoDinhController;
use App\Http\Controllers\PhanHoiController;
use App\Http\Controllers\TaiKhoanController;
use App\Http\Middleware\BatBuocAjax;
use App\Http\Middleware\ChiMayChu;
use App\Http\Middleware\DaDangNhap;
use App\Http\Middleware\GhiThaoTac;
use App\Http\Middleware\TieuDeBaoMat;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

// ChiMayChu còn giữ đến khi web có HTTPS. Đường dẫn mới phải nằm trong một nhóm DaDangNhap.
Route::middleware([TieuDeBaoMat::class, ChiMayChu::class, BatBuocAjax::class, EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, GhiThaoTac::class])->group(function () {
    Route::post('/auth/login', [DangNhapController::class, 'login']);

    Route::middleware(DaDangNhap::class.':self')->group(function () {
        Route::get('/auth/me', [DangNhapController::class, 'me']);
        Route::post('/auth/logout', [DangNhapController::class, 'logout']);
        Route::put('/auth/password', [DangNhapController::class, 'changePassword']);
    });

    // Chỉ trả người mà tài khoản được xem (PhamViXem).
    Route::middleware(DaDangNhap::class.':employee')->group(function () {
        Route::get('/timesheets', [BangCongController::class, 'index']);
        Route::get('/timesheets/late-rule', [MocTreController::class, 'show'])->defaults('kind', 'late');
        Route::get('/timesheets/early-rule', [MocTreController::class, 'show'])->defaults('kind', 'early');
        Route::get('/timesheets/monthly', [BangCongThangController::class, 'index']);
        Route::get('/timesheets/monthly/{employee}', [BangCongThangController::class, 'show']);

        Route::get('/timesheets/result', [KetQuaCongController::class, 'show']);
        Route::get('/timesheets/marks', [KyHieuController::class, 'show']);
        Route::get('/timesheets/mine', CongCuaToiController::class);
        // Ai xử lý được cho ai nằm ở PhanHoiService.
        Route::get('/timesheets/notices', [PhanHoiController::class, 'index']);
        Route::get('/timesheets/notices/count', [PhanHoiController::class, 'count']);
        Route::get('/timesheets/notices/between', [PhanHoiController::class, 'between']);
        Route::post('/timesheets/notices/seen', [PhanHoiController::class, 'seen']);
        Route::post('/timesheets/notices/reply', [PhanHoiController::class, 'reply']);
        Route::post('/timesheets/notices/withdraw', [PhanHoiController::class, 'withdraw']);
        Route::post('/timesheets/notices/decide', [PhanHoiController::class, 'decide']);

        // Quyền theo từng đơn nằm ở DuyetDonService.
        Route::get('/requests', [DonTuController::class, 'index']);
        Route::get('/requests/options', [DonTuController::class, 'options']);
        Route::get('/requests/{entry}', [DonTuController::class, 'show']);
        Route::post('/requests', [DonTuController::class, 'store']);
        Route::post('/requests/{entry}/decide', [DonTuController::class, 'decide']);
    });

    // Mỗi đường dẫn dưới đây cần đúng một quyền trong DanhMucQuyen.
    $need = fn (string $permission, Closure $routes) => Route::middleware(DaDangNhap::class.":{$permission}")->group($routes);

    $need('timesheets.view', function () {
        Route::get('/closings/{month}/check', [ChotThangController::class, 'check']);
    });
    $need('timesheets.export', function () {
        Route::get('/closings/{month}/export', [ChotThangController::class, 'export']);
        Route::get('/timesheets/result/export', [KetQuaCongController::class, 'export']);
    });
    $need('timesheets.close', function () {
        Route::post('/closings/{month}', [ChotThangController::class, 'store']);
    });
    $need('timesheets.rules', function () {
        Route::put('/timesheets/late-rule', [MocTreController::class, 'update'])->defaults('kind', 'late');
        Route::put('/timesheets/early-rule', [MocTreController::class, 'update'])->defaults('kind', 'early');
    });
    $need('timesheets.marks', function () {
        Route::put('/timesheets/marks', [KyHieuController::class, 'update']);
    });
    $need('timesheets.reopen', function () {
        Route::post('/closings/{month}/reopen', [ChotThangController::class, 'reopen']);
    });

    $need('punches.view', function () {
        Route::get('/punches', [LuotChamController::class, 'index']);
    });
    $need('punches.export', function () {
        Route::get('/punches/export', [LuotChamController::class, 'export']);
    });
    $need('punches.correct', function () {
        Route::get('/punches/people', [ChamBuController::class, 'people']);
        Route::post('/punches/corrections', [ChamBuController::class, 'store']);
        Route::post('/punches/corrections/{correction}/cancel', [ChamBuController::class, 'cancel']);
    });
    $need('punches.sync', function () {
        Route::post('/punches/sync', [ChamBuController::class, 'sync']);
    });

    $need('employees.view', function () {
        Route::get('/employees', [NhanVienController::class, 'index']);
    });
    $need('employees.import', function () {
        Route::get('/employees/template', [NhanVienController::class, 'template']);
        Route::post('/employees/import', [NhanVienController::class, 'import']);
        Route::post('/employees/fetch', [NhanVienController::class, 'fetch']);
    });
    $need('employees.device', function () {
        Route::get('/employees/device-codes', [MaChamCongController::class, 'index']);
        Route::get('/employees/device-codes/{device}', [MaChamCongController::class, 'show']);
        Route::post('/employees/device-codes/{device}', [MaChamCongController::class, 'store']);
    });
    $need('employees.delete', function () {
        Route::post('/employees/delete', [NhanVienController::class, 'destroyMany']);
        Route::post('/employees/{employee}/delete', [NhanVienController::class, 'destroy']);
    });
    $need('employees.edit', function () {
        Route::get('/employees/create', [NhanVienController::class, 'create']);
        Route::post('/employees', [NhanVienController::class, 'store']);
        Route::get('/employees/{employee}', [NhanVienController::class, 'show']);
        Route::put('/employees/{employee}', [NhanVienController::class, 'update']);
        // Hai việc ở trang Ghép mã nhưng thêm hoặc sửa thông tin nhân viên.
        Route::post('/employee-links/add', [AnhXaController::class, 'add']);
        Route::post('/employee-links/{account}/apply', [AnhXaController::class, 'apply']);
    });
    $need('employees.link', function () {
        Route::get('/employee-links', [AnhXaController::class, 'index']);
        Route::post('/employee-links', [AnhXaController::class, 'link']);
        Route::get('/employee-links/template', [AnhXaController::class, 'template']);
        Route::post('/employee-links/import', [AnhXaController::class, 'import']);
        Route::post('/employee-links/ignore', [AnhXaController::class, 'ignore']);
        Route::post('/employee-links/people/delete', [AnhXaController::class, 'deletePeople']);
        Route::post('/employee-links/{account}/delete', [AnhXaController::class, 'unlink']);
    });

    $need('departments.view', function () {
        Route::get('/departments', [KhoaPhongController::class, 'index']);
    });
    $need('departments.edit', function () {
        Route::post('/departments', [KhoaPhongController::class, 'store']);
        Route::put('/departments/{id}', [KhoaPhongController::class, 'update'])->whereNumber('id');
    });
    $need('departments.delete', function () {
        Route::post('/departments/delete', [KhoaPhongController::class, 'destroyMany']);
    });
    $need('departments.link', function () {
        Route::get('/external-departments', [KhoaPhongNgoaiController::class, 'index']);
        Route::put('/external-departments', [KhoaPhongNgoaiController::class, 'update']);
        Route::post('/external-departments/add', [KhoaPhongNgoaiController::class, 'add']);
        Route::post('/external-departments/import', [KhoaPhongNgoaiController::class, 'import']);
        Route::post('/external-departments/fetch', [KhoaPhongNgoaiController::class, 'fetch']);
    });
    $need('units.view', function () {
        Route::get('/units', [DonViController::class, 'index']);
    });
    $need('units.edit', function () {
        Route::post('/units', [DonViController::class, 'store']);
        Route::put('/units/{id}', [DonViController::class, 'update'])->whereNumber('id');
    });
    $need('units.delete', function () {
        Route::post('/units/delete', [DonViController::class, 'destroyMany']);
    });

    // Đứng trước /schedules/{period}/{employee} để không bị hiểu thành mã nhân viên.
    $need('schedules.edit', function () {
        Route::get('/schedules/{period}/template', [NhapLichCoDinhController::class, 'template']);
        Route::post('/schedules/import/preview', [NhapLichCoDinhController::class, 'preview']);
        Route::post('/schedules/{period}/import', [NhapLichCoDinhController::class, 'import']);
    });
    $need('schedules.view', function () {
        Route::get('/schedules', [LichLamViecController::class, 'index']);
        Route::get('/schedules/{period}/{employee}', [LichLamViecController::class, 'show']);
        Route::get('/actual-schedules', [LichThucTeController::class, 'index']);
        Route::get('/actual-schedules/export', [LichThucTeController::class, 'export']);
    });
    $need('schedules.edit', function () {
        Route::post('/schedules', [LichLamViecController::class, 'store']);
        Route::put('/schedules/{period}/{employee}', [LichLamViecController::class, 'update']);
        Route::put('/actual-schedules/{employee}/{date}', [LichThucTeController::class, 'update']);
        Route::post('/actual-weeks/{date}/finalize', [LichThucTeController::class, 'finalize']);
    });
    $need('schedules.override', function () {
        Route::post('/actual-schedules/{employee}/{date}/override', [LichThucTeController::class, 'override']);
    });
    $need('calendar.view', function () {
        Route::get('/calendar', [LichTrucController::class, 'index']);
        Route::get('/duties/export', [FileLichTrucController::class, 'export']);
    });
    $need('calendar.edit', function () {
        Route::put('/calendar/{date}', [LichTrucController::class, 'updateDay']);
        Route::put('/surgery-weekdays', [LichTrucController::class, 'updateSurgeryWeekdays']);
        Route::post('/duties', [LichTrucController::class, 'storeDuty']);
        Route::get('/duties/plan', [LichTrucController::class, 'plan']);
        Route::put('/duties/groups', [LichTrucController::class, 'updateGroups']);
        Route::post('/duties/month', [LichTrucController::class, 'createMonth']);
        Route::post('/duties/import/preview', [FileLichTrucController::class, 'preview']);
        Route::post('/duties/import', [FileLichTrucController::class, 'import']);
    });
    $need('calendar.delete', function () {
        Route::post('/duties/{duty}/delete', [LichTrucController::class, 'destroyDuty']);
    });
    $need('exemptions.view', function () {
        Route::get('/exemptions', [NgoaiLeController::class, 'index']);
    });
    $need('exemptions.edit', function () {
        Route::post('/exemptions', [NgoaiLeController::class, 'store']);
        Route::put('/exemptions/{exemption}', [NgoaiLeController::class, 'update']);
    });
    $need('exemptions.delete', function () {
        Route::post('/exemptions/{exemption}/delete', [NgoaiLeController::class, 'destroy']);
    });

    $need('devices.view', function () {
        Route::get('/devices', [MayChamCongController::class, 'index']);
    });
    $need('devices.edit', function () {
        Route::post('/devices', [MayChamCongController::class, 'store']);
        Route::put('/devices/{device}', [MayChamCongController::class, 'update']);
    });
    $need('devices.delete', function () {
        Route::post('/devices/{device}/delete', [MayChamCongController::class, 'destroy']);
    });
    $need('devices.sync', function () {
        Route::post('/devices/import', [MayChamCongController::class, 'import']);
        Route::post('/devices/{device}/test', [MayChamCongController::class, 'test']);
        Route::post('/devices/{device}/sync', [MayChamCongController::class, 'sync']);
    });

    Route::middleware(DaDangNhap::class.':admin')->group(function () {
        Route::get('/api-endpoints', [KetNoiApiController::class, 'index']);
        Route::post('/api-endpoints', [KetNoiApiController::class, 'store']);
        Route::put('/api-endpoints/{endpoint}', [KetNoiApiController::class, 'update']);
        Route::post('/api-endpoints/{endpoint}/test', [KetNoiApiController::class, 'test']);
        Route::post('/api-endpoints/{endpoint}/delete', [KetNoiApiController::class, 'destroy']);

        Route::get('/accounts', [TaiKhoanController::class, 'index']);
        Route::post('/accounts', [TaiKhoanController::class, 'store']);
        Route::put('/accounts/default-password', [TaiKhoanController::class, 'setDefaultPassword']);
        Route::post('/accounts/approve', [TaiKhoanController::class, 'approve']);
        Route::put('/accounts/{account}', [TaiKhoanController::class, 'update']);
        Route::post('/accounts/{account}/password', [TaiKhoanController::class, 'resetPassword']);
    });
});
