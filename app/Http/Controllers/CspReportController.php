<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives browser CSP violation reports.
 *
 * This endpoint is public (browsers post without a session or CSRF token), so
 * it only accepts a small JSON body and logs a bounded, sanitised subset. It
 * never stores or reflects the payload.
 */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $body = $request->getContent();

        if ($body === '' || strlen($body) > 10000) {
            return response()->noContent();
        }

        $decoded = json_decode($body, true);

        if (! is_array($decoded)) {
            return response()->noContent();
        }

        $report = $this->report($decoded);

        if ($report === []) {
            return response()->noContent();
        }

        Log::warning('CSP violation', [
            'document_uri' => $this->clean($this->value($report, 'document-uri', 'documentURL')),
            'violated_directive' => $this->clean($this->value($report, 'violated-directive', 'effectiveDirective')),
            'effective_directive' => $this->clean($this->value($report, 'effective-directive', 'effectiveDirective')),
            'blocked_uri' => $this->clean($this->value($report, 'blocked-uri', 'blockedURL')),
            'source_file' => $this->clean($this->value($report, 'source-file', 'sourceFile')),
            'line_number' => $this->lineNumber($report),
            'disposition' => $this->clean($this->value($report, 'disposition')),
            'ip' => $request->ip(),
            'user_agent' => $this->clean($request->userAgent(), 255),
        ]);

        return response()->noContent();
    }

    /**
     * Accept both the legacy `csp-report` envelope and the Reporting API array.
     *
     * @param  array<mixed>  $payload
     * @return array<string, mixed>
     */
    private function report(array $payload): array
    {
        if (isset($payload['csp-report']) && is_array($payload['csp-report'])) {
            return $payload['csp-report'];
        }

        if (isset($payload[0]['body']) && is_array($payload[0]['body'])) {
            return $payload[0]['body'];
        }

        return [];
    }

    /** @param array<string, mixed> $report */
    private function value(array $report, string ...$keys): ?string
    {
        foreach ($keys as $key) {
            if (! isset($report[$key]) || ! is_scalar($report[$key])) {
                continue;
            }

            $value = trim((string) $report[$key]);

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $report */
    private function lineNumber(array $report): ?int
    {
        foreach (['line-number', 'lineNumber'] as $key) {
            if (isset($report[$key]) && is_numeric($report[$key])) {
                return (int) $report[$key];
            }
        }

        return null;
    }

    private function clean(?string $value, int $limit = 500): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = str_replace(["\r", "\n"], ' ', $value);

        return Str::limit(trim($value), $limit);
    }
}
