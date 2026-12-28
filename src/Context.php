<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Closure;
use RuntimeException;
use Sunrice\Admin\Panel;

/** Override in multi-tenant hosts. Jobs must restore and finally release the tenant. */
class Context
{
    public function tenant(): string
    {
        return 'single';
    }

    public function scope(): string
    {
        $tenant = $this->tenant();
        if (trim($tenant) === '') {
            throw new RuntimeException('Missing notification tenant.');
        }

        return hash('sha256', $tenant);
    }

    public function run(string $tenant, Closure $callback): void
    {
        if ($tenant !== $this->tenant()) {
            throw new RuntimeException('Invalid notification tenant.');
        }
        $callback();
    }

    public function roles(): array
    {
        return config('sunrice-notifications.roles', []);
    }

    public function addresses(string $role): iterable
    {
        $panel = app(Panel::class);

        return $panel->getUserModel()::query()->whereHas('roles', fn ($query) => $query->where('name', $role)->where('guard_name', $panel->getGuard()))->limit(100)->pluck('email');
    }

    public function brand(): array
    {
        if (app()->bound(Panel::class)) {
            $brand = app(Panel::class)->mailBrand();

            return ['name' => $brand->name, 'logo' => $brand->logo];
        }

        return ['name' => config('app.name'), 'logo' => null];
    }
}
