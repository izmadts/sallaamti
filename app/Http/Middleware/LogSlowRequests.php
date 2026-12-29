<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

// Bad Gateway, 29 Dec 2026: Cloudflare showed 502/504 bursts, but
// laravel.log had nothing, because a request that is merely slow never
// throws. Every request slower than SLOW_REQUEST_MS (default 2 s) is now
// written to the log with its page and user, so the next burst shows which
// pages hold the PHP workers.
class LogSlowRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $start = defined('LARAVEL_START') ? LARAVEL_START : $request->server('REQUEST_TIME_FLOAT');
        if (! $start) {
            return;
        }
        $ms = (int) round((microtime(true) - (float) $start) * 1000);
        if ($ms < (int) config('app.slow_request_ms', 2000)) {
            return;
        }

        rescue(fn () => Log::warning('Slow request', [
            'ms' => $ms,
            'method' => $request->method(),
            'path' => '/' . ltrim($request->path(), '/'),
            'route' => $request->route()?->getName(),
            'status' => $response->getStatusCode(),
            'user' => $request->user()?->id,
            'build' => $request->header('X-App-Build'),
        ]), null, false);
    }
}
