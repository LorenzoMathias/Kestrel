<?php

namespace Tests\Feature;

use App\Enums\AlertChannel;
use App\Enums\AlertStatus;
use App\Models\AlertLog;
use App\Models\Monitor;
use App\Models\Snapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AlertLogEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_list_paginated_alerts_for_monitor_ordered_by_sent_at_desc(): void
    {
        $monitor = Monitor::factory()->create();
        $otherMonitor = Monitor::factory()->create();

        $snapshot1 = Snapshot::factory()->create(['monitor_id' => $monitor->id]);
        $snapshot2 = Snapshot::factory()->create(['monitor_id' => $monitor->id]);
        $otherSnapshot = Snapshot::factory()->create(['monitor_id' => $otherMonitor->id]);

        $oldest = AlertLog::factory()->create([
            'monitor_id' => $monitor->id,
            'snapshot_id' => $snapshot1->id,
            'channel' => AlertChannel::Webhook,
            'status' => AlertStatus::Failed,
            'error_message' => 'HTTP 500 Internal Server Error',
            'sent_at' => Carbon::now()->subHours(3),
        ]);

        $middle = AlertLog::factory()->create([
            'monitor_id' => $monitor->id,
            'snapshot_id' => $snapshot1->id,
            'channel' => AlertChannel::Webhook,
            'status' => AlertStatus::Sent,
            'error_message' => null,
            'sent_at' => Carbon::now()->subHours(2),
        ]);

        $newest = AlertLog::factory()->create([
            'monitor_id' => $monitor->id,
            'snapshot_id' => $snapshot2->id,
            'channel' => AlertChannel::Webhook,
            'status' => AlertStatus::Sent,
            'error_message' => null,
            'sent_at' => Carbon::now()->subHour(),
        ]);

        // Belongs to another monitor — must not appear
        AlertLog::factory()->create([
            'monitor_id' => $otherMonitor->id,
            'snapshot_id' => $otherSnapshot->id,
            'sent_at' => Carbon::now(),
        ]);

        $response = $this->getJson("/api/v1/monitors/{$monitor->id}/alerts?per_page=2");

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('data.0.id', $newest->id)
            ->assertJsonPath('data.0.monitor_id', $monitor->id)
            ->assertJsonPath('data.0.snapshot_id', $snapshot2->id)
            ->assertJsonPath('data.0.channel', 'webhook')
            ->assertJsonPath('data.0.status', 'sent')
            ->assertJsonPath('data.0.error_message', null)
            ->assertJsonPath('data.1.id', $middle->id);

        $pageTwo = $this->getJson("/api/v1/monitors/{$monitor->id}/alerts?per_page=2&page=2");

        $pageTwo
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $oldest->id)
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.error_message', 'HTTP 500 Internal Server Error');
    }

    public function test_alerts_endpoint_returns_404_for_unknown_or_invalid_monitor_uuid(): void
    {
        $this->getJson('/api/v1/monitors/'.Str::uuid().'/alerts')->assertNotFound();
        $this->getJson('/api/v1/monitors/not-a-uuid/alerts')->assertNotFound();
    }
}
