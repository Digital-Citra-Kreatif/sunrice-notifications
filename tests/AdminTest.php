<?php

declare(strict_types=1);

namespace Sunrice\Notifications\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
use Sunrice\Notifications\Context;
use Sunrice\Notifications\Definition;
use Sunrice\Notifications\NotificationsPlugin;
use Sunrice\Notifications\NotificationsServiceProvider;
use Sunrice\Notifications\Registry;
use Sunrice\Notifications\Store;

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
            ->assertOk()->assertJsonPath('component', 'Notifications/Index')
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

    /** Signs in someone with the panel and only these notification permissions. */
    private function editor(string ...$abilities): Staff
    {
        app(SeedRoles::class)->handle();
        $staff = $this->staff('administrator');
        $staff->givePermissionTo(array_map(fn ($ability) => 'notifications.'.$ability, $abilities));
        $this->actingAs($staff);

        return $staff;
    }

    private function open(string $path = ''): TestResponse
    {
        return $this->get(self::URL.$path, ['X-Inertia' => 'true', 'X-Inertia-Version' => AdminAssets::inertiaVersion(app(Panel::class))]);
    }

    private function send(array $data): TestResponse
    {
        return $this->from(self::URL)->post(self::URL, $data, ['X-Inertia' => 'true', 'X-Inertia-Version' => AdminAssets::inertiaVersion(app(Panel::class))]);
    }

    private function rule(array $changes = []): array
    {
        app(Registry::class)->register($definition = BookingConfirmed::definition());

        return [...$definition->defaults(), ...$changes];
    }

    public function test_every_page_needs_manage_and_the_right_rule(): void
    {
        $rule = $this->rule();
        $key = app(Store::class)->save(null, [...$rule, 'name' => 'Mine']);
        $routed = app(Store::class)->save(null, [...$rule, 'name' => 'Routed', 'addresses' => ['team@example.org']]);
        $pages = ['', '/create', "/create?copy=$key", "/$key/edit", '/system:studio.booking.confirmed/edit'];

        app(SeedRoles::class)->handle();
        $staff = $this->staff('administrator');
        foreach ($pages as $page) {
            $this->get(self::URL.$page)->assertRedirect();
        }
        $this->actingAs($staff);
        foreach ($pages as $page) {
            $this->open($page)->assertForbidden();
        }

        $staff->givePermissionTo('notifications.manage');
        foreach ($pages as $page) {
            $this->open($page)->assertOk();
        }
        // Rules with addresses stay out of sight without the routing permission.
        $this->open()->assertJsonMissingPath("props.rules.$routed")->assertJsonPath("props.rules.$key.name", 'Mine')->assertDontSee('team@example.org');
        $this->open("/$routed/edit")->assertForbidden()->assertDontSee('team@example.org');
        $this->open("/create?copy=$routed")->assertForbidden();
        $this->open('/nope/edit')->assertNotFound();
        $this->open('/create?copy=nope')->assertNotFound();

        $staff->givePermissionTo('notifications.route');
        $this->open("/$routed/edit")->assertOk()->assertJsonPath('component', 'Notifications/Edit')->assertJsonPath('props.rule.addresses', ['team@example.org']);
        $this->open("/create?copy=$routed")->assertJsonPath('props.id', null)->assertJsonPath('props.rule.name', 'Routed (copy)')->assertJsonPath('props.rule.enabled', false);
    }

    public function test_locked_event_has_no_editor(): void
    {
        app(Registry::class)->register(BookingConfirmed::definition(true));
        $this->editor('manage');
        $this->open()->assertOk();
        $this->open('/system:studio.booking.confirmed/edit')->assertForbidden();
        $this->open('/create')->assertNotFound();
    }

    public function test_history_only_with_its_permission_and_without_personal_data(): void
    {
        $this->rule();
        DB::table('sn_deliveries')->insert(['id' => (string) Str::uuid(), 'scope' => app(Context::class)->scope(), 'fingerprint' => 'x', 'event' => 'studio.booking.confirmed', 'status' => 'failed', 'payload' => encrypt(['to' => 'guest@example.org']), 'created_at' => '2026-05-04 03:02:01', 'updated_at' => '2026-05-04 03:02:01']);
        $staff = $this->editor('manage');
        $this->open('?view=history')->assertJsonPath('props.view', 'rules')->assertJsonPath('props.history', []);
        $staff->givePermissionTo('notifications.history');
        $page = $this->open('?view=history')->assertJsonPath('props.view', 'history')->assertJsonPath('props.history.0.label', 'Booking confirmation')->assertJsonPath('props.history.0.created_at', '2026-05-04T03:02:01+00:00');
        $this->assertSame(['id', 'event', 'status', 'created_at', 'label'], array_keys($page->json('props.history.0')));
        $id = $page->json('props.history.0.id');
        $this->send(['action' => 'retry', 'key' => $id])->assertForbidden();
        $staff->givePermissionTo('notifications.retry');
        DB::table('sn_deliveries')->update(['status' => 'sent']);
        $this->send(['action' => 'retry', 'key' => $id])->assertRedirect(self::URL)->assertSessionHas('error');
        $this->postJson(self::URL, ['action' => 'retry', 'key' => $id])->assertStatus(409);
    }

    public function test_changes_from_the_panel_lead_somewhere_and_say_so(): void
    {
        $rule = $this->rule(['name' => 'Mine', 'enabled' => false]);
        $this->editor('manage');
        $created = $this->send(['action' => 'save', 'rule' => $rule])->assertSessionHas('success', 'Notification created. It stays off until you turn it on.');
        $key = (string) DB::table('sn_rules')->value('key');
        $created->assertRedirect(self::URL."/$key/edit");
        $this->send(['action' => 'save', 'key' => $key, 'rule' => [...$rule, 'enabled' => true]])->assertRedirect(self::URL)->assertSessionHas('success', 'Notification saved.');
        $this->assertTrue(app(Store::class)->rules()[$key]['enabled']);
        $this->send(['action' => 'save', 'key' => $key, 'rule' => [...$rule, 'addresses' => ['team@example.org']]])->assertForbidden();
        $this->send(['action' => 'test', 'rule' => $rule])->assertForbidden();
        $this->send(['action' => 'delete', 'key' => 'system:studio.booking.confirmed'])->assertForbidden();
        $this->send(['action' => 'delete', 'key' => $key])->assertRedirect(self::URL)->assertSessionHas('success', 'Notification deleted.');
        $this->assertArrayNotHasKey($key, app(Store::class)->rules());
    }

    public function test_errors_come_back_per_field(): void
    {
        $rule = $this->rule(['name' => '', 'conditions' => [['field' => 'seats', 'op' => '>', 'value' => '']]]);
        $this->editor('manage');
        foreach (['save', 'preview'] as $action) {
            $this->postJson(self::URL, compact('action', 'rule'))->assertUnprocessable()->assertJsonValidationErrors(['name' => 'Enter a name.', 'conditions.0.value' => 'Enter a number.']);
        }
        $this->send(['action' => 'save', 'rule' => $rule])->assertSessionHasErrors(['name' => 'Enter a name.', 'conditions.0.value' => 'Enter a number.']);
        $this->assertDatabaseCount('sn_rules', 0);

        // Only the data itself makes this subject empty.
        $base = BookingConfirmed::definition();
        app(Registry::class)->register($blank = new Definition('test.blank', 'Blank', ['note' => 'text'], ['note' => ' '], $base->values, $base->identity, $base->recipients, ['en' => ['subject' => '{note}', 'preheader' => '', 'heading' => 'Hi', 'body' => '<p>Hi</p>']]));
        $this->postJson(self::URL, ['action' => 'preview', 'rule' => $blank->defaults(), 'locale' => 'id'])->assertJsonValidationErrors(['messages.en.subject' => 'With its data filled in']);
    }

    /** Each text on the screens and in the messages, in the package's Indonesian or the panel's own. */
    public function test_every_text_has_an_indonesian_version(): void
    {
        $root = dirname(__DIR__);
        $read = fn (string $file) => json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $mine = $read($root.'/lang/id.json');
        $panel = $read(dirname((string) (new \ReflectionClass(AdminServiceProvider::class))->getFileName(), 2).'/lang/id.json');
        $code = implode('', array_map(file_get_contents(...), [...glob($root.'/resources/*.jsx'), ...glob($root.'/src/*.php')]));
        preg_match_all('/\b(?:t|__)\(\s*(["\'])(.*?)\1/s', $code, $found);
        $this->assertGreaterThan(80, count($found[2]));
        $this->assertSame([], array_values(array_diff(array_unique($found[2]), array_keys($mine), array_keys($panel))), 'Without a translation');
        $this->assertSame([], array_values(array_filter(array_keys($mine), fn ($text) => ! str_contains($code, $text))), 'No longer used');
        // One language file per app: a different word here would change the panel’s own screens.
        $this->assertSame([], array_diff_assoc(array_intersect_key($mine, $panel), $panel));
        foreach ($mine as $english => $indonesian) {
            preg_match_all('/:[a-z]+/', $english, $a);
            preg_match_all('/:[a-z]+/', $indonesian, $b);
            $this->assertEqualsCanonicalizing($a[0], $b[0], $english);
        }
    }
}
