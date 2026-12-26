<?php

use App\Http\Controllers\BangCongController;
use App\Http\Controllers\BangCongThangController;
use App\Http\Controllers\DonViController;
use App\Http\Controllers\LichLamViecController;
use App\Http\Controllers\LichTrucController;
use App\Http\Controllers\LuotChamController;
use App\Http\Controllers\MayChamCongController;
use App\Http\Controllers\NgoaiLeController;
use App\Http\Controllers\NhanVienController;
use App\Http\Middleware\BatBuocAjax;
use App\Http\Middleware\ChiMayChu;
use Illuminate\Support\Facades\Route;

Route::middleware([ChiMayChu::class, BatBuocAjax::class])->group(function () {
    Route::get('/punches', [LuotChamController::class, 'index']);
    Route::get('/punches/export', [LuotChamController::class, 'export']);

    Route::get('/employees', [NhanVienController::class, 'index']);
    Route::get('/employees/{employee}', [NhanVienController::class, 'show']);
    Route::put('/employees/{employee}', [NhanVienController::class, 'update']);

    Route::get('/units', [DonViController::class, 'index']);
    Route::put('/units', [DonViController::class, 'update']);

    Route::get('/schedules', [LichLamViecController::class, 'index']);
    Route::post('/schedules', [LichLamViecController::class, 'store']);
    Route::get('/schedules/{period}/{employee}', [LichLamViecController::class, 'show']);
    Route::put('/schedules/{period}/{employee}', [LichLamViecController::class, 'update']);

    Route::get('/devices', [MayChamCongController::class, 'index']);
    Route::post('/devices', [MayChamCongController::class, 'store']);
    Route::post('/devices/import', [MayChamCongController::class, 'import']);
    Route::put('/devices/{device}', [MayChamCongController::class, 'update']);
    Route::post('/devices/{device}/test', [MayChamCongController::class, 'test']);
    Route::post('/devices/{device}/sync', [MayChamCongController::class, 'sync']);

    Route::get('/timesheets', [BangCongController::class, 'index']);
    Route::get('/timesheets/monthly', [BangCongThangController::class, 'index']);
    Route::get('/timesheets/monthly/{employee}', [BangCongThangController::class, 'show']);

    Route::get('/calendar', [LichTrucController::class, 'index']);
    Route::put('/calendar/{date}', [LichTrucController::class, 'updateDay']);
    Route::post('/duties', [LichTrucController::class, 'storeDuty']);
    Route::post('/duties/{duty}/delete', [LichTrucController::class, 'destroyDuty']);

    Route::get('/exemptions', [NgoaiLeController::class, 'index']);
    Route::post('/exemptions', [NgoaiLeController::class, 'store']);
    Route::put('/exemptions/{exemption}', [NgoaiLeController::class, 'update']);
    Route::post('/exemptions/{exemption}/delete', [NgoaiLeController::class, 'destroy']);
});
