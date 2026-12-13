<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Jejak waktu proses di server untuk membuktikan request berjalan paralel. */
class TraceRequestTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (app()->environment('local', 'testing')) {
            $started = (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));
            $response->headers->set('X-Trace-Start', sprintf('%.6F', $started));
            $response->headers->set('X-Trace-End', sprintf('%.6F', microtime(true)));
        }

        return $response;
    }
}
