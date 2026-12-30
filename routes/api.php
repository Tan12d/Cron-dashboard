<?php

use App\Http\Controllers\Api\AgentApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:agent', 'agent'])->prefix('agent')->group(function () {
    Route::post('heartbeat', [AgentApiController::class, 'heartbeat']);
    Route::get('jobs', [AgentApiController::class, 'jobs']);
    Route::post('runs', [AgentApiController::class, 'report']);
});