<?php

namespace App\Http\Resources;

use App\Enums\AlertChannel;
use App\Enums\AlertStatus;
use App\Models\AlertLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AlertLog
 */
class AlertLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'monitor_id' => $this->monitor_id,
            'snapshot_id' => $this->snapshot_id,
            'channel' => $this->channel instanceof AlertChannel ? $this->channel->value : $this->channel,
            'status' => $this->status instanceof AlertStatus ? $this->status->value : $this->status,
            'error_message' => $this->error_message,
            'sent_at' => $this->sent_at?->toIso8601String(),
        ];
    }
}
