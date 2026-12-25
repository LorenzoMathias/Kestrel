<?php

namespace App\Models;

use App\Enums\MonitorStatus;
use Database\Factories\MonitorFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Monitor extends Model
{
    /** @use HasFactory<MonitorFactory> */
    use HasFactory, HasUuids;

    /**
     * Allowed polling intervals in minutes.
     *
     * @var list<int>
     */
    public const ALLOWED_INTERVALS = [15, 60, 360, 1440];

    protected $fillable = [
        'name',
        'url',
        'css_selector',
        'interval_minutes',
        'webhook_url',
        'status',
        'consecutive_failures',
        'last_checked_at',
        'last_changed_at',
    ];

    protected $attributes = [
        'status' => 'active',
        'consecutive_failures' => 0,
    ];

    protected function casts(): array
    {
        return [
            'interval_minutes' => 'integer',
            'status' => MonitorStatus::class,
            'consecutive_failures' => 'integer',
            'last_checked_at' => 'datetime',
            'last_changed_at' => 'datetime',
        ];
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(Snapshot::class);
    }

    public function latestSnapshot(): HasOne
    {
        return $this->hasOne(Snapshot::class)->latestOfMany('created_at');
    }

    public function alertLogs(): HasMany
    {
        return $this->hasMany(AlertLog::class);
    }
}
