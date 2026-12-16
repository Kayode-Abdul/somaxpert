<?php

namespace App\Http\Controllers;

use App\Support\DesktopRuntime;
use App\Support\PublicSharePath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicSiteController extends Controller
{
    public function welcome(): InertiaResponse|RedirectResponse
    {
        $isNative = DesktopRuntime::isDesktop()
            || (defined('PHP_SAPI') && PHP_SAPI === 'cli-server');

        if ($isNative) {
            return redirect()->route('desktop-welcome');
        }

        Log::info('Welcome hit');

        return Inertia::render('Welcome', [
            'canonicalUrl' => rtrim((string) config('app.url', 'https://somaxpert.com'), '/'),
        ]);
    }

    public function sitemap(): HttpResponse
    {
        $base = rtrim((string) config('app.url', 'https://somaxpert.com'), '/');
        $lastmod = now()->toAtomString();
        $urls = [
            ['loc' => $base . '/', 'changefreq' => 'weekly', 'priority' => '1.0', 'lastmod' => $lastmod],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n";
            $xml .= '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1) . "</lastmod>\n";
            $xml .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
            $xml .= '    <priority>' . $u['priority'] . "</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    public function desktopWelcome(): InertiaResponse
    {
        return Inertia::render('DesktopWelcome');
    }

    public function publicPdf(string $file): BinaryFileResponse
    {
        if (!preg_match('/^[A-Za-z0-9._-]+\.(zip|pdf)$/i', $file)) {
            abort(404);
        }

        $path = PublicSharePath::find($file, 'pdfs');
        if ($path === null) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => str_ends_with(strtolower($file), '.pdf')
                ? 'application/pdf'
                : 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $file . '"',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}

