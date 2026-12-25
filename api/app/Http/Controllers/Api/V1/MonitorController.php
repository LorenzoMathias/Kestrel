<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MonitorStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMonitorRequest;
use App\Http\Requests\UpdateMonitorRequest;
use App\Http\Resources\MonitorResource;
use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class MonitorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);
        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $monitors = Monitor::query()
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->paginate($perPage);

        return MonitorResource::collection($monitors);
    }

    public function store(StoreMonitorRequest $request): JsonResponse
    {
        $monitor = Monitor::create($request->validated());

        return (new MonitorResource($monitor->refresh()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Monitor $monitor): MonitorResource
    {
        return new MonitorResource($monitor);
    }

    public function update(UpdateMonitorRequest $request, Monitor $monitor): MonitorResource
    {
        $data = $request->validated();

        if (
            ($data['status'] ?? null) === MonitorStatus::Active->value
            && $monitor->status === MonitorStatus::Failing
        ) {
            $data['consecutive_failures'] = 0;
        }

        $monitor->update($data);

        return new MonitorResource($monitor->refresh());
    }

    public function destroy(Monitor $monitor): Response
    {
        $monitor->delete();

        return response()->noContent();
    }

    public function check(Monitor $monitor): JsonResponse
    {
        CheckMonitorJob::dispatch($monitor);

        return response()->json([
            'message' => 'Monitor check queued.',
            'monitor_id' => $monitor->id,
        ], Response::HTTP_ACCEPTED);
    }
}
