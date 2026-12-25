<?php

namespace App\Providers;

use App\Devices\BridgeDriver;
use App\Devices\DemoDriver;
use App\Devices\DriverRegistry;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DriverRegistry::class, fn ($app) => new DriverRegistry([
            'zk' => new BridgeDriver('zk', 'ZKTeco / tương thích'),
            'fpclock' => new BridgeDriver('fpclock', 'FP_CLOCK'),
            ...($app->environment('local', 'testing') ? ['demo' => new DemoDriver] : []),
        ]));
    }
}
