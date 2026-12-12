<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // POST /login: 5 attempts per minute per email + IP (configurable), then 429.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute((int) config('store.login_attempts_per_minute'))->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });
    }
}
