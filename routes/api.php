<?php

use Illuminate\Support\Facades\Route;

Route::middleware('agent')->prefix('agent')->group(function () {
    Route::post('heartbeat', fn () => response()->noContent());
});