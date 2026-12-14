<?php

namespace Bytezoro\Notify;

use Bytezoro\Notify\Channels\PushChannel;
use Bytezoro\Notify\Channels\SmsChannel;
use Bytezoro\Notify\Console\InstallNotificationsCommand;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/notifications.php', 'notifications');

        $setupPath = config_path('bytezoro-notify.php');

        if (is_file($setupPath)) {
            $setup = require $setupPath;

            if (is_array($setup)) {
                foreach (['tenancy', 'provider_defaults'] as $key) {
                    if (isset($setup[$key]) && is_array($setup[$key])) {
                        config(["notifications.{$key}" => array_replace(
                            config("notifications.{$key}", []),
                            $setup[$key],
                        )]);
                    }
                }
            }
        }

        $this->app->singleton(NotificationManager::class, function ($app): NotificationManager {
            return new NotificationManager($app->make('Illuminate\Contracts\Notifications\Dispatcher'));
        });

        $this->app->singleton('notifications.channels.sms', SmsChannel::class);
        $this->app->singleton('notifications.channels.push', PushChannel::class);
        $this->app->singleton(Services\ProviderSettings::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'bytezoro-notify');
        $this->commands([InstallNotificationsCommand::class]);

        $channels = $this->app->make(ChannelManager::class);
        $channels->extend('in-app', fn ($app): DatabaseChannel => $app->make(DatabaseChannel::class));
        $channels->extend('sms', fn ($app): SmsChannel => $app->make(SmsChannel::class));
        $channels->extend('push', fn ($app): PushChannel => $app->make(PushChannel::class));

        $this->publishes([
            __DIR__.'/../config/notifications.php' => config_path('notifications.php'),
        ], 'notifications-config');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (config('notifications.api.enabled', true)) {
            Route::middleware(config('notifications.api.middleware', ['api', 'auth']))
                ->prefix(trim(config('notifications.api.prefix', 'api/notifications'), '/'))
                ->name('notifications.')
                ->group(function (): void {
                    Route::get('/', [Http\Controllers\NotificationController::class, 'index'])
                        ->name('index');
                    Route::get('/unread-count', [Http\Controllers\NotificationController::class, 'unreadCount'])
                        ->name('unread-count');
                    Route::patch('/read-all', [Http\Controllers\NotificationController::class, 'markAllAsRead'])
                        ->name('read-all');
                    Route::patch('/{id}/read', [Http\Controllers\NotificationController::class, 'markAsRead'])
                        ->name('read');
                    Route::patch('/{id}/unread', [Http\Controllers\NotificationController::class, 'markAsUnread'])
                        ->name('unread');
                    Route::delete('/', [Http\Controllers\NotificationController::class, 'destroyAll'])
                        ->name('destroy-all');
                    Route::delete('/{id}', [Http\Controllers\NotificationController::class, 'destroy'])
                        ->name('destroy');
                });
        }

        $settingsController = Http\Controllers\ProviderSettingsController::class;

        if (config('notifications.settings.web.enabled', true)) {
            Route::middleware(config('notifications.settings.web.middleware', ['web', 'auth', 'can:manage-notification-settings']))
                ->prefix(trim(config('notifications.settings.web.prefix', 'notification-settings'), '/'))
                ->name('bytezoro-notify.settings.')
                ->group(function () use ($settingsController): void {
                    Route::get('/', [$settingsController, 'index'])->name('index');
                    Route::post('/{channel}', [$settingsController, 'update'])->name('update');
                    Route::delete('/{channel}', [$settingsController, 'destroy'])->name('destroy');
                });
        }

        if (config('notifications.settings.api.enabled', true)) {
            Route::middleware(config('notifications.settings.api.middleware', ['api', 'auth', 'can:manage-notification-settings']))
                ->prefix(trim(config('notifications.settings.api.prefix', 'api/notification-settings'), '/'))
                ->name('bytezoro-notify.settings.api.')
                ->group(function () use ($settingsController): void {
                    Route::get('/', [$settingsController, 'apiIndex'])->name('index');
                    Route::put('/{channel}', [$settingsController, 'apiUpdate'])->name('update');
                    Route::delete('/{channel}', [$settingsController, 'apiDelete'])->name('delete');
                });
        }
    }
}
