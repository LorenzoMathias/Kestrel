<?php

namespace Tests\Feature;

use App\Enums\MonitorStatus;
use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use Illuminate\Console\Scheduling\Event as ScheduleEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DispatchDueMonitorsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatches_jobs_only_for_active_due_monitors(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00'));

        try {
            // Due: active & never checked
            $neverChecked = Monitor::factory()->create([
                'status' => MonitorStatus::Active,
                'interval_minutes' => 60,
                'last_checked_at' => null,
            ]);

            // Due: active & checked exactly 15 minutes ago for 15m interval
            $due15m = Monitor::factory()->create([
                'status' => MonitorStatus::Active,
                'interval_minutes' => 15,
                'last_checked_at' => now()->subMinutes(15),
            ]);

            // Due: active & checked 65 minutes ago for 60m interval
            $due60m = Monitor::factory()->create([
                'status' => MonitorStatus::Active,
                'interval_minutes' => 60,
                'last_checked_at' => now()->subMinutes(65),
            ]);

            // NOT due: active & checked 10 minutes ago for 15m interval
            $notDueYet = Monitor::factory()->create([
                'status' => MonitorStatus::Active,
                'interval_minutes' => 15,
                'last_checked_at' => now()->subMinutes(10),
            ]);

            // NOT due: paused monitor even though never checked
            $paused = Monitor::factory()->paused()->create([
                'interval_minutes' => 15,
                'last_checked_at' => null,
            ]);

            // NOT due: failing monitor even though overdue
            $failing = Monitor::factory()->failing()->create([
                'interval_minutes' => 15,
                'last_checked_at' => now()->subHours(2),
            ]);

            $this->artisan('kestrel:dispatch-due-monitors')
                ->expectsOutput('Dispatched 3 monitor check job(s).')
                ->assertSuccessful();

            Queue::assertPushed(CheckMonitorJob::class, 3);
            Queue::assertPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitor->id === $neverChecked->id);
            Queue::assertPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitor->id === $due15m->id);
            Queue::assertPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => $job->monitor->id === $due60m->id);
            Queue::assertNotPushed(CheckMonitorJob::class, fn (CheckMonitorJob $job) => in_array(
                $job->monitor->id,
                [$notDueYet->id, $paused->id, $failing->id],
                true,
            ));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_command_is_scheduled_every_minute_without_overlapping(): void
    {
        $schedule = app(Schedule::class);

        $event = collect($schedule->events())->first(
            fn (ScheduleEvent $event) => str_contains((string) $event->command, 'kestrel:dispatch-due-monitors'),
        );

        $this->assertNotNull($event, 'Expected kestrel:dispatch-due-monitors to be registered in schedule.');
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
