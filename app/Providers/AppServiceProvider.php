<?php

namespace App\Providers;

use App\Services\Assistant\AssistantDriver;
use App\Services\Assistant\CatalogAssistant;
use App\Services\Ranking\DemoRanker;
use App\Services\Ranking\MajorRanker;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Swap this binding for the AI API client once the provider is approved.
        $this->app->bind(MajorRanker::class, DemoRanker::class);
        $this->app->bind(AssistantDriver::class, CatalogAssistant::class);
    }

    public function boot(): void
    {
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(6)->by($r->ip().'|'.$r->input('email')));
        RateLimiter::for('assistant', fn (Request $r) => Limit::perMinute(20)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('generate', fn (Request $r) => Limit::perMinute(4)->by($r->user()?->id ?: $r->ip()));
    }
}
