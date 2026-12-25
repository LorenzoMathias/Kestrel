<?php

namespace App\Http\Resources;

use App\Models\Snapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Snapshot
 */
class SnapshotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $includeDetails = array_key_exists('extracted_text', $this->resource->getAttributes());

        return [
            'id' => $this->id,
            'monitor_id' => $this->monitor_id,
            'content_hash' => $this->content_hash,
            'has_changes' => $this->diff_payload !== null,
            'diff_summary' => $this->diff_payload['summary'] ?? null,
            'extracted_text' => $this->when($includeDetails, fn () => $this->extracted_text),
            'diff_payload' => $this->when($includeDetails, fn () => $this->diff_payload),
            'http_status' => $this->http_status,
            'response_time_ms' => $this->response_time_ms,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
