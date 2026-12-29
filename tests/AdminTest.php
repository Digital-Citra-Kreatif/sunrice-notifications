<?php

declare(strict_types=1);

namespace Sunrice\Notifications\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Orchestra\Testbench\Attributes\ResetRefreshDatabaseState;
use Orchestra\Testbench\TestCase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Sunrice\Admin\Actions\Permissions\SeedRoles;
use Sunrice\Admin\AdminServiceProvider;
use Sunrice\Admin\Assets\AdminAssets;
use Sunrice\Admin\Panel;
use Sunrice\Admin\PanelProvider;
use Sunrice\Notifications\BookingConfirmed;
use Sunrice\Notifications\NotificationsPlugin;
use Sunrice\Notifications\NotificationsServiceProvider;
use Sunrice\Notifications\Registry;

final class Staff extends User
{
    use HasRoles;

    protected $table = 'users';
}

final class StaffPanel extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->path('admin')->plugin(NotificationsPlugin::make());
    }
}

#[ResetRefreshDatabaseState]
final class AdminTest extends TestCase
{
    use RefreshDatabase;

    // Keep the in-memory schema between tests. RefreshDatabase rolls back each transaction.
    protected function setUpInteractsWithMigrations(): void {}

    protected function tearDownInteractsWithMigrations(): void {}

    private const URL = '/admin/email-notifications';

    protected function getPackageProviders($app): array
    {
        return [AdminServiceProvider::class, NotificationsServiceProvider::class, StaffPanel::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.key' => str_repeat('x', 32),
            'auth.providers.users.model' => Staff::class,
            'database.default' => 'testing',
            'mail.default' => 'array',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->app->make('migrator')->path(base_path('migrations'));
    }

    private function staff(string $role): Staff
    {
        $user = Staff::forceCreate(['name' => $role, 'email' => $role.'@example.org', 'password' => 'unused']);

        return $user->assignRole($role);
    }

    public function test_role_defaults_and_explicit_grants(): void
    {
        $seed = app(SeedRoles::class);
        $seed->handle();
        $admin = $this->staff('administrator');
        $super = $this->staff('super-admin');
        $this->assertTrue($admin->can(Panel::ACCESS));
        foreach (['manage', 'route', 'test', 'history', 'retry'] as $ability) {
            $this->assertFalse($admin->can('notifications.'.$ability));
            $this->assertTrue($super->can('notifications.'.$ability));
        }
        $this->actingAs($admin)->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, ['action' => 'save'])->assertForbidden();

        Role::findByName('administrator')->givePermissionTo('notifications.manage');
        $seed->handle();
        $this->assertContains('notifications.manage', $seed->extras()['administrator']);
        $this->actingAs($admin->fresh())->get(self::URL, ['X-Inertia' => 'true', 'X-Inertia-Version' => AdminAssets::inertiaVersion(app(Panel::class))])
            ->assertOk()->assertJsonPath('component', 'Notifications/Builder')
            ->assertJsonPath('props.can.test', false);
    }

    public function test_impersonated_editor_cannot_post(): void
    {
        Mail::fake();
        app(SeedRoles::class)->handle();
        $target = $this->staff('administrator');
        $target->givePermissionTo(['notifications.manage', 'notifications.history', 'notifications.retry', 'notifications.test']);
        $definition = BookingConfirmed::definition();
        app(Registry::class)->register($definition);
        $rule = $definition->defaults();
        $this->actingAs($target)->postJson(self::URL, ['action' => 'test', 'rule' => $rule])->assertNoContent();
        Mail::assertSentCount(1);
        Mail::fake();

        $this->actingAs($this->staff('super-admin'))->post("/admin/users/{$target->id}/actions/impersonate")->assertRedirect('/admin');
        $this->get(self::URL, ['X-Inertia' => 'true', 'X-Inertia-Version' => AdminAssets::inertiaVersion(app(Panel::class))])
            ->assertOk()->assertJsonPath('props.impersonation.by', 'super-admin')
            ->assertJsonPath('props.can.test', true);
        foreach (['save', 'delete', 'retry', 'test', 'preview'] as $action) {
            $this->postJson(self::URL, compact('action', 'rule'))->assertForbidden();
        }
        Mail::assertNothingSent();
    }
}
