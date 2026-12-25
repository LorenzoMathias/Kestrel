<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Models\AlertLog;
use App\Models\Monitor;
use App\Models\Snapshot;
use App\Services\UrlValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonitorCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $dnsMap = [
            'example.com' => ['93.184.216.34'],
            'status.example.com' => ['93.184.216.34'],
            'hooks.example.com' => ['93.184.216.34'],
            'internal.example.test' => ['10.0.0.42'],
            'dual-homed.example.test' => ['93.184.216.34', '192.168.1.50'],
        ];

        $this->app->singleton(
            UrlValidator::class,
            fn () => new UrlValidator(fn (string $host): array => $dnsMap[$host] ?? []),
        );
    }

    public function test_can_list_monitors_paginated_ordered_by_created_at_desc(): void
    {
        $oldest = Monitor::factory()->create([
            'name' => 'Oldest Monitor',
            'created_at' => Carbon::now()->subHours(3),
        ]);
        $middle = Monitor::factory()->create([
            'name' => 'Middle Monitor',
            'created_at' => Carbon::now()->subHours(2),
        ]);
        $newest = Monitor::factory()->create([
            'name' => 'Newest Monitor',
            'created_at' => Carbon::now()->subHour(),
        ]);

        $response = $this->getJson('/api/v1/monitors?per_page=2');

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newest->id)
            ->assertJsonPath('data.1.id', $middle->id)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1);

        $pageTwo = $this->getJson('/api/v1/monitors?per_page=2&page=2');

        $pageTwo
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $oldest->id);
    }

    public function test_can_create_monitor_with_defaults(): void
    {
        $payload = [
            'name' => 'Pricing Page',
            'url' => 'https://example.com/pricing',
            'interval_minutes' => 60,
        ];

        $response = $this->postJson('/api/v1/monitors', $payload);

        $response
            ->assertCreated()
            ->assertJsonPath('data.name', 'Pricing Page')
            ->assertJsonPath('data.url', 'https://example.com/pricing')
            ->assertJsonPath('data.css_selector', null)
            ->assertJsonPath('data.interval_minutes', 60)
            ->assertJsonPath('data.webhook_url', null)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.consecutive_failures', 0)
            ->assertJsonPath('data.last_checked_at', null)
            ->assertJsonPath('data.last_changed_at', null);

        $id = $response->json('data.id');
        $this->assertTrue(Str::isUuid($id));

        $this->assertDatabaseHas('monitors', [
            'id' => $id,
            'name' => 'Pricing Page',
            'url' => 'https://example.com/pricing',
            'interval_minutes' => 60,
            'status' => 'active',
            'consecutive_failures' => 0,
        ]);
    }

    public function test_can_create_monitor_with_css_selector_and_webhook_url(): void
    {
        $payload = [
            'name' => 'Release Notes',
            'url' => 'https://example.com/releases',
            'css_selector' => 'main article.latest',
            'interval_minutes' => 15,
            'webhook_url' => 'https://hooks.example.com/kestrel-alerts',
        ];

        $response = $this->postJson('/api/v1/monitors', $payload);

        $response
            ->assertCreated()
            ->assertJsonPath('data.css_selector', 'main article.latest')
            ->assertJsonPath('data.webhook_url', 'https://hooks.example.com/kestrel-alerts')
            ->assertJsonPath('data.interval_minutes', 15);
    }

    public function test_can_show_single_monitor(): void
    {
        $monitor = Monitor::factory()->create([
            'name' => 'Status Page',
            'url' => 'https://status.example.com',
            'css_selector' => '#incidents',
            'interval_minutes' => 360,
        ]);

        $response = $this->getJson("/api/v1/monitors/{$monitor->id}");

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $monitor->id)
            ->assertJsonPath('data.name', 'Status Page')
            ->assertJsonPath('data.url', 'https://status.example.com')
            ->assertJsonPath('data.css_selector', '#incidents')
            ->assertJsonPath('data.interval_minutes', 360)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_show_returns_404_for_missing_or_invalid_uuid(): void
    {
        $this->getJson('/api/v1/monitors/'.Str::uuid())->assertNotFound();
        $this->getJson('/api/v1/monitors/not-a-valid-uuid')->assertNotFound();
    }

    public function test_can_update_monitor_fields_and_toggle_status(): void
    {
        $monitor = Monitor::factory()->create([
            'name' => 'Initial Name',
            'url' => 'https://example.com/v1',
            'interval_minutes' => 60,
            'status' => MonitorStatus::Active,
        ]);

        $pauseResponse = $this->patchJson("/api/v1/monitors/{$monitor->id}", [
            'name' => 'Updated Name',
            'url' => 'https://example.com/v2',
            'css_selector' => '.changelog',
            'interval_minutes' => 1440,
            'webhook_url' => 'https://hooks.example.com/notify',
            'status' => 'paused',
        ]);

        $pauseResponse
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.url', 'https://example.com/v2')
            ->assertJsonPath('data.css_selector', '.changelog')
            ->assertJsonPath('data.interval_minutes', 1440)
            ->assertJsonPath('data.webhook_url', 'https://hooks.example.com/notify')
            ->assertJsonPath('data.status', 'paused');

        $resumeResponse = $this->patchJson("/api/v1/monitors/{$monitor->id}", [
            'status' => 'active',
        ]);

        $resumeResponse
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.name', 'Updated Name');
    }

    public function test_cannot_manually_set_status_to_failing(): void
    {
        $monitor = Monitor::factory()->create();

        $this->patchJson("/api/v1/monitors/{$monitor->id}", [
            'status' => 'failing',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);
    }

    public function test_reactivating_failing_monitor_resets_consecutive_failures(): void
    {
        $monitor = Monitor::factory()->failing(4)->create();

        $this->patchJson("/api/v1/monitors/{$monitor->id}", [
            'status' => 'active',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.consecutive_failures', 0);
    }

    public function test_can_delete_monitor_and_cascades_related_records(): void
    {
        $monitor = Monitor::factory()->create();
        $snapshot = Snapshot::factory()->create(['monitor_id' => $monitor->id]);
        $alertLog = AlertLog::factory()->create([
            'monitor_id' => $monitor->id,
            'snapshot_id' => $snapshot->id,
        ]);

        $this->deleteJson("/api/v1/monitors/{$monitor->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('monitors', ['id' => $monitor->id]);
        $this->assertDatabaseMissing('snapshots', ['id' => $snapshot->id]);
        $this->assertDatabaseMissing('alert_logs', ['id' => $alertLog->id]);
    }

    #[DataProvider('allowedIntervalsProvider')]
    public function test_accepts_all_allowed_interval_minutes(int $interval): void
    {
        $this->postJson('/api/v1/monitors', [
            'name' => "Monitor {$interval}m",
            'url' => 'https://example.com',
            'interval_minutes' => $interval,
        ])
            ->assertCreated()
            ->assertJsonPath('data.interval_minutes', $interval);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function allowedIntervalsProvider(): array
    {
        return [
            '15 minutes' => [15],
            '60 minutes' => [60],
            '360 minutes' => [360],
            '1440 minutes' => [1440],
        ];
    }

    #[DataProvider('invalidIntervalsProvider')]
    public function test_rejects_invalid_interval_minutes_on_create_and_update(mixed $invalidInterval): void
    {
        $this->postJson('/api/v1/monitors', [
            'name' => 'Bad Interval',
            'url' => 'https://example.com',
            'interval_minutes' => $invalidInterval,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interval_minutes']);

        $monitor = Monitor::factory()->create(['interval_minutes' => 60]);

        $this->patchJson("/api/v1/monitors/{$monitor->id}", [
            'interval_minutes' => $invalidInterval,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interval_minutes']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidIntervalsProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-15],
            '5 minutes' => [5],
            '30 minutes' => [30],
            '120 minutes' => [120],
            '2880 minutes' => [2880],
            'non-integer string' => ['hourly'],
        ];
    }

    #[DataProvider('ssrfUrlsProvider')]
    public function test_blocks_ssrf_in_monitor_url_on_create_and_update(string $maliciousUrl): void
    {
        $this->postJson('/api/v1/monitors', [
            'name' => 'SSRF Target',
            'url' => $maliciousUrl,
            'interval_minutes' => 60,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);

        $this->assertDatabaseCount('monitors', 0);

        $monitor = Monitor::factory()->create();

        $this->patchJson("/api/v1/monitors/{$monitor->id}", [
            'url' => $maliciousUrl,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);
    }

    #[DataProvider('ssrfUrlsProvider')]
    public function test_blocks_ssrf_in_webhook_url_on_create_and_update(string $maliciousWebhookUrl): void
    {
        $this->postJson('/api/v1/monitors', [
            'name' => 'SSRF Webhook',
            'url' => 'https://example.com',
            'interval_minutes' => 60,
            'webhook_url' => $maliciousWebhookUrl,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['webhook_url']);

        $this->assertDatabaseCount('monitors', 0);

        $monitor = Monitor::factory()->create();

        $this->patchJson("/api/v1/monitors/{$monitor->id}", [
            'webhook_url' => $maliciousWebhookUrl,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['webhook_url']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function ssrfUrlsProvider(): array
    {
        return [
            'loopback 127.0.0.1' => ['http://127.0.0.1'],
            'localhost' => ['http://localhost'],
            'cloud metadata 169.254.169.254' => ['http://169.254.169.254/latest/meta-data/'],
            'file scheme /etc/passwd' => ['file:///etc/passwd'],
            'private 10.0.0.1' => ['http://10.0.0.1/internal'],
            'private 172.16.0.1' => ['http://172.16.0.1/internal'],
            'private 192.168.1.1' => ['http://192.168.1.1/admin'],
            'IPv6 loopback' => ['http://[::1]/'],
            'domain resolving to private IP' => ['https://internal.example.test/hook'],
            'dual-homed domain with private IP' => ['https://dual-homed.example.test/hook'],
        ];
    }
}
