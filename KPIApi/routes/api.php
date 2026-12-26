<?php

use App\Http\Controllers\DonViController;
use App\Http\Controllers\LichLamViecController;
use App\Http\Controllers\LuotChamController;
use App\Http\Controllers\MayChamCongController;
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
});
