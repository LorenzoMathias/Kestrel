<?php

namespace Database\Factories;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Monitor>
 */
class MonitorFactory extends Factory
{
    protected $model = Monitor::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'url' => 'https://example.com/'.fake()->slug(),
            'css_selector' => null,
            'interval_minutes' => fake()->randomElement(Monitor::ALLOWED_INTERVALS),
            'webhook_url' => null,
            'status' => MonitorStatus::Active,
            'consecutive_failures' => 0,
            'last_checked_at' => null,
            'last_changed_at' => null,
        ];
    }

    public function paused(): static
    {
        return $this->state(fn () => ['status' => MonitorStatus::Paused]);
    }

    public function failing(int $failures = 3): static
    {
        return $this->state(fn () => [
            'status' => MonitorStatus::Failing,
            'consecutive_failures' => $failures,
        ]);
    }
}
