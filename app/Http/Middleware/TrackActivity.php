<?php

namespace App\Http\Middleware;

use App\Support\LogSanitizer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. التقاط أو توليد Correlation ID وربطه بالسياق والطلب
        $correlationId = $request->header('X-Correlation-ID') ?: (string) Str::uuid();
        $instance = env('APP_INSTANCE', gethostname());

        $request->attributes->set('correlation_id', $correlationId);

        Log::withContext([
            'correlation_id' => $correlationId,
            'instance'       => $instance,
        ]);

        // 2. تسجيل وقت بداية الطلب لحساب مدة التنفيذ
        $startTime = microtime(true);

        // 3. تمرير الطلب للتنفيذ (الـ Controller / الخدمات اللاحقة)
        $response = $next($request);

        // 4. حساب الوقت المستغرق بالمللي ثانية كرقم لتسهيل الاستعلام في JSON
        $durationMs = round((microtime(true) - $startTime) * 1000, 2);
        $status = $response->getStatusCode();

        // 5. تجهيز البيانات وتنقيتها من أي حقول حساسة
        $logData = LogSanitizer::sanitize([
            'correlation_id' => $correlationId,
            'instance'       => $instance,
            'user_id'        => auth('api')->check() ? auth('api')->id() : 'Guest',
            'method'         => $request->method(),
            'url'            => $request->fullUrl(),
            'path'           => $request->path(),
            'ip'             => $request->ip(),
            'status_code'    => $status,
            'duration_ms'    => $durationMs,
        ]);

        // 6. الكتابة على قناة tracking (JSON) وكذلك القناة الافتراضية (json_stdout -> docker logs)
        $trackingLogger = Log::channel('tracking')->withContext([
            'correlation_id' => $correlationId,
            'instance'       => $instance,
        ]);

        if ($status >= 500) {
            $trackingLogger->critical('API Request Failed', $logData);
            Log::critical('API Request Failed', $logData);
        } elseif ($status >= 400) {
            $trackingLogger->warning('API Request Warning', $logData);
            Log::warning('API Request Warning', $logData);
        } else {
            $trackingLogger->info('API Request Success', $logData);
            Log::info('API Request Success', $logData);
        }

        // 7. إرجاع المعرّف في ترويسة الاستجابة لتتبّع الطلب بسهولة
        $response->headers->set('X-Correlation-ID', $correlationId);

        return $response;
    }
}