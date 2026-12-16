<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Add common browser hardening headers to every response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // HSTS only over HTTPS so local HTTP (XAMPP / desktop) is not broken.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $this->applyContentSecurityPolicy($response);

        return $response;
    }

    protected function applyContentSecurityPolicy(Response $response): void
    {
        $mode = strtolower((string) config('security.csp.mode', 'report-only'));
        if ($mode === 'off' || $mode === 'false' || $mode === '0') {
            return;
        }

        $directives = config('security.csp.directives', []);
        if (!is_array($directives) || $directives === []) {
            return;
        }

        $policy = implode('; ', array_values(array_filter($directives)));

        $reportUri = trim((string) config('security.csp.report_uri', ''));
        if ($reportUri !== '') {
            $policy .= '; report-uri ' . $reportUri;
        }

        $header = $mode === 'enforce'
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        $response->headers->set($header, $policy);
    }
}
