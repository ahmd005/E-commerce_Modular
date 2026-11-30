<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\Redis;

class PrometheusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CollectorRegistry::class, function () {
            // إنشاء محول التخزين Redis مباشرة مع تمرير الإعدادات
            $adapter = new Redis([
                'host' => env('REDIS_HOST', 'redis'), // اسم خدمة Redis في docker-compose
                'port' => (int) env('REDIS_PORT', 6379),
                'password' => env('REDIS_PASSWORD', null),
                'timeout' => 0.1,
                'read_timeout' => 10,
            ]);

            // تمرير المحول إلى CollectorRegistry
            return new CollectorRegistry($adapter);
        });
    }
}