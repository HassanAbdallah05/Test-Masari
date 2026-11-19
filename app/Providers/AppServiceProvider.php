<?php

namespace App\Providers;

use Anthropic\Client;
use App\Services\Assistant\AssistantDriver;
use App\Services\Assistant\CatalogAssistant;
use App\Services\Assistant\ClaudeAssistant;
use App\Services\Assistant\PrototypeAssistant;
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
        // Open study questions go to Claude when it is switched on, to scripted replies in prototype mode, and nowhere otherwise.
        $this->app->bind(AssistantDriver::class, fn ($app) => $app->make(match (true) {
            (bool) config('masari.ai.live') => ClaudeAssistant::class,
            config('masari.ai.mode') === 'prototype' => PrototypeAssistant::class,
            default => CatalogAssistant::class,
        }));
        $this->app->singleton(Client::class, fn () => new Client(apiKey: config('services.anthropic.key'), requestOptions: ['timeout' => 45.0, 'maxRetries' => 1]));
    }

    public function boot(): void
    {
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(6)->by($r->ip().'|'.$r->input('email')));
        RateLimiter::for('assistant', fn (Request $r) => Limit::perMinute(20)->by($r->user()?->id ?: $r->ip()));
        // Tapped answers in the chat: 30 interview questions can be answered well inside a minute.
        RateLimiter::for('companion', fn (Request $r) => Limit::perMinute(90)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('generate', fn (Request $r) => Limit::perMinute(4)->by($r->user()?->id ?: $r->ip()));
    }
}
