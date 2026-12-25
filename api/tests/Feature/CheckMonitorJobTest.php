<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Events\MonitorChanged;
use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use App\Models\Snapshot;
use App\Services\ContentExtractor;
use App\Services\DiffService;
use App\Services\UrlValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckMonitorJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bindDnsMap([
            'example.com' => ['93.184.216.34'],
            'cdn.example.com' => ['93.184.216.35'],
            'rebind.example.test' => ['127.0.0.1'],
        ]);
    }

    /**
     * @param  array<string, list<string>>  $dnsMap
     */
    private function bindDnsMap(array $dnsMap): void
    {
        $this->app->singleton(
            UrlValidator::class,
            fn () => new UrlValidator(fn (string $host): array => $dnsMap[$host] ?? []),
        );
    }

    private function runJob(Monitor $monitor): void
    {
        (new CheckMonitorJob($monitor))->handle(
            app(UrlValidator::class),
            app(ContentExtractor::class),
            app(DiffService::class),
        );
    }

    public function test_first_check_creates_initial_snapshot_without_diff_or_event(): void
    {
        Event::fake([MonitorChanged::class]);

        Http::fake([
            'https://example.com/pricing' => Http::response(
                '<html><body><h1>Pricing</h1><p>Pro: $29/mo</p><script>nonce=1</script></body></html>',
                200,
            ),
        ]);

        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com/pricing',
            'consecutive_failures' => 2,
            'last_checked_at' => null,
            'last_changed_at' => null,
        ]);

        $this->runJob($monitor);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://example.com/pricing'
            && $request->hasHeader('User-Agent', CheckMonitorJob::USER_AGENT));

        $monitor->refresh();

        $this->assertNotNull($monitor->last_checked_at);
        $this->assertNull($monitor->last_changed_at);
        $this->assertSame(0, $monitor->consecutive_failures);
        $this->assertSame(MonitorStatus::Active, $monitor->status);

        $this->assertDatabaseCount('snapshots', 1);

        /** @var Snapshot $snapshot */
        $snapshot = $monitor->snapshots()->firstOrFail();
        $expectedText = "Pricing\nPro: \$29/mo";

        $this->assertSame($expectedText, $snapshot->extracted_text);
        $this->assertSame(hash('sha256', $expectedText), $snapshot->content_hash);
        $this->assertNull($snapshot->diff_payload);
        $this->assertSame(200, $snapshot->http_status);
        $this->assertIsInt($snapshot->response_time_ms);

        Event::assertNotDispatched(MonitorChanged::class);
    }

    public function test_unchanged_content_does_not_create_duplicate_snapshot(): void
    {
        Event::fake([MonitorChanged::class]);

        $text = "Pricing\nPro: \$29/mo";
        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com/pricing',
            'consecutive_failures' => 1,
            'last_changed_at' => null,
        ]);

        Snapshot::factory()->create([
            'monitor_id' => $monitor->id,
            'extracted_text' => $text,
            'content_hash' => hash('sha256', $text),
            'diff_payload' => null,
        ]);

        // Different script nonce & whitespace, same normalized text
        Http::fake([
            'https://example.com/pricing' => Http::response(
                '<html><body>  <h1>Pricing</h1>  <script>nonce=999</script><p>Pro:   $29/mo</p></body></html>',
                200,
            ),
        ]);

        $this->runJob($monitor);

        $monitor->refresh();

        $this->assertDatabaseCount('snapshots', 1);
        $this->assertNotNull($monitor->last_checked_at);
        $this->assertNull($monitor->last_changed_at);
        $this->assertSame(0, $monitor->consecutive_failures);
        Event::assertNotDispatched(MonitorChanged::class);
    }

    public function test_changed_content_creates_snapshot_with_diff_updates_last_changed_at_and_dispatches_event(): void
    {
        Event::fake([MonitorChanged::class]);

        $oldText = "Pricing\nPro: \$29/mo";
        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com/pricing',
            'consecutive_failures' => 2,
            'last_changed_at' => null,
        ]);

        Snapshot::factory()->create([
            'monitor_id' => $monitor->id,
            'extracted_text' => $oldText,
            'content_hash' => hash('sha256', $oldText),
            'diff_payload' => null,
            'created_at' => now()->subHour(),
        ]);

        Http::fake([
            'https://example.com/pricing' => Http::response(
                '<html><body><h1>Pricing</h1><p>Pro: $39/mo</p></body></html>',
                200,
            ),
        ]);

        $this->runJob($monitor);

        $monitor->refresh();

        $this->assertDatabaseCount('snapshots', 2);
        $this->assertNotNull($monitor->last_checked_at);
        $this->assertNotNull($monitor->last_changed_at);
        $this->assertSame(0, $monitor->consecutive_failures);

        /** @var Snapshot $newSnapshot */
        $newSnapshot = $monitor->snapshots()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();

        $this->assertSame("Pricing\nPro: \$39/mo", $newSnapshot->extracted_text);
        $this->assertSame(['added' => 1, 'removed' => 1], $newSnapshot->diff_payload['summary']);
        $this->assertSame([
            ['type' => 'unchanged', 'content' => 'Pricing'],
            ['type' => 'removed', 'content' => 'Pro: $29/mo'],
            ['type' => 'added', 'content' => 'Pro: $39/mo'],
        ], $newSnapshot->diff_payload['lines']);

        Event::assertDispatched(
            MonitorChanged::class,
            fn (MonitorChanged $event) => $event->monitor->id === $monitor->id
                && $event->snapshot->id === $newSnapshot->id,
        );
    }

    public function test_follows_safe_public_redirect_and_extracts_content(): void
    {
        Http::fake([
            'https://example.com/old' => Http::response('', 302, [
                'Location' => 'https://cdn.example.com/new',
            ]),
            'https://cdn.example.com/new' => Http::response(
                '<html><body><p>Moved Content</p></body></html>',
                200,
            ),
        ]);

        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com/old',
        ]);

        $this->runJob($monitor);

        $this->assertDatabaseCount('snapshots', 1);
        $this->assertSame('Moved Content', $monitor->snapshots()->firstOrFail()->extracted_text);
    }

    public function test_blocks_ssrf_redirect_to_internal_ip_and_records_failure(): void
    {
        Http::fake([
            'https://example.com/redirect' => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]),
            'http://169.254.169.254/*' => Http::response('SECRET_IAM_TOKEN', 200),
        ]);

        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com/redirect',
            'consecutive_failures' => 0,
        ]);

        $this->runJob($monitor);

        // Must never make a request to the internal metadata IP
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '169.254.169.254'));

        $monitor->refresh();

        $this->assertDatabaseCount('snapshots', 0);
        $this->assertSame(1, $monitor->consecutive_failures);
        $this->assertNotNull($monitor->last_checked_at);
    }

    public function test_blocks_dns_rebinding_before_sending_http_request(): void
    {
        Http::fake();

        $monitor = Monitor::factory()->create([
            'url' => 'https://rebind.example.test/secret',
            'consecutive_failures' => 0,
        ]);

        $this->runJob($monitor);

        Http::assertNothingSent();

        $monitor->refresh();

        $this->assertSame(1, $monitor->consecutive_failures);
        $this->assertNotNull($monitor->last_checked_at);
        $this->assertDatabaseCount('snapshots', 0);
    }

    public function test_increments_consecutive_failures_and_marks_failing_at_five(): void
    {
        Http::fake([
            'https://example.com/flaky' => Http::sequence()
                ->push('Server Error', 500)
                ->push('Not Found', 404)
                ->pushFailedConnection('Connection timed out')
                ->push('<html><body><p>No selector match</p></body></html>', 200)
                ->push('Bad Gateway', 502),
        ]);

        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com/flaky',
            'css_selector' => '#missing-element',
            'status' => MonitorStatus::Active,
            'consecutive_failures' => 0,
        ]);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->runJob($monitor);
            $monitor->refresh();

            $this->assertSame($attempt, $monitor->consecutive_failures);
            $this->assertSame(MonitorStatus::Active, $monitor->status);
            $this->assertNotNull($monitor->last_checked_at);
        }

        // 5th consecutive failure transitions monitor to failing
        $this->runJob($monitor);
        $monitor->refresh();

        $this->assertSame(5, $monitor->consecutive_failures);
        $this->assertSame(MonitorStatus::Failing, $monitor->status);
        $this->assertDatabaseCount('snapshots', 0);
    }

    public function test_handles_connection_exception_cleanly(): void
    {
        Http::fake([
            'https://example.com/timeout' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
        ]);

        $monitor = Monitor::factory()->create([
            'url' => 'https://example.com/timeout',
            'consecutive_failures' => 0,
        ]);

        $this->runJob($monitor);

        $monitor->refresh();

        $this->assertSame(1, $monitor->consecutive_failures);
        $this->assertNotNull($monitor->last_checked_at);
    }
}
