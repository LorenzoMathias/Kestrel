<?php

namespace App\Models;

use App\Enums\AlertChannel;
use App\Enums\AlertStatus;
use Database\Factories\AlertLogFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertLog extends Model
{
    /** @use HasFactory<AlertLogFactory> */
    use HasFactory, HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'monitor_id',
        'snapshot_id',
        'channel',
        'status',
        'error_message',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'channel' => AlertChannel::class,
            'status' => AlertStatus::class,
            'sent_at' => 'datetime',
        ];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class);
    }
}
