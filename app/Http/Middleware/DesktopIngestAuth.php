<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class DesktopIngestAuth
{
    public function handle(Request $request, Closure $next)
    {
        $ip = $request->ip();
        if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
            abort(403, 'Desktop ingest is localhost-only.');
        }

        $expected = (string) (config('services.desktop_ingest_token') ?: getenv('DESKTOP_INGEST_TOKEN') ?: '');
        $provided = (string) $request->header('X-Desktop-Ingest-Token', '');

        if ($expected === '' || !hash_equals($expected, $provided)) {
            abort(403, 'Invalid desktop ingest token.');
        }

        return $next($request);
    }
}
