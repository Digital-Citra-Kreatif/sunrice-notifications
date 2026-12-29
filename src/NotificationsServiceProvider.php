<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Support\ServiceProvider;

final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Registry::class);
        $this->app->bindIf(Context::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sunrice-notifications');
    }
}
