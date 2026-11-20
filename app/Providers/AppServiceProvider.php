<?php

namespace App\Providers;

use App\Services\YouTube\YouTubeClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(YouTubeClient::class, fn () => new YouTubeClient(config('services.youtube.key')));
    }

    public function boot(): void
    {
        //
    }
}
