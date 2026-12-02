<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class TagorePerformance
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);
        $traceRequest = app()->environment('testing')
            && ($request->is('tagore/operations*') || $request->is('tagore/api/dashboard*'));

        if ($traceRequest) {
            Log::info('Tagore request started', [
                'method' => $request->method(),
                'path' => $request->path(),
                'pid' => getmypid(),
            ]);
        }

        $response = $next($request);
        $elapsedMs = (hrtime(true) - $startedAt) / 1_000_000;

        if ($traceRequest) {
            Log::info('Tagore request completed', [
                'method' => $request->method(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'elapsed_ms' => round($elapsedMs, 2),
                'pid' => getmypid(),
            ]);
        }
        $thresholdMs = (int) config('tagore.performance.slow_request_ms', 1500);

        // Keep production logging opt-in, but always record slow requests in the
        // disposable browser-acceptance environment so stalled routes are diagnosable.
        if ($elapsedMs >= $thresholdMs
            && (config('tagore.performance.log_slow_requests') || app()->environment('testing'))) {
            Log::warning('Slow Tagore request', [
                'method' => $request->method(),
                'route' => optional($request->route())->getName(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'elapsed_ms' => round($elapsedMs, 2),
                'memory_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
            ]);
        }

        return $response;
    }
}
