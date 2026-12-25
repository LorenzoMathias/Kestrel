<?php

namespace Tests\Feature;

use App\Enums\AlertChannel;
use App\Enums\AlertStatus;
use App\Events\MonitorChanged;
use App\Jobs\CheckMonitorJob;
use App\Jobs\SendWebhookAlertJob;
use App\Models\AlertLog;
use App\Models\Monitor;
use App\Models\Snapshot;
use App\Services\ContentExtractor;
use App\Services\DiffService;
use App\Services\UrlValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class WebhookAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $dnsMap = [
            'example.com' => ['93.184.216.34'],
            'hooks.example.com' => ['93.184.216.35'],
            'rebind-hook.example.test' => ['127.0.0.1'],
        ];

        $this->app->singleton(
            UrlValidator::class,
            fn () => new UrlValidator(fn (string $host): array => $dnsMap[$host] ?? []),
        );
    }

    public function test_monitor_changed_event_dispatches_webhook_job_when_webhook_url_is_set(): void
    {
        Queue::fake();

        $monitor = Monitor::factory()->create([
            'webhook_url' => 'https://hooks.example.com/kestrel',
        ]);
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);

        MonitorChanged::dispatch($monitor, $snapshot);

        Queue::assertPushed(SendWebhookAlertJob::class, 1);
        Queue::assertPushed(
            SendWebhookAlertJob::class,
            fn (SendWebhookAlertJob $job) => $job->monitor->id === $monitor->id
                && $job->snapshot->id === $snapshot->id,
        );
    }

    public function test_monitor_changed_event_does_not_dispatch_webhook_job_when_webhook_url_is_null(): void
    {
        Queue::fake();

        $monitor = Monitor::factory()->create([
            'webhook_url' => null,
        ]);
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);

        MonitorChanged::dispatch($monitor, $snapshot);

        Queue::assertNotPushed(SendWebhookAlertJob::class);
    }

    public function test_jobs_have_expected_retry_and_backoff_configuration(): void
    {
        $monitor = Monitor::factory()->create();
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);

        $checkJob = new CheckMonitorJob($monitor);
        $webhookJob = new SendWebhookAlertJob($monitor, $snapshot);

        $this->assertSame(1, $checkJob->tries);
        $this->assertSame(3, $webhookJob->tries);
        $this->assertSame([10, 60, 300], $webhookJob->backoff());
    }

    public function test_successful_webhook_sends_payload_and_records_sent_alert_log(): void
    {
        Http::fake([
            'https://hooks.example.com/kestrel' => Http::response(['ok' => true], 200),
        ]);

        $monitor = Monitor::factory()->create([
            'name' => 'Pricing Watch',
            'url' => 'https://example.com/pricing',
            'css_selector' => '.pricing-table',
            'webhook_url' => 'https://hooks.example.com/kestrel',
        ]);

        $snapshot = Snapshot::factory()->create([
            'monitor_id' => $monitor->id,
            'diff_payload' => [
                'summary' => ['added' => 2, 'removed' => 1],
                'lines' => [
                    ['type' => 'removed', 'content' => 'Old'],
                    ['type' => 'added', 'content' => 'New 1'],
                    ['type' => 'added', 'content' => 'New 2'],
                ],
            ],
        ]);

        SendWebhookAlertJob::dispatchSync($monitor, $snapshot);

        Http::assertSent(function (Request $request) use ($monitor, $snapshot): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://hooks.example.com/kestrel'
                && $request->hasHeader('User-Agent', SendWebhookAlertJob::USER_AGENT)
                && $request->hasHeader('X-Kestrel-Event', 'monitor.changed')
                && $request['event'] === 'monitor.changed'
                && $request['monitor'] === [
                    'id' => $monitor->id,
                    'name' => 'Pricing Watch',
                    'url' => 'https://example.com/pricing',
                    'css_selector' => '.pricing-table',
                ]
                && $request['snapshot']['id'] === $snapshot->id
                && $request['snapshot']['content_hash'] === $snapshot->content_hash
                && $request['snapshot']['diff_summary'] === ['added' => 2, 'removed' => 1]
                && is_string($request['snapshot']['created_at'])
                && is_string($request['sent_at']);
        });

        $this->assertDatabaseCount('alert_logs', 1);

        /** @var AlertLog $log */
        $log = AlertLog::query()->firstOrFail();

        $this->assertSame($monitor->id, $log->monitor_id);
        $this->assertSame($snapshot->id, $log->snapshot_id);
        $this->assertSame(AlertChannel::Webhook, $log->channel);
        $this->assertSame(AlertStatus::Sent, $log->status);
        $this->assertNull($log->error_message);
        $this->assertNotNull($log->sent_at);
    }

    public function test_http_500_throws_for_retry_and_records_failed_alert_log_on_final_failure(): void
    {
        Http::fake([
            'https://hooks.example.com/kestrel' => Http::response('Internal Server Error', 500),
        ]);

        $monitor = Monitor::factory()->create([
            'webhook_url' => 'https://hooks.example.com/kestrel',
        ]);
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);

        $job = new SendWebhookAlertJob($monitor, $snapshot);
        $caught = null;

        try {
            $job->handle(app(UrlValidator::class));
        } catch (RequestException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(RequestException::class, $caught);
        // Intermediate attempt should not write a failed log until retries are exhausted
        $this->assertDatabaseCount('alert_logs', 0);

        // Simulate Laravel queue calling failed() after final retry
        $job->failed($caught);

        $this->assertDatabaseCount('alert_logs', 1);

        /** @var AlertLog $log */
        $log = AlertLog::query()->firstOrFail();

        $this->assertSame(AlertChannel::Webhook, $log->channel);
        $this->assertSame(AlertStatus::Failed, $log->status);
        $this->assertNotNull($log->error_message);
        $this->assertStringContainsString('500', $log->error_message);
        $this->assertNotNull($log->sent_at);
    }

    public function test_network_error_throws_for_retry_and_records_failed_alert_log_truncated_to_1000_chars(): void
    {
        $longError = str_repeat('Timeout reading socket. ', 80); // > 1000 chars

        Http::fake([
            'https://hooks.example.com/kestrel' => fn () => throw new ConnectionException($longError),
        ]);

        $monitor = Monitor::factory()->create([
            'webhook_url' => 'https://hooks.example.com/kestrel',
        ]);
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);

        $job = new SendWebhookAlertJob($monitor, $snapshot);
        $caught = null;

        try {
            $job->handle(app(UrlValidator::class));
        } catch (ConnectionException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(ConnectionException::class, $caught);

        $job->failed($caught);

        /** @var AlertLog $log */
        $log = AlertLog::query()->firstOrFail();

        $this->assertSame(AlertStatus::Failed, $log->status);
        $this->assertSame(1000, mb_strlen((string) $log->error_message));
    }

    public function test_webhook_does_not_follow_redirects_and_treats_3xx_as_failure(): void
    {
        Http::fake([
            'https://hooks.example.com/kestrel' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/internal-webhook',
            ]),
        ]);

        $monitor = Monitor::factory()->create([
            'webhook_url' => 'https://hooks.example.com/kestrel',
        ]);
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);

        $job = new SendWebhookAlertJob($monitor, $snapshot);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('302');

        try {
            $job->handle(app(UrlValidator::class));
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_blocks_ssrf_webhook_url_at_send_time_without_retry_and_logs_failed_alert(): void
    {
        Http::fake();
        Event::fake([JobFailed::class]);

        $monitor = Monitor::factory()->create([
            'webhook_url' => 'https://rebind-hook.example.test/webhook',
        ]);
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);

        SendWebhookAlertJob::dispatchSync($monitor, $snapshot);

        Http::assertNothingSent();
        Event::assertDispatched(JobFailed::class, 1);

        $this->assertDatabaseCount('alert_logs', 1);

        /** @var AlertLog $log */
        $log = AlertLog::query()->firstOrFail();

        $this->assertSame($monitor->id, $log->monitor_id);
        $this->assertSame($snapshot->id, $log->snapshot_id);
        $this->assertSame(AlertChannel::Webhook, $log->channel);
        $this->assertSame(AlertStatus::Failed, $log->status);
        $this->assertStringContainsString('Blocked unsafe URL', (string) $log->error_message);
    }

    public function test_end_to_end_check_detects_change_dispatches_event_sends_webhook_and_logs_alert(): void
    {
        Http::fake([
            'https://example.com/status' => Http::response(
                '<html><body><h1>Status</h1><p>Degraded Performance</p></body></html>',
                200,
            ),
            'https://hooks.example.com/kestrel' => Http::response(['received' => true], 200),
        ]);

        $initialText = "Status\nAll Systems Operational";
        $monitor = Monitor::factory()->create([
            'name' => 'Service Status',
            'url' => 'https://example.com/status',
            'webhook_url' => 'https://hooks.example.com/kestrel',
            'last_changed_at' => null,
        ]);

        Snapshot::factory()->create([
            'monitor_id' => $monitor->id,
            'extracted_text' => $initialText,
            'content_hash' => hash('sha256', $initialText),
            'diff_payload' => null,
            'created_at' => now()->subHour(),
        ]);

        (new CheckMonitorJob($monitor))->handle(
            app(UrlValidator::class),
            app(ContentExtractor::class),
            app(DiffService::class),
        );

        $monitor->refresh();

        $this->assertNotNull($monitor->last_checked_at);
        $this->assertNotNull($monitor->last_changed_at);
        $this->assertDatabaseCount('snapshots', 2);
        $this->assertDatabaseCount('alert_logs', 1);

        /** @var Snapshot $latestSnapshot */
        $latestSnapshot = $monitor->snapshots()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://hooks.example.com/kestrel'
            && $request['event'] === 'monitor.changed'
            && $request['monitor']['id'] === $monitor->id
            && $request['snapshot']['id'] === $latestSnapshot->id
            && $request['snapshot']['diff_summary'] === ['added' => 1, 'removed' => 1]);

        /** @var AlertLog $alertLog */
        $alertLog = AlertLog::query()->firstOrFail();

        $this->assertSame($monitor->id, $alertLog->monitor_id);
        $this->assertSame($latestSnapshot->id, $alertLog->snapshot_id);
        $this->assertSame(AlertChannel::Webhook, $alertLog->channel);
        $this->assertSame(AlertStatus::Sent, $alertLog->status);
        $this->assertNull($alertLog->error_message);
    }
}
