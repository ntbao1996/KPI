<?php

use App\Http\Controllers\AnhXaController;
use App\Http\Controllers\BangCongController;
use App\Http\Controllers\BangCongThangController;
use App\Http\Controllers\ChotThangController;
use App\Http\Controllers\DangNhapController;
use App\Http\Controllers\DonTuController;
use App\Http\Controllers\DonViController;
use App\Http\Controllers\KetNoiApiController;
use App\Http\Controllers\KhoaPhongController;
use App\Http\Controllers\KhoaPhongNgoaiController;
use App\Http\Controllers\LichLamViecController;
use App\Http\Controllers\LichTrucController;
use App\Http\Controllers\LuotChamController;
use App\Http\Controllers\MayChamCongController;
use App\Http\Controllers\NgoaiLeController;
use App\Http\Controllers\NhanVienController;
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
        Route::get('/timesheets/monthly', [BangCongThangController::class, 'index']);
        Route::get('/timesheets/monthly/{employee}', [BangCongThangController::class, 'show']);

        // Quyền theo từng đơn nằm ở DuyetDonService.
        Route::get('/requests', [DonTuController::class, 'index']);
        Route::get('/requests/options', [DonTuController::class, 'options']);
        Route::get('/requests/{entry}', [DonTuController::class, 'show']);
        Route::post('/requests', [DonTuController::class, 'store']);
        Route::post('/requests/{entry}/decide', [DonTuController::class, 'decide']);
    });

    Route::middleware(DaDangNhap::class.':hr')->group(function () {
        Route::get('/closings/{month}/check', [ChotThangController::class, 'check']);
        Route::get('/closings/{month}/export', [ChotThangController::class, 'export']);
        Route::post('/closings/{month}', [ChotThangController::class, 'store']);
        Route::get('/punches', [LuotChamController::class, 'index']);
        Route::get('/punches/export', [LuotChamController::class, 'export']);
        Route::get('/employees', [NhanVienController::class, 'index']);
        Route::get('/employees/template', [NhanVienController::class, 'template']);
        Route::post('/employees/import', [NhanVienController::class, 'import']);
        Route::post('/employees/fetch', [NhanVienController::class, 'fetch']);
        Route::post('/employees/delete', [NhanVienController::class, 'destroyMany']);
        Route::get('/employees/create', [NhanVienController::class, 'create']);
        Route::post('/employees', [NhanVienController::class, 'store']);
        Route::get('/employees/{employee}', [NhanVienController::class, 'show']);
        Route::post('/employees/{employee}/delete', [NhanVienController::class, 'destroy']);
        Route::put('/employees/{employee}', [NhanVienController::class, 'update']);
        Route::get('/employee-links', [AnhXaController::class, 'index']);
        Route::post('/employee-links', [AnhXaController::class, 'link']);
        Route::get('/employee-links/template', [AnhXaController::class, 'template']);
        Route::post('/employee-links/import', [AnhXaController::class, 'import']);
        Route::post('/employee-links/add', [AnhXaController::class, 'add']);
        Route::post('/employee-links/ignore', [AnhXaController::class, 'ignore']);
        Route::post('/employee-links/people/delete', [AnhXaController::class, 'deletePeople']);
        Route::post('/employee-links/{account}/delete', [AnhXaController::class, 'unlink']);
        Route::post('/employee-links/{account}/apply', [AnhXaController::class, 'apply']);
        foreach (['/departments' => KhoaPhongController::class, '/units' => DonViController::class] as $path => $controller) {
            Route::get($path, [$controller, 'index']);
            Route::post($path, [$controller, 'store']);
            Route::post("{$path}/delete", [$controller, 'destroyMany']);
            Route::put("{$path}/{id}", [$controller, 'update'])->whereNumber('id');
        }
        Route::get('/external-departments', [KhoaPhongNgoaiController::class, 'index']);
        Route::put('/external-departments', [KhoaPhongNgoaiController::class, 'update']);
        Route::post('/external-departments/add', [KhoaPhongNgoaiController::class, 'add']);
        Route::post('/external-departments/import', [KhoaPhongNgoaiController::class, 'import']);
        Route::post('/external-departments/fetch', [KhoaPhongNgoaiController::class, 'fetch']);
        Route::get('/schedules', [LichLamViecController::class, 'index']);
        Route::post('/schedules', [LichLamViecController::class, 'store']);
        Route::get('/schedules/{period}/{employee}', [LichLamViecController::class, 'show']);
        Route::put('/schedules/{period}/{employee}', [LichLamViecController::class, 'update']);
        Route::get('/calendar', [LichTrucController::class, 'index']);
        Route::put('/calendar/{date}', [LichTrucController::class, 'updateDay']);
        Route::post('/duties', [LichTrucController::class, 'storeDuty']);
        Route::post('/duties/{duty}/delete', [LichTrucController::class, 'destroyDuty']);
        Route::get('/exemptions', [NgoaiLeController::class, 'index']);
        Route::post('/exemptions', [NgoaiLeController::class, 'store']);
        Route::put('/exemptions/{exemption}', [NgoaiLeController::class, 'update']);
        Route::post('/exemptions/{exemption}/delete', [NgoaiLeController::class, 'destroy']);
    });

    Route::middleware(DaDangNhap::class.':admin')->group(function () {
        Route::post('/closings/{month}/reopen', [ChotThangController::class, 'reopen']);
        Route::get('/devices', [MayChamCongController::class, 'index']);
        Route::post('/devices', [MayChamCongController::class, 'store']);
        Route::post('/devices/import', [MayChamCongController::class, 'import']);
        Route::put('/devices/{device}', [MayChamCongController::class, 'update']);
        Route::post('/devices/{device}/delete', [MayChamCongController::class, 'destroy']);
        Route::post('/devices/{device}/test', [MayChamCongController::class, 'test']);
        Route::post('/devices/{device}/sync', [MayChamCongController::class, 'sync']);

        Route::get('/api-endpoints', [KetNoiApiController::class, 'index']);
        Route::post('/api-endpoints', [KetNoiApiController::class, 'store']);
        Route::put('/api-endpoints/{endpoint}', [KetNoiApiController::class, 'update']);
        Route::post('/api-endpoints/{endpoint}/test', [KetNoiApiController::class, 'test']);
        Route::post('/api-endpoints/{endpoint}/delete', [KetNoiApiController::class, 'destroy']);

        Route::get('/accounts', [TaiKhoanController::class, 'index']);
        Route::post('/accounts', [TaiKhoanController::class, 'store']);
        Route::put('/accounts/{account}', [TaiKhoanController::class, 'update']);
        Route::post('/accounts/{account}/password', [TaiKhoanController::class, 'resetPassword']);
    });
});
