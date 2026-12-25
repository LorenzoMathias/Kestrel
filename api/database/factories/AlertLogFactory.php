<?php

namespace Database\Factories;

use App\Enums\AlertChannel;
use App\Enums\AlertStatus;
use App\Models\AlertLog;
use App\Models\Monitor;
use App\Models\Snapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertLog>
 */
class AlertLogFactory extends Factory
{
    protected $model = AlertLog::class;

    public function definition(): array
    {
        return [
            'monitor_id' => Monitor::factory(),
            'snapshot_id' => Snapshot::factory(),
            'channel' => AlertChannel::Webhook,
            'status' => AlertStatus::Sent,
            'error_message' => null,
            'sent_at' => now(),
        ];
    }
}
