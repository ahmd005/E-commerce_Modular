<?php

namespace App\Http\Middleware;

use App\Support\DbUsage;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShowDbConnection
{
    public function handle(Request $request, Closure $next)
    {
        $executedReads = [];
        $executedWrites = [];

        DB::listen(function (QueryExecuted $query) use (&$executedReads, &$executedWrites) {
            $connName = $query->connectionName;
            $sql = ltrim($query->sql);

            $isRead = stripos($sql, 'select') === 0
                || stripos($sql, 'show') === 0
                || stripos($sql, 'describe') === 0
                || stripos($sql, 'explain') === 0;

            if ($isRead) {
                $executedReads[$connName] = ($executedReads[$connName] ?? 0) + 1;
            } else {
                $executedWrites[$connName] = ($executedWrites[$connName] ?? 0) + 1;
            }
        });

        $response = $next($request);

        if (! config('app.debug')) {
            return $response;
        }

        $summary = app(DbUsage::class)->summary();

        $readSources  = $this->buildSourcesList(array_keys($executedReads), $executedReads, 'read');
        $writeSources = $this->buildSourcesList(array_keys($executedWrites), $executedWrites, 'write');

        $summary['app_instance']  = env('APP_INSTANCE', config('app.name'));
        $summary['read_sources']  = $readSources;
        $summary['write_sources'] = $writeSources;

        $readLabels  = array_column($readSources, 'label');
        $writeLabels = array_column($writeSources, 'label');

        $response->headers->set('X-App-Instance', (string) $summary['app_instance']);
        $response->headers->set('X-DB-Read', implode(' | ', $readLabels) ?: '-');
        $response->headers->set('X-DB-Write', implode(' | ', $writeLabels) ?: '-');

        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);
            if (is_array($data)) {
                $data['_db'] = $summary;
                $response->setData($data);
            }
        }

        return $response;
    }

    private function buildSourcesList(array $connectionNames, array $counts, string $mode): array
    {
        $connections = config('database.connections', []);
        $list = [];

        foreach (array_unique($connectionNames) as $connName) {
            $cfg = $connections[$connName] ?? [];

            // إذا كان الاتصال يستخدم read / write (مثل اتصال mysql)
            if ($connName !== 'mysql_read' && isset($cfg[$mode]) && is_array($cfg[$mode])) {
                $branch = $cfg[$mode];
                $rawHost = $branch['host'] ?? null;
                $host = is_array($rawHost) ? ($rawHost[0] ?? null) : $rawHost;
                $port = $branch['port'] ?? ($cfg['port'] ?? null);
                $db   = $branch['database'] ?? ($cfg['database'] ?? null);
            } else {
                $rawHost = $cfg['host'] ?? null;
                $host = is_array($rawHost) ? ($rawHost[0] ?? null) : $rawHost;
                $port = $cfg['port'] ?? null;
                $db   = $cfg['database'] ?? null;
            }

            $role = match (true) {
                $connName === 'mysql_read' || $host === 'mysql_replica' => 'replica',
                $host === 'mysql' || ($connName === 'mysql' && $mode === 'write') => 'master',
                default => 'other',
            };

            $list[] = [
                'role'       => $role,
                'connection' => $connName,
                'host'       => $host,
                'port'       => $port,
                'database'   => $db,
                'queries'    => $counts[$connName] ?? 0,
                'label'      => strtoupper($role) . " ({$connName} -> {$host}:{$port}/{$db})",
            ];
        }

        return $list;
    }
}