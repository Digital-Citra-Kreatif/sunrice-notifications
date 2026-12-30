<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Support\Facades\Route;
use Sunrice\Admin\Assets\PluginBundle;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Navigation\NavigationItem;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Permissions\Permission;

final class NotificationsPlugin extends BasePlugin
{
    public function id(): string
    {
        return 'notifications';
    }

    public function register(Panel $panel): void
    {
        foreach (['manage' => 'Manage email notifications', 'route' => 'Choose email addresses and roles', 'test' => 'Send a test to yourself', 'history' => 'View delivery history', 'retry' => 'Retry unsent mail'] as $permission => $label) {
            $panel->permissions(Permission::make('notifications.'.$permission, $label, 'Email notifications'));
        }
        $panel->defaultRole('administrator', ['!notifications.*']);
        $panel->privilegedPermissions('notifications.*');
        $panel->navigation(NavigationItem::make('email-notifications')->label('Email notifications')->url('email-notifications')->icon('mail')->inSettings()
            ->visible(fn ($user) => $user->can('notifications.manage') || $user->can('notifications.history')));
        $panel->routes(function () {
            Route::get('email-notifications', [AdminController::class, 'index'])->name('email-notifications');
            Route::get('email-notifications/create', [AdminController::class, 'create'])->name('email-notifications.create');
            Route::get('email-notifications/{key}/edit', [AdminController::class, 'edit'])->name('email-notifications.edit');
            Route::post('email-notifications', [AdminController::class, 'action'])->middleware([RefuseImpersonation::class, 'throttle:60,1'])->name('email-notifications.action');
        });
        $panel->bundle(PluginBundle::make('notifications')->named('Email notifications')->publishedFrom(dirname(__DIR__).'/dist', public_path('vendor/sunrice-notifications'))->module('admin.js')->style('admin.css')->pages('Notifications/'));
    }
}
