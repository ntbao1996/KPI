<?php

use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\PunchController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\UnitController;
use App\Http\Middleware\LocalOnly;
use App\Http\Middleware\RequireAjax;
use Illuminate\Support\Facades\Route;

Route::middleware([LocalOnly::class, RequireAjax::class])->group(function () {
    Route::get('/punches', [PunchController::class, 'index']);
    Route::get('/punches/export', [PunchController::class, 'export']);

    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::get('/employees/{employee}', [EmployeeController::class, 'show']);
    Route::put('/employees/{employee}', [EmployeeController::class, 'update']);

    Route::get('/units', [UnitController::class, 'index']);
    Route::put('/units', [UnitController::class, 'update']);

    Route::get('/schedules', [ScheduleController::class, 'index']);
    Route::post('/schedules', [ScheduleController::class, 'store']);
    Route::get('/schedules/{period}/{employee}', [ScheduleController::class, 'show']);
    Route::put('/schedules/{period}/{employee}', [ScheduleController::class, 'update']);

    Route::get('/devices', [DeviceController::class, 'index']);
    Route::post('/devices', [DeviceController::class, 'store']);
    Route::post('/devices/import', [DeviceController::class, 'import']);
    Route::put('/devices/{device}', [DeviceController::class, 'update']);
    Route::post('/devices/{device}/test', [DeviceController::class, 'test']);
    Route::post('/devices/{device}/sync', [DeviceController::class, 'sync']);
});
