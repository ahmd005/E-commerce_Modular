<?php

namespace App\Providers;

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Support\DbUsage::class);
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

        Broadcast::routes(['middleware' => ['auth:api']]);
        require base_path('routes/channels.php');
    }
}