<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SnapshotResource;
use App\Models\Monitor;
use App\Models\Snapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SnapshotController extends Controller
{
    public function index(Request $request, Monitor $monitor): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);

        $snapshots = $monitor->snapshots()
            ->select([
                'id',
                'monitor_id',
                'content_hash',
                'diff_payload',
                'http_status',
                'response_time_ms',
                'created_at',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return SnapshotResource::collection($snapshots);
    }

    public function show(Monitor $monitor, Snapshot $snapshot): SnapshotResource
    {
        abort_unless($snapshot->monitor_id === $monitor->id, 404);

        return new SnapshotResource($snapshot);
    }
}
