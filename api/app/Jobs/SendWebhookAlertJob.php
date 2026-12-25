<?php

namespace App\Jobs;

use App\Enums\AlertChannel;
use App\Enums\AlertStatus;
use App\Exceptions\UnsafeUrlException;
use App\Models\AlertLog;
use App\Models\Monitor;
use App\Models\Snapshot;
use App\Services\UrlValidator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendWebhookAlertJob implements ShouldQueue
{
    use Queueable;

    public const EVENT_NAME = 'monitor.changed';

    public const HTTP_TIMEOUT_SECONDS = 10;

    public const MAX_ERROR_LENGTH = 1000;

    public const USER_AGENT = 'KestrelMonitor/1.0';

    public int $tries = 3;

    public function __construct(
        public readonly Monitor $monitor,
        public readonly Snapshot $snapshot,
    ) {}

    /**
     * Exponential backoff intervals in seconds between retries.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(UrlValidator $urlValidator): void
    {
        $monitor = $this->monitor->fresh();
        $snapshot = $this->snapshot->fresh();

        if ($monitor === null || $snapshot === null || blank($monitor->webhook_url)) {
            return;
        }

        $webhookUrl = (string) $monitor->webhook_url;
        $validationError = $urlValidator->validate($webhookUrl);

        if ($validationError !== null) {
            $exception = new UnsafeUrlException($webhookUrl, $validationError);

            if ($this->job !== null) {
                $this->fail($exception);

                return;
            }

            $this->failed($exception);

            return;
        }

        $sentAt = now();

        $payload = [
            'event' => self::EVENT_NAME,
            'monitor' => [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
                'css_selector' => $monitor->css_selector,
            ],
            'snapshot' => [
                'id' => $snapshot->id,
                'content_hash' => $snapshot->content_hash,
                'diff_summary' => $snapshot->diff_payload['summary'] ?? ['added' => 0, 'removed' => 0],
                'created_at' => $snapshot->created_at?->toIso8601String(),
            ],
            'sent_at' => $sentAt->toIso8601String(),
        ];

        $response = Http::withHeaders([
            'User-Agent' => self::USER_AGENT,
            'X-Kestrel-Event' => self::EVENT_NAME,
        ])
            ->timeout(self::HTTP_TIMEOUT_SECONDS)
            ->withoutRedirecting()
            ->asJson()
            ->post($webhookUrl, $payload);

        if ($response->successful()) {
            AlertLog::create([
                'monitor_id' => $monitor->id,
                'snapshot_id' => $snapshot->id,
                'channel' => AlertChannel::Webhook,
                'status' => AlertStatus::Sent,
                'error_message' => null,
                'sent_at' => $sentAt,
            ]);

            return;
        }

        $response->throw();

        throw new RuntimeException("Webhook returned unexpected HTTP {$response->status()} status.");
    }

    public function failed(Throwable $exception): void
    {
        if (
            ! Monitor::query()->whereKey($this->monitor->id)->exists()
            || ! Snapshot::query()->whereKey($this->snapshot->id)->exists()
        ) {
            return;
        }

        $errorMessage = mb_substr(trim($exception->getMessage()), 0, self::MAX_ERROR_LENGTH);

        AlertLog::create([
            'monitor_id' => $this->monitor->id,
            'snapshot_id' => $this->snapshot->id,
            'channel' => AlertChannel::Webhook,
            'status' => AlertStatus::Failed,
            'error_message' => $errorMessage !== '' ? $errorMessage : $exception::class,
            'sent_at' => now(),
        ]);

        Log::warning('Webhook alert delivery failed', [
            'monitor_id' => $this->monitor->id,
            'snapshot_id' => $this->snapshot->id,
            'error' => $errorMessage,
        ]);
    }
}
