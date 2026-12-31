<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{RateLimiter, URL};
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void { $this->app->singleton(\App\Services\Settings::class); }

    public function boot(): void
    {
        Model::preventLazyLoading(false);
        if ($this->app->isProduction()) URL::forceScheme('https');
        $who = fn (Request $r) => $r->user()?->id ?: $r->ip();
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(240)->by($who($r)));
        RateLimiter::for('sensitive', fn (Request $r) => Limit::perMinute(12)->by($r->path().$who($r)));
        RateLimiter::for('quote', fn (Request $r) => Limit::perMinute(30)->by($who($r)));
        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(6)->by('l'.strtolower((string) $r->input('email')).$r->ip()), Limit::perHour(60)->by('h'.$r->ip())]);
    }
}
