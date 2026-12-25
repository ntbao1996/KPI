<?php

use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\PunchController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\UnitController;
use App\Http\Middleware\LocalOnly;
use Illuminate\Support\Facades\Route;

Route::middleware(LocalOnly::class)->group(function () {
    Route::get('/', [PunchController::class, 'index'])->name('punches.index');
    Route::get('/export', [PunchController::class, 'export'])->name('punches.export');

    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');

    Route::get('/units', [UnitController::class, 'index'])->name('units.index');
    Route::put('/units', [UnitController::class, 'update'])->name('units.update');

    Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules.index');
    Route::post('/schedules', [ScheduleController::class, 'store'])->name('schedules.store');
    Route::get('/schedules/{period}/{employee}', [ScheduleController::class, 'edit'])->name('schedules.edit');
    Route::put('/schedules/{period}/{employee}', [ScheduleController::class, 'update'])->name('schedules.update');

    Route::post('/devices/import', [DeviceController::class, 'import'])->name('devices.import');
    Route::resource('devices', DeviceController::class)->only(['index', 'edit', 'store', 'update']);
    Route::post('/devices/{device}/test', [DeviceController::class, 'test'])->name('devices.test');
    Route::post('/devices/{device}/sync', [DeviceController::class, 'sync'])->name('devices.sync');
});
