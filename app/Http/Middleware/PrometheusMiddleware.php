<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Prometheus\CollectorRegistry;

class PrometheusMiddleware
{
    protected $registry;

    public function __construct(CollectorRegistry $registry)
    {
        $this->registry = $registry;
    }

    public function handle(Request $request, Closure $next)
    {
        // 🛑 تجاهل المسارات التي تسبب ضوضاء (Prometheus, favicon, healthchecks)
        $ignoredPaths = ['metrics', 'prometheus', 'favicon.ico', 'up', '_ignition'];
        if ($request->is(...$ignoredPaths)) {
            return $next($request);
        }

        // (اختياري) إذا كنت تريد مراقبة مسارات الـ API فقط، أزل التعليق عن السطرين التاليين:
        // if (!$request->is('api/*')) {
        //     return $next($request);
        // }

        $start = microtime(true);
        $response = $next($request);
        $duration = microtime(true) - $start;

        $instance = env('APP_INSTANCE', 'app');
        $method = $request->method();
        $status = (string) $response->getStatusCode();

        // 1. تسجيل عدد الطلبات
        $counter = $this->registry->getOrRegisterCounter(
            'app',
            'http_requests_total',
            'Total number of HTTP requests',
            ['method', 'status', 'instance']
        );
        $counter->inc([$method, $status, $instance]);

        // 2. تسجيل زمن الاستجابة
        $histogram = $this->registry->getOrRegisterHistogram(
            'app',
            'http_request_duration_seconds',
            'HTTP request duration in seconds',
            ['method', 'instance'],
            [0.1, 0.5, 1, 2, 5, 10]
        );
        $histogram->observe($duration, [$method, $instance]);

        return $response;
    }
}