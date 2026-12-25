<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AlertLogResource;
use App\Models\Monitor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AlertLogController extends Controller
{
    public function index(Request $request, Monitor $monitor): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->integer('per_page', 15), 1), 100);

        $alerts = $monitor->alertLogs()
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return AlertLogResource::collection($alerts);
    }
}
