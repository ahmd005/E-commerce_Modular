<?php

namespace App\Providers;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Support\DbUsage::class);
        $this->app->extend(\Modules\Shared\Services\InventoryGrpcService::class, function ($service) {
    return new \Modules\Shared\Services\ObservableInventoryGrpcService($service);
});
    }

    public function boot(): void
    {
        DB::listen(function ($q) {
            if (! in_array($q->connectionName, ['mysql', 'mysql_read'])) {
                return;
            }
            if (str_contains($q->sql, 'telescope_')) {
                return;
            }

            $app     = config('database.connections.mysql.write.database') ?? config('database.connections.mysql.database');
            $replica = config('database.connections.mysql.read.database') ?? config('database.connections.mysql_read.database');

            $isRead = (bool) preg_match('/^\s*(select|show)\b/i', $q->sql);

            if ($q->connectionName === 'mysql_read') {
                $db = $replica;
            } else {
                $type = $q->readWriteType ?? ($isRead ? 'read' : 'write');
                $db   = $type === 'read' ? $replica : $app;
            }

            $usage = app(\App\Support\DbUsage::class);
            $isRead ? $usage->reads[] = $db : $usage->writes[] = $db;
        });

        Telescope::tag(function (IncomingEntry $entry) {
            if ($entry->type !== 'query') {
                return [];
            }

            $connection = $entry->content['connection'] ?? 'unknown';
            $db = config("database.connections.{$connection}.database")
                ?? config("database.connections.{$connection}.write.database")
                ?? config("database.connections.{$connection}.read.database");

            return ["db:{$db}"];
        });

        $this->registerQueueObservability();

        Broadcast::routes(['middleware' => ['auth:api']]);
        require base_path('routes/channels.php');
    }

    private function registerQueueObservability(): void
    {
        $workerInstance = env('APP_INSTANCE', gethostname() ?: 'unknown');
        $queueLogger = Log::stack([config('logging.default'), 'queue']);

        Queue::before(function (JobProcessing $event) use ($workerInstance, $queueLogger) {
            $payload = $event->job->payload();
            $command = $payload['data']['command'] ?? null;
            $correlationId = null;

            if (is_string($command)) {
                $decoded = @unserialize($command);
                if (is_object($decoded) && property_exists($decoded, 'correlationId')) {
                    $correlationId = $decoded->correlationId;
                }
            }

            $context = [
                'worker_instance' => $workerInstance,
            ];

            if ($correlationId) {
                $context['correlation_id'] = $correlationId;
                Log::withContext($context);
            }

            $queueLogger->info('rabbitmq job processing', array_merge($context, [
                'queue'    => $event->job->getQueue(),
                'job_name' => $event->job->resolveName(),
            ]));
        });

        Queue::after(function (JobProcessed $event) use ($workerInstance, $queueLogger) {
            $queueLogger->info('rabbitmq job processed', [
                'worker_instance' => $workerInstance,
                'queue'           => $event->job->getQueue(),
                'job_name'        => $event->job->resolveName(),
            ]);
        });

        Queue::failing(function (JobFailed $event) use ($workerInstance, $queueLogger) {
            $queueLogger->error('rabbitmq job failed', [
                'worker_instance' => $workerInstance,
                'queue'           => $event->job->getQueue(),
                'job_name'        => $event->job->resolveName(),
                'error'           => $event->exception->getMessage(),
            ]);
        });
    }
}