<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers for every web response.
 *
 * CSP starts in report-only mode. The per-request nonce is also consumed by
 * the Ziggy route script and Vite tags so we can switch to enforcement later
 * without changing the views again.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = (array) config('security.csp', []);
        $enabled = (bool) ($csp['enabled'] ?? true);
        $nonce = $enabled ? Str::random(40) : null;

        if ($nonce !== null) {
            $request->attributes->set('csp_nonce', $nonce);
            Vite::useCspNonce($nonce);
        }

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($nonce !== null
            && ! $response->headers->has('Content-Security-Policy')
            && ! $response->headers->has('Content-Security-Policy-Report-Only')) {
            $response->headers->set(
                ($csp['report_only'] ?? true)
                    ? 'Content-Security-Policy-Report-Only'
                    : 'Content-Security-Policy',
                $this->policy($nonce, $csp),
            );

            if ($endpoint = $this->reportEndpoint($csp)) {
                $response->headers->set('Reporting-Endpoints', 'csp-endpoint="'.$endpoint.'"');
            }
        }

        return $response;
    }

    /** @param array<string, mixed> $csp */
    private function policy(string $nonce, array $csp): string
    {
        $script = ["'self'", "'nonce-".$nonce."'", "'report-sample'"];
        $connect = ["'self'"];
        $style = ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'];
        $font = ["'self'", 'data:', 'https://fonts.gstatic.com'];
        $img = ["'self'", 'data:', 'blob:'];

        $reverb = $csp['reverb_ws'] ?? null;

        if (is_string($reverb) && $reverb !== '') {
            $connect[] = $reverb;
            $connect[] = $this->httpOrigin($reverb);
        }

        // Vite's dev server and HMR are only relevant on a local machine.
        if (app()->isLocal()) {
            foreach ([
                'http://127.0.0.1:5173',
                'http://localhost:5173',
            ] as $origin) {
                $script[] = $origin;
                $connect[] = $origin;
            }

            foreach ([
                'ws://127.0.0.1:5173',
                'ws://localhost:5173',
                // The built local bundle may use "localhost" for Reverb even
                // when the default config points at 127.0.0.1.
                'ws://127.0.0.1:8082',
                'ws://localhost:8082',
                'http://127.0.0.1:8082',
                'http://localhost:8082',
            ] as $origin) {
                $connect[] = $origin;
            }
        }

        $connect[] = 'https://fonts.googleapis.com';
        $connect[] = 'https://fonts.gstatic.com';

        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'script-src' => $script,
            'style-src' => $style,
            'font-src' => $font,
            'img-src' => $img,
            'connect-src' => $connect,
            'worker-src' => ["'self'"],
            'manifest-src' => ["'self'"],
            'media-src' => ["'self'"],
            'form-action' => ["'self'"],
        ];

        if ($endpoint = $this->reportEndpoint($csp)) {
            $directives['report-uri'] = [$endpoint];
            $directives['report-to'] = ['csp-endpoint'];
        }

        $parts = [];

        foreach ($directives as $name => $values) {
            $parts[] = $name.' '.implode(' ', array_unique($values));
        }

        return implode('; ', $parts);
    }

    /** @param array<string, mixed> $csp */
    private function reportEndpoint(array $csp): ?string
    {
        $path = $csp['report_uri'] ?? null;

        return is_string($path) && $path !== '' ? url($path) : null;
    }

    private function httpOrigin(string $url): string
    {
        if (str_starts_with($url, 'wss://')) {
            return 'https://'.substr($url, 6);
        }

        if (str_starts_with($url, 'ws://')) {
            return 'http://'.substr($url, 5);
        }

        return $url;
    }
}
