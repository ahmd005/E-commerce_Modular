<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AddServedByHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $instance = env('APP_INSTANCE', gethostname() ?: 'unknown');
        $response->headers->set('X-Served-By', (string) $instance);

        return $response;
    }
}
