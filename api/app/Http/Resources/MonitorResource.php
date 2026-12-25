<?php

namespace App\Http\Resources;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Monitor
 */
class MonitorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'css_selector' => $this->css_selector,
            'interval_minutes' => $this->interval_minutes,
            'webhook_url' => $this->webhook_url,
            'status' => $this->status instanceof MonitorStatus ? $this->status->value : $this->status,
            'consecutive_failures' => $this->consecutive_failures,
            'last_checked_at' => $this->last_checked_at?->toIso8601String(),
            'last_changed_at' => $this->last_changed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
