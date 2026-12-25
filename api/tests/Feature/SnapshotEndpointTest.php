<?php

namespace Tests\Feature;

use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use App\Models\Snapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class SnapshotEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_check_dispatches_job_and_returns_202_accepted(): void
    {
        Queue::fake();

        $monitor = Monitor::factory()->create();

        $this->postJson("/api/v1/monitors/{$monitor->id}/check")
            ->assertAccepted()
            ->assertJsonPath('monitor_id', $monitor->id);

        Queue::assertPushed(
            CheckMonitorJob::class,
            fn (CheckMonitorJob $job) => $job->monitor->id === $monitor->id,
        );
    }

    public function test_post_check_returns_404_for_unknown_monitor(): void
    {
        $this->postJson('/api/v1/monitors/'.Str::uuid().'/check')->assertNotFound();
        $this->postJson('/api/v1/monitors/invalid-uuid/check')->assertNotFound();
    }

    public function test_can_list_paginated_snapshots_ordered_by_created_at_desc_without_full_text(): void
    {
        $monitor = Monitor::factory()->create();
        $otherMonitor = Monitor::factory()->create();

        $older = Snapshot::factory()->create([
            'monitor_id' => $monitor->id,
            'extracted_text' => 'Initial body content',
            'diff_payload' => null,
            'created_at' => Carbon::now()->subHours(2),
        ]);

        $newer = Snapshot::factory()->create([
            'monitor_id' => $monitor->id,
            'extracted_text' => 'Updated body content',
            'diff_payload' => [
                'summary' => ['added' => 1, 'removed' => 1],
                'lines' => [
                    ['type' => 'removed', 'content' => 'Initial body content'],
                    ['type' => 'added', 'content' => 'Updated body content'],
                ],
            ],
            'created_at' => Carbon::now()->subHour(),
        ]);

        // Belongs to another monitor — must not appear
        Snapshot::factory()->create([
            'monitor_id' => $otherMonitor->id,
        ]);

        $response = $this->getJson("/api/v1/monitors/{$monitor->id}/snapshots?per_page=10");

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.has_changes', true)
            ->assertJsonPath('data.0.diff_summary', ['added' => 1, 'removed' => 1])
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.1.has_changes', false)
            ->assertJsonPath('data.1.diff_summary', null)
            ->assertJsonMissingPath('data.0.extracted_text')
            ->assertJsonMissingPath('data.0.diff_payload');
    }

    public function test_can_show_full_snapshot_detail_for_owning_monitor(): void
    {
        $monitor = Monitor::factory()->create();
        $diffPayload = [
            'summary' => ['added' => 1, 'removed' => 1],
            'lines' => [
                ['type' => 'removed', 'content' => 'Old line'],
                ['type' => 'added', 'content' => 'New line'],
            ],
        ];

        $snapshot = Snapshot::factory()->create([
            'monitor_id' => $monitor->id,
            'extracted_text' => 'New line',
            'diff_payload' => $diffPayload,
            'http_status' => 200,
            'response_time_ms' => 142,
        ]);

        $this->getJson("/api/v1/monitors/{$monitor->id}/snapshots/{$snapshot->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $snapshot->id)
            ->assertJsonPath('data.monitor_id', $monitor->id)
            ->assertJsonPath('data.extracted_text', 'New line')
            ->assertJsonPath('data.diff_payload.summary', $diffPayload['summary'])
            ->assertJsonPath('data.diff_payload.lines', $diffPayload['lines'])
            ->assertJsonPath('data.diff_summary', ['added' => 1, 'removed' => 1])
            ->assertJsonPath('data.http_status', 200)
            ->assertJsonPath('data.response_time_ms', 142);
    }

    public function test_show_snapshot_returns_404_when_snapshot_belongs_to_another_monitor(): void
    {
        $monitorA = Monitor::factory()->create();
        $monitorB = Monitor::factory()->create();

        $snapshotOfB = Snapshot::factory()->create([
            'monitor_id' => $monitorB->id,
        ]);

        $this->getJson("/api/v1/monitors/{$monitorA->id}/snapshots/{$snapshotOfB->id}")
            ->assertNotFound();
    }
}
