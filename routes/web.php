<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AlertRuleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RunController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\ScriptController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::resource('agents', AgentController::class)->only(['index', 'create', 'store', 'destroy']);
    Route::patch('agents/{agent}/revoke', [AgentController::class, 'revoke'])->name('agents.revoke');
    Route::patch('agents/{agent}/rotate', [AgentController::class, 'rotate'])->name('agents.rotate');
    Route::resource('scripts', ScriptController::class)->except('show');
    Route::resource('schedules', ScheduleController::class)->except('show');
    Route::resource('alert-rules', AlertRuleController::class)->except('show');
    Route::resource('runs', RunController::class)->only(['index', 'show']);
    Route::get('runs/{run}/output/{stream}', [RunController::class, 'output'])
        ->whereIn('stream', ['stdout', 'stderr'])->name('runs.output');
    Route::post('scripts/{script}/run', [ScriptController::class, 'runNow'])->name('scripts.run');
});

require __DIR__.'/auth.php';
