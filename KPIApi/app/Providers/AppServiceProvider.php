<?php

namespace App\Providers;

use App\ThietBi\DanhSachKetNoi;
use App\ThietBi\KetNoiGia;
use App\ThietBi\KetNoiSdk;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DanhSachKetNoi::class, fn ($app) => new DanhSachKetNoi([
            'zk' => new KetNoiSdk('zk', 'ZKTeco / tương thích'),
            'fpclock' => new KetNoiSdk('fpclock', 'FP_CLOCK'),
            ...($app->environment('local', 'testing') ? ['demo' => new KetNoiGia] : []),
        ]));
    }
}
