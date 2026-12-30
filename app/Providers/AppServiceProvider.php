<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // An agent needs ~4 requests a minute. Per token, plus per IP so made-up tokens can't dodge the limit.
        RateLimiter::for('agent', fn (Request $request) => [
            Limit::perMinute(120)->by('token:'.hash('sha256', (string) $request->bearerToken())),
            Limit::perMinute(300)->by('ip:'.$request->ip()),
        ]);
    }
}
