<?php

use App\Http\Controllers\Api\V1\AlertLogController;
use App\Http\Controllers\Api\V1\MonitorController;
use App\Http\Controllers\Api\V1\SnapshotController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::get('/monitors', [MonitorController::class, 'index']);
    Route::post('/monitors', [MonitorController::class, 'store']);
    Route::get('/monitors/{monitor}', [MonitorController::class, 'show'])->whereUuid('monitor');
    Route::patch('/monitors/{monitor}', [MonitorController::class, 'update'])->whereUuid('monitor');
    Route::delete('/monitors/{monitor}', [MonitorController::class, 'destroy'])->whereUuid('monitor');

    Route::post('/monitors/{monitor}/check', [MonitorController::class, 'check'])->whereUuid('monitor');

    Route::get('/monitors/{monitor}/snapshots', [SnapshotController::class, 'index'])
        ->whereUuid('monitor');
    Route::get('/monitors/{monitor}/snapshots/{snapshot}', [SnapshotController::class, 'show'])
        ->whereUuid(['monitor', 'snapshot'])
        ->scopeBindings();

    Route::get('/monitors/{monitor}/alerts', [AlertLogController::class, 'index'])
        ->whereUuid('monitor');
});
