<?php

namespace Database\Factories;

use App\Models\Monitor;
use App\Models\Snapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Snapshot>
 */
class SnapshotFactory extends Factory
{
    protected $model = Snapshot::class;

    public function definition(): array
    {
        $text = fake()->paragraphs(2, true);

        return [
            'monitor_id' => Monitor::factory(),
            'content_hash' => hash('sha256', $text),
            'extracted_text' => $text,
            'diff_payload' => null,
            'http_status' => 200,
            'response_time_ms' => fake()->numberBetween(50, 800),
            'created_at' => now(),
        ];
    }
}
