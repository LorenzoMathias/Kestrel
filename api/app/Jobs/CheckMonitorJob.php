<?php

namespace App\Jobs;

use App\Enums\MonitorStatus;
use App\Events\MonitorChanged;
use App\Exceptions\SelectorNotFoundException;
use App\Exceptions\UnsafeUrlException;
use App\Models\Monitor;
use App\Models\Snapshot;
use App\Services\ContentExtractor;
use App\Services\DiffService;
use App\Services\UrlValidator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CheckMonitorJob implements ShouldQueue
{
    use Queueable;

    public const HTTP_TIMEOUT_SECONDS = 10;

    public const MAX_REDIRECTS = 5;

    public const MAX_CONSECUTIVE_FAILURES = 5;

    public const USER_AGENT = 'KestrelMonitor/1.0';

    public int $tries = 1;

    public function __construct(
        public readonly Monitor $monitor,
    ) {}

    public function handle(
        UrlValidator $urlValidator,
        ContentExtractor $contentExtractor,
        DiffService $diffService,
    ): void {
        $monitor = $this->monitor->fresh();

        if ($monitor === null) {
            return;
        }

        try {
            $startTime = hrtime(true);
            $response = $this->fetchSafely($monitor->url, $urlValidator);
            $responseTimeMs = (int) round((hrtime(true) - $startTime) / 1_000_000);

            if ($response->failed()) {
                $this->recordFailure($monitor, "HTTP {$response->status()} response");

                return;
            }

            $extracted = $contentExtractor->extract($response->body(), $monitor->css_selector);
        } catch (ConnectionException|RequestException|SelectorNotFoundException|UnsafeUrlException|RuntimeException $e) {
            $this->recordFailure($monitor, $e->getMessage());

            return;
        }

        $now = now();
        $latestSnapshot = $monitor->snapshots()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($latestSnapshot === null) {
            $monitor->snapshots()->create([
                'content_hash' => $extracted->hash,
                'extracted_text' => $extracted->text,
                'diff_payload' => null,
                'http_status' => $response->status(),
                'response_time_ms' => $responseTimeMs,
                'created_at' => $now,
            ]);

            $monitor->update([
                'last_checked_at' => $now,
                'consecutive_failures' => 0,
            ]);

            return;
        }

        if ($latestSnapshot->content_hash === $extracted->hash) {
            $monitor->update([
                'last_checked_at' => $now,
                'consecutive_failures' => 0,
            ]);

            return;
        }

        $diffPayload = $diffService->diff($latestSnapshot->extracted_text, $extracted->text);

        /** @var Snapshot $snapshot */
        $snapshot = $monitor->snapshots()->create([
            'content_hash' => $extracted->hash,
            'extracted_text' => $extracted->text,
            'diff_payload' => $diffPayload,
            'http_status' => $response->status(),
            'response_time_ms' => $responseTimeMs,
            'created_at' => $now,
        ]);

        $monitor->update([
            'last_checked_at' => $now,
            'last_changed_at' => $now,
            'consecutive_failures' => 0,
        ]);

        MonitorChanged::dispatch($monitor->refresh(), $snapshot);
    }

    /**
     * Fetch the target URL while validating the initial URL and every redirect hop against SSRF.
     *
     * @throws ConnectionException
     * @throws UnsafeUrlException
     * @throws RuntimeException
     */
    private function fetchSafely(string $url, UrlValidator $urlValidator): Response
    {
        $currentUrl = $url;
        $redirects = 0;

        while (true) {
            $validationError = $urlValidator->validate($currentUrl);

            if ($validationError !== null) {
                throw new UnsafeUrlException($currentUrl, $validationError);
            }

            $response = Http::withHeaders([
                'User-Agent' => self::USER_AGENT,
            ])
                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->get($currentUrl);

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                return $response;
            }

            $location = trim($response->header('Location'));

            if ($location === '') {
                throw new RuntimeException("Redirect response ({$response->status()}) missing Location header.");
            }

            if (++$redirects > self::MAX_REDIRECTS) {
                throw new RuntimeException('Too many redirects.');
            }

            $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);
        }
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        // Absolute URL with scheme (including non-http schemes like file:// so UrlValidator blocks them)
        if (preg_match('/^[a-z][a-z0-9+\-.]*:/i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($baseUrl);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return $location;
        }

        $scheme = $parts['scheme'];
        $host = $parts['host'];
        $port = isset($parts['port']) ? ":{$parts['port']}" : '';

        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }

        $origin = "{$scheme}://{$host}{$port}";

        if (str_starts_with($location, '/')) {
            return "{$origin}{$location}";
        }

        $basePath = $parts['path'] ?? '/';
        $directory = str_ends_with($basePath, '/')
            ? $basePath
            : rtrim(dirname($basePath), '/').'/';

        return "{$origin}{$directory}{$location}";
    }

    private function recordFailure(Monitor $monitor, string $reason): void
    {
        $failures = $monitor->consecutive_failures + 1;

        $attributes = [
            'consecutive_failures' => $failures,
            'last_checked_at' => now(),
        ];

        if ($failures >= self::MAX_CONSECUTIVE_FAILURES) {
            $attributes['status'] = MonitorStatus::Failing;
        }

        $monitor->update($attributes);

        Log::warning('Monitor check failed', [
            'monitor_id' => $monitor->id,
            'url' => $monitor->url,
            'consecutive_failures' => $failures,
            'reason' => $reason,
        ]);
    }
}
