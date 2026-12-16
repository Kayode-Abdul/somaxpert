<?php

namespace App\Http\Controllers;

use App\Support\DesktopRuntime;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class MaintenanceController extends Controller
{
    /**
     * Authorize shared-host maintenance routes using MAINTENANCE_TOKEN from .env.
     * Returns 404 (never 401/403) when unset, too short, or mismatched so the
     * endpoints are not discoverable by scanners.
     */
    protected function authorizeMaintenance(Request $request): void
    {
        if (DesktopRuntime::isDesktop()) {
            abort(404);
        }

        $expected = trim((string) (config('services.maintenance_token') ?: getenv('MAINTENANCE_TOKEN') ?: ''));
        if (strlen($expected) < 16) {
            abort(404);
        }

        $provided = (string) ($request->header('X-Maintenance-Token') ?: $request->query('token', ''));
        if ($provided === '' || !hash_equals($expected, $provided)) {
            abort(404);
        }
    }

    public function migrate(Request $request): Response
    {
        $this->authorizeMaintenance($request);

        Log::info('Maintenance route /__migrate invoked', ['ip' => $request->ip()]);

        $exitCode = Artisan::call('migrate', [
            '--force' => true,
            '--no-interaction' => true,
        ]);

        $output = trim(Artisan::output());

        return $this->respond($request, [
            'status' => $exitCode === 0 ? 'ok' : 'error',
            'exit_code' => $exitCode,
            'output' => $output,
        ], $exitCode === 0 ? 200 : 500);
    }

    public function clearCache(Request $request): Response
    {
        $this->authorizeMaintenance($request);

        Log::info('Maintenance route /__clear-cache invoked', ['ip' => $request->ip()]);

        $results = [];
        foreach (['optimize:clear'] as $command) {
            $code = Artisan::call($command);
            $results[$command] = [
                'exit_code' => $code,
                'output' => trim(Artisan::output()),
            ];
        }

        if ($request->boolean('recache')) {
            foreach (['config:cache', 'route:cache', 'view:cache'] as $command) {
                $code = Artisan::call($command);
                $results[$command] = [
                    'exit_code' => $code,
                    'output' => trim(Artisan::output()),
                ];
            }
        }

        $failed = collect($results)->contains(fn ($r) => $r['exit_code'] !== 0);

        return $this->respond($request, [
            'status' => $failed ? 'error' : 'ok',
            'results' => $results,
        ], $failed ? 500 : 200);
    }

    protected function respond(Request $request, array $payload, int $status): Response
    {
        $body = $request->wantsJson()
            ? json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            : $this->formatPlainText($payload);

        return response((string) $body, $status)
            ->header('Content-Type', $request->wantsJson() ? 'application/json; charset=UTF-8' : 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    protected function formatPlainText(array $payload): string
    {
        $lines = ['status: ' . ($payload['status'] ?? 'unknown')];

        if (isset($payload['output'])) {
            $lines[] = $payload['output'];
        }

        if (isset($payload['results']) && is_array($payload['results'])) {
            foreach ($payload['results'] as $cmd => $info) {
                $lines[] = "=== {$cmd} (exit {$info['exit_code']}) ===";
                if (!empty($info['output'])) {
                    $lines[] = $info['output'];
                }
            }
        }

        return implode("\n", $lines) . "\n";
    }
}

