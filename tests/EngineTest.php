<?php

declare(strict_types=1);

namespace Sunrice\Notifications\Tests;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use Sunrice\Notifications\AdminController;
use Sunrice\Notifications\BookingConfirmed;
use Sunrice\Notifications\Context;
use Sunrice\Notifications\Definition;
use Sunrice\Notifications\Deliver;
use Sunrice\Notifications\Engine;
use Sunrice\Notifications\Letter;
use Sunrice\Notifications\NotificationsServiceProvider;
use Sunrice\Notifications\Registry;
use Sunrice\Notifications\Rules;
use Sunrice\Notifications\Store;
use Sunrice\Notifications\Transactional;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mailer\Transport\TransportInterface;

final class EngineTest extends TestCase
{
    use RefreshDatabase;

    // Keep the in-memory schema between tests. RefreshDatabase rolls back each transaction.
    protected function setUpInteractsWithMigrations(): void {}

    protected function tearDownInteractsWithMigrations(): void {}

    protected function getPackageProviders($app)
    {
        return [NotificationsServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set(['app.key' => str_repeat('x', 32), 'database.default' => 'testing', 'queue.default' => 'sync', 'mail.default' => 'array']);
    }

    private function start(bool $locked = false): BookingConfirmed
    {
        Mail::fake();
        app(Registry::class)->register(BookingConfirmed::definition($locked));

        return new BookingConfirmed('AB123', '<img src=x>', 'ayu@example.org', locale: 'id');
    }

    public function test_event_to_mail(): void
    {
        $booking = $this->start();
        DB::transaction(function () use ($booking) {
            event($booking);
            Mail::assertNothingSent();
        });
        app(Engine::class)->dispatch('studio.booking.confirmed', $booking);
        Mail::assertSentCount(1);
        Mail::assertSent(Letter::class, function ($mail) {
            $body = $mail->render();
            self::assertStringContainsString('&lt;img src=x&gt;', $body);
            self::assertStringContainsString('<strong>2 kursi</strong>', $body);

            return $mail->hasTo('ayu@example.org') && $mail->subject === 'Reservasi AB123 sudah dikonfirmasi';
        });
        $this->assertDatabaseHas('sn_deliveries', ['status' => 'sent', 'payload' => null]);
    }

    public function test_rollback(): void
    {
        $booking = $this->start();
        DB::beginTransaction();
        event($booking);
        DB::rollBack();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('sn_deliveries', 0);
    }

    public function test_rules_and_files(): void
    {
        $booking = $this->start();
        $rule = BookingConfirmed::definition()->defaults();
        $rule['files'] = ['receipt'];
        $rule['addresses'] = ['AYU@example.org', 'team@example.org'];
        $rule['conditions'] = [['field' => 'paid', 'op' => '=', 'value' => true], ['field' => 'seats', 'op' => '>', 'value' => 3]];
        $rule['messages']['id']['body'] = '<p onclick="alert()">{name}</p><script>alert()</script>';
        $store = app(Store::class);
        $store->save('system:'.$rule['event'], $rule);
        event($booking);
        Mail::assertNothingSent();
        $rule['match'] = 'any';
        $store->save('system:'.$rule['event'], $rule);
        event($booking);
        Mail::assertSentCount(2);
        Mail::assertSent(Letter::class, fn ($m) => $m->hasTo('team@example.org') && $m->hasAttachedData('AB123', 'receipt.txt') && ! str_contains($m->render(), 'alert'));
    }

    public function test_lock(): void
    {
        $this->start(true);
        $this->expectException(HttpException::class);
        app(Store::class)->save(null, BookingConfirmed::definition()->defaults());
    }

    public function test_unknown_tag(): void
    {
        $event = BookingConfirmed::definition();
        $rule = $event->defaults();
        $rule['messages']['en']['subject'] = '{user.password}';
        $this->expectException(\InvalidArgumentException::class);
        Rules::check($event, $rule);
    }

    private function custom(?\Closure $deliver = null, ?\Closure $prepare = null): array
    {
        $base = BookingConfirmed::definition();
        $event = new Definition(
            'test.custom', 'Custom', $base->types, $base->sample, $base->values, $base->identity,
            ['guest' => fn ($b) => [$b->email, strtoupper($b->email), 'B@example.org'], 'empty' => fn () => []],
            $base->messages, attachments: ['receipt' => fn () => self::fail('Unexpected file generation')],
            locale: $base->locale, providersOnly: true, deliver: $deliver, prepare: $prepare,
        );
        app(Registry::class)->register($event);
        self::assertTrue($event->editor()['providersOnly']);

        return [...$event->defaults(), 'enabled' => true];
    }

    public function test_provider_only_rejects_saved_and_stale_routes(): void
    {
        $this->admin(['notifications.manage', 'notifications.route']);
        config(['sunrice-notifications.roles' => ['staff']]);
        $rule = $this->custom(fn () => self::fail('Unexpected delivery'));
        $store = app(Store::class);
        $id = $store->save(null, $rule);
        foreach (['addresses' => ['a@example.org'], 'roles' => ['staff']] as $field => $items) {
            $bad = [...$rule, $field => $items];
            $this->postJson('/actions', ['action' => 'save', 'key' => $id, 'rule' => $bad])->assertUnprocessable();
            $store->table('sn_rules')->where('key', $id)->update(['settings' => encrypt($bad)]);
            try {
                app(Engine::class)->dispatch('test.custom', new BookingConfirmed('ABC', 'Ayu', 'a@example.org'));
                self::fail('Stale route accepted');
            } catch (\InvalidArgumentException) {
                Mail::assertNothingSent();
            }
        }
    }

    public function test_custom_delivery_only_runs_for_live_matching_nonempty_rules(): void
    {
        $this->admin(['notifications.manage', 'notifications.test']);
        $calls = [];
        $rule = $this->custom(function (...$args) use (&$calls) {
            $calls[] = $args;

            return false;
        });
        $rule['files'] = ['receipt'];
        foreach (['preview', 'test'] as $action) {
            $this->postJson('/actions', compact('action', 'rule'))->assertSuccessful();
        }
        self::assertSame([], $calls);
        $store = app(Store::class);
        $store->save(null, [...$rule, 'to' => ['empty']]);
        $store->save(null, [...$rule, 'conditions' => [['field' => 'paid', 'op' => '=', 'value' => false]]]);
        $store->save(null, [...$rule, 'enabled' => false]);
        $ids = [$store->save(null, $rule), $store->save(null, $rule)];
        $source = new BookingConfirmed(str_repeat('x', 1000), 'Ayu', 'A@example.org', locale: 'id');
        app(Engine::class)->dispatch('test.custom', $source);
        self::assertEqualsCanonicalizing($ids, array_column($calls, 1));
        foreach ($calls as $call) {
            self::assertSame([$source, $call[1], $store->rules()[$call[1]], (BookingConfirmed::definition()->values)($source), 'id', ['a@example.org', 'b@example.org']], $call);
        }
        Mail::assertSentCount(1);
        $this->assertDatabaseCount('sn_deliveries', 0);
    }

    public function test_custom_queue_tenant_claim_and_deduplication(): void
    {
        Queue::fake();
        $context = $this->tenantContext();
        $steps = [];
        $this->custom(prepare: function ($payload, $address) use ($context, &$steps) {
            $steps[] = [$context->tenant(), $payload, $address];

            return function () use (&$steps) {
                $steps[] = DB::table('sn_deliveries')->first(['status', 'payload']);
            };
        });
        $engine = app(Engine::class);
        self::assertTrue($engine->enqueue('test.custom', '1', 'rule', 'A@example.org', ['private-data']));
        self::assertFalse($engine->enqueue('test.custom', '1', 'rule', 'a@example.org', []));
        $row = DB::table('sn_deliveries')->first();
        self::assertStringNotContainsString('private-data', serialize($row));
        $context->key = 'two';
        (new Deliver('two', $row->id))->handle($context);
        self::assertSame([], $steps);
        $job = new Deliver('one', $row->id);
        $job->handle($context);
        $job->handle($context);
        self::assertSame('two', $context->key);
        self::assertCount(2, $steps);
        self::assertSame(['one', ['private-data'], 'a@example.org'], $steps[0]);
        self::assertSame(['status' => 'sending', 'payload' => null], (array) $steps[1]);
        $this->assertDatabaseHas('sn_deliveries', ['status' => 'sent']);
        Queue::assertPushed(Deliver::class, 1);
    }

    public function test_custom_queue_retry_skip_and_uncertain(): void
    {
        Mail::fake();
        $registry = app(Registry::class);
        $this->custom(prepare: fn ($payload) => $payload ? fn () => throw new \RuntimeException('private') : null);
        $engine = app(Engine::class);
        DB::beginTransaction();
        $engine->enqueue('test.custom', '1', 'rule', 'a@example.org', []);
        $this->assertDatabaseHas('sn_deliveries', ['status' => 'pending']);
        app()->instance(Registry::class, new Registry);
        DB::commit();
        $row = DB::table('sn_deliveries')->sole();
        self::assertSame('failed', $row->status);
        self::assertNotNull($row->payload);
        app()->instance(Registry::class, $registry);
        $engine->retry($row->id);
        $this->assertDatabaseHas('sn_deliveries', ['status' => 'skipped', 'payload' => null]);
        $engine->enqueue('test.custom', '2', 'rule', 'a@example.org', ['send']);
        $this->assertDatabaseHas('sn_deliveries', ['status' => 'uncertain', 'payload' => null]);
        Mail::assertNothingSent();
        $this->expectException(HttpException::class);
        $engine->retry($row->id);
    }

    private function tenantContext(): Context
    {
        $context = new class extends Context
        {
            public string $key = 'one';

            public function tenant(): string
            {
                return $this->key;
            }

            public function run(string $tenant, \Closure $callback): void
            {
                $old = $this->key;
                try {
                    $this->key = $tenant;
                    $callback();
                } finally {
                    $this->key = $old;
                }
            }
        };
        app()->instance(Context::class, $context);

        return $context;
    }

    public function test_job_isolation(): void
    {
        $context = $this->tenantContext();
        Queue::fake();
        event($this->start());
        $row = DB::table('sn_deliveries')->first();
        self::assertStringNotContainsString('ayu', serialize($row));
        $context->key = 'two';
        (new Deliver('two', $row->id))->handle($context);
        Mail::assertNothingSent();
        Queue::assertPushed(Deliver::class, function ($job) use ($context) {
            $job->handle($context);
            $job->handle($context);

            return $context->key === 'two' && ! str_contains(serialize($job), 'ayu');
        });
        Mail::assertSentCount(1);
    }

    private function admin(array $permissions): array
    {
        $this->start();
        Route::post('/actions', [AdminController::class, 'action']);
        $this->actingAs(new GenericUser(['id' => 1, 'email' => 'editor@example.org']));
        Gate::before(fn ($user, $ability) => in_array($ability, $permissions, true));

        return BookingConfirmed::definition()->defaults();
    }

    public function test_strict_allowlists(): void
    {
        $rule = $this->admin(['notifications.manage', 'notifications.route']);
        foreach ([
            ['files' => ['../../.env']],
            ['to' => ['someone@example.org']],
            ['roles' => ['unspecified']],
            ['conditions' => [['field' => 'paid', 'op' => '=', 'value' => 'false']]],
            ['conditions' => [['field' => 'seats', 'op' => 'contains', 'value' => 1]]],
            ['messages' => ['en' => ['subject' => '{user.password}']]],
        ] as $patch) {
            $this->postJson('/actions', ['action' => 'save', 'rule' => array_replace_recursive($rule, $patch)])->assertUnprocessable();
        }
        $this->expectException(\InvalidArgumentException::class);
        Rules::values(BookingConfirmed::definition(), [...BookingConfirmed::definition()->sample, 'user' => (object) ['password' => 'hidden']]);
    }

    public function test_permissions(): void
    {
        $rule = $this->admin(['notifications.manage']);
        $this->postJson('/actions', ['action' => 'test', 'rule' => $rule])->assertForbidden();
        $this->postJson('/actions', ['action' => 'retry', 'key' => 'missing'])->assertForbidden();
        $rule['addresses'] = ['team@example.org'];
        $this->postJson('/actions', ['action' => 'save', 'rule' => $rule])->assertForbidden();
        $id = app(Store::class)->save(null, $rule);
        $rule['addresses'] = [];
        $this->postJson('/actions', ['action' => 'save', 'rule' => $rule, 'key' => $id])->assertForbidden();
        $this->postJson('/actions', ['action' => 'delete', 'key' => $id])->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_admin_edit_preview_and_test(): void
    {
        $rule = $this->admin(['notifications.manage', 'notifications.test']);
        $rule['messages']['en']['preheader'] = '';
        $rule['messages']['en']['body'] = '<p>Welcome {name}</p>';
        $this->postJson('/actions', ['action' => 'preview', 'rule' => $rule])->assertOk()->assertSee('Welcome Ayu');
        $this->postJson('/actions', ['action' => 'test', 'rule' => $rule])->assertNoContent();
        Mail::assertSent(Letter::class, fn ($mail) => $mail->hasTo('editor@example.org') && count($mail->to) === 1);
        $id = $this->postJson('/actions', ['action' => 'save', 'rule' => $rule])->assertOk()->json('key');
        $rule['enabled'] = false;
        $this->postJson('/actions', ['action' => 'save', 'rule' => $rule, 'key' => $id])->assertOk();
        self::assertFalse(app(Store::class)->rules()[$id]['enabled']);
        $this->postJson('/actions', ['action' => 'delete', 'key' => $id])->assertNoContent();
        $this->assertDatabaseCount('sn_rules', 0);
    }

    public function test_retry_before_handoff_only(): void
    {
        Queue::fake();
        event($this->start());
        $row = DB::table('sn_deliveries')->first();
        DB::table('sn_deliveries')->update(['payload' => 'corrupt']);
        $job = new Deliver('single', $row->id);
        $job->handle(app(Context::class));
        $this->assertDatabaseHas('sn_deliveries', ['status' => 'failed']);
        DB::table('sn_deliveries')->update(['payload' => $row->payload]);
        app(Engine::class)->retry($row->id);
        $job->handle(app(Context::class));
        Mail::assertSentCount(1);
        $this->expectException(HttpException::class);
        app(Engine::class)->retry($row->id);
    }

    public function test_transport_error_cannot_be_replayed(): void
    {
        Queue::fake();
        event($this->start());
        $row = DB::table('sn_deliveries')->first();
        Mail::swap(new class
        {
            public function to($address)
            {
                return $this;
            }

            public function send($mail)
            {
                throw new \RuntimeException('do not log this address');
            }
        });
        (new Deliver('single', $row->id))->handle(app(Context::class));
        $this->assertDatabaseHas('sn_deliveries', ['status' => 'uncertain', 'payload' => null]);
        $this->expectException(HttpException::class);
        app(Engine::class)->retry($row->id);
    }

    public function test_tenant_rules_and_history(): void
    {
        $context = new class extends Context
        {
            public string $key = 'one';

            public function tenant(): string
            {
                return $this->key;
            }

            public function roles(): array
            {
                return ['manager'];
            }

            public function addresses(string $role): iterable
            {
                return ['manager@example.org'];
            }
        };
        app()->instance(Context::class, $context);
        $booking = $this->start();
        $rule = BookingConfirmed::definition()->defaults();
        $rule['roles'] = ['manager'];
        $rule['to'] = [];
        $store = app(Store::class);
        $store->save('system:'.$rule['event'], $rule);
        event($booking);
        Mail::assertSent(Letter::class, fn ($m) => $m->hasTo('manager@example.org'));
        $context->key = 'two';
        self::assertSame(0, $store->table('sn_deliveries')->count());
        event($booking);
        Mail::assertSent(Letter::class, fn ($m) => $m->hasTo('ayu@example.org'));
        Mail::assertSentCount(2);
    }

    public function test_private_transport_never_persists(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects(self::once())->method('send')->with(self::callback(fn ($m) => $m->getTo()[0]->getAddress() === 'ayu@example.org' && count($m->getTo()) === 1))->willThrowException(new \RuntimeException('secret'));
        $service = new Transactional($transport, 'hello@example.org');
        self::assertFalse($service->send('ayu@example.org', 'Sign in', 'secret'));
        $this->assertDatabaseCount('sn_deliveries', 0);
    }

    public function test_definition_without_labels_stays_readable(): void
    {
        $base = BookingConfirmed::definition();
        $event = new Definition('test.plain', 'Plain', ['form_id' => 'number', 'panel_url' => 'text', 'guest.name' => 'text'], [], $base->values, $base->identity, ['submission_viewers' => fn () => []], $base->messages);
        $editor = $event->editor();
        $this->assertSame([
            'fields' => ['form_id' => 'Form ID', 'panel_url' => 'Panel URL', 'guest.name' => 'Guest name'],
            'recipients' => ['submission_viewers' => 'Submission viewers'],
            'attachments' => [],
        ], $editor['labels']);
        $this->assertSame([], $editor['choices']);
        $this->assertSame(['submission_viewers'], $editor['recipients']);
        $this->assertStringContainsString('Each one that matches is sent', $editor['overlap']);
    }

    public function test_labels_and_choices_follow_the_panel_language(): void
    {
        $base = BookingConfirmed::definition();
        $event = new Definition(
            'test.labels', fn () => app()->getLocale() === 'id' ? 'Kiriman' : 'Submission', ['form' => 'number', 'kind' => 'text'], [], $base->values, $base->identity,
            ['guest' => fn () => []], $base->messages, deliver: fn () => null,
            fieldLabels: ['form' => 'Guest name', 'kind' => fn () => 'Kind '.app()->getLocale()], recipientLabels: ['guest' => 'The guest who booked'],
            choices: ['form' => fn () => [4 => 'Contact', 2 => 'Private event'], 'kind' => ['1' => 'One'], 'unknown' => ['x' => 'X']],
        );
        $english = $event->editor();
        $this->assertSame('Submission', $english['label']);
        $this->assertSame(['form' => 'Guest name', 'kind' => 'Kind en'], $english['labels']['fields']);
        $this->assertSame(['form' => [['value' => 4, 'label' => 'Contact'], ['value' => 2, 'label' => 'Private event']], 'kind' => [['value' => '1', 'label' => 'One']]], $english['choices']);
        $this->assertStringContainsString('may send only one', $english['overlap']);

        app()->setLocale('id');
        $indonesian = $event->editor();
        $this->assertSame('Kiriman', $indonesian['label']);
        $this->assertSame('Kiriman', $indonesian['defaults']['name']);
        $this->assertSame(['form' => 'Nama tamu', 'kind' => 'Kind id'], $indonesian['labels']['fields']);
        $this->assertSame(['guest' => 'Tamu yang memesan'], $indonesian['labels']['recipients']);
        $this->assertStringContainsString('mungkin hanya satu', $indonesian['overlap']);
    }

    /** The exact shape 0.1.1 stored, written past the current code. */
    public function test_rule_stored_by_an_earlier_version_still_sends(): void
    {
        $booking = $this->start();
        $messages = BookingConfirmed::definition()->messages;
        $messages['id']['subject'] = 'Lama {reference}';
        $stored = ['event' => 'studio.booking.confirmed', 'name' => 'Old', 'enabled' => true, 'messages' => $messages, 'to' => ['guest'], 'roles' => [], 'addresses' => ['team@example.org'], 'files' => ['receipt'], 'match' => 'any', 'conditions' => [['field' => 'seats', 'op' => '>=', 'value' => 2]]];
        DB::table('sn_rules')->insert(['scope' => app(Context::class)->scope(), 'key' => 'system:studio.booking.confirmed', 'settings' => encrypt($stored)]);
        $this->assertSame([], Rules::errors(BookingConfirmed::definition(), $stored));
        event($booking);
        Mail::assertSentCount(2);
        Mail::assertSent(Letter::class, fn ($mail) => $mail->hasTo('team@example.org') && $mail->subject === 'Lama AB123');
        app(Store::class)->save('system:studio.booking.confirmed', $stored);
        $this->assertEquals($stored, app(Store::class)->rules()['system:studio.booking.confirmed']);
    }

    public function test_errors_name_the_field_in_plain_words(): void
    {
        $event = BookingConfirmed::definition();
        $rule = [...$event->defaults(), 'name' => ' ', 'to' => [], 'conditions' => [
            ['field' => 'seats', 'op' => '>', 'value' => ''], ['field' => 'seats', 'op' => 'contains', 'value' => 1], ['field' => 'gone', 'op' => '=', 'value' => 1],
        ]];
        $rule['messages']['en']['subject'] = '';
        $rule['messages']['en']['heading'] = 'Hi {nope}';
        $rule['messages']['id']['body'] = '<p>{ name }</p>';
        $this->assertSame([
            'name' => 'Enter a name.',
            'to' => 'Choose at least one recipient.',
            'conditions.0.value' => 'Enter a number.',
            'conditions.1.op' => 'Choose from the list.',
            'conditions.2.field' => 'Choose from the list.',
            'messages.en.subject' => 'Enter a subject.',
            'messages.en.heading' => '{nope} isn’t available for this event. Use “Insert data” to pick one that is.',
            'messages.id.body' => 'Curly brackets only work around data, such as {name}. Remove the others.',
        ], Rules::errors($event, $rule));

        app()->setLocale('id');
        $errors = Rules::errors($event, [...$rule, 'to' => ['guest'], 'addresses' => ['ok@example.org', 'salah']]);
        $this->assertSame('“salah” bukan alamat email yang benar.', $errors['addresses.1']);
        $this->assertSame('Isi namanya.', $errors['name']);
        $this->assertSame('{nope} tidak tersedia untuk pemicu ini. Pilih data yang ada lewat “Sisipkan data”.', $errors['messages.en.heading']);
        $this->assertSame(['rule'], array_keys(Rules::errors($event, [...$rule, 'extra' => 1])));
    }
}
