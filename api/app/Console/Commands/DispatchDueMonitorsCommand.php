<?php

namespace App\Console\Commands;

use App\Enums\MonitorStatus;
use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class DispatchDueMonitorsCommand extends Command
{
    protected $signature = 'kestrel:dispatch-due-monitors';

    protected $description = 'Dispatch check jobs for active monitors that are due for checking';

    public function handle(): int
    {
        $now = now();
        $dispatched = 0;

        $dueMonitors = Monitor::query()
            ->where('status', MonitorStatus::Active)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('last_checked_at');

                foreach (Monitor::ALLOWED_INTERVALS as $interval) {
                    $query->orWhere(function (Builder $sub) use ($now, $interval): void {
                        $sub->where('interval_minutes', $interval)
                            ->where('last_checked_at', '<=', $now->copy()->subMinutes($interval));
                    });
                }
            })
            ->cursor();

        foreach ($dueMonitors as $monitor) {
            CheckMonitorJob::dispatch($monitor);
            $dispatched++;
        }

        $this->info("Dispatched {$dispatched} monitor check job(s).");

        return self::SUCCESS;
    }
}
