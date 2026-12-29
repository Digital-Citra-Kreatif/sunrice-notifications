# Sunrice Notifications

Laravel 13 email automation for PHP 8.4+ with ext-dom. Sunrice Admin is optional. The engine uses Laravel mail, database, encryption and queues. No Account or Commerce listener is installed.

[English editor](docs/editor-en.png) · [Editor bahasa Indonesia](docs/editor-id.png)

## Try it locally

The `dev-main` branch alias is `0.1.x-dev` for consumers testing `^0.1@dev`. Use this checkout as a Composer path repository for `sunrice/notifications` in your application. Run `php artisan migrate` with an application key configured. Package discovery loads the provider and migrations. In your application service provider’s `boot` method, register events once on every web, console and worker process.

```php
use Sunrice\Notifications\BookingConfirmed;
use Sunrice\Notifications\Registry;

app(Registry::class)->register(BookingConfirmed::definition());
```

Use an isolated local database. This example runs in Tinker with a fake mailer and a synchronous queue. Use a fresh reference for each new booking.

```php
use Illuminate\Support\Facades\Mail;
use Sunrice\Notifications\{BookingConfirmed, Engine, Letter};

config(['queue.default' => 'sync']);
Mail::fake();
$booking = new BookingConfirmed('ST-204', 'Ayu', 'ayu@example.org', locale: 'id');
event($booking);
app(Engine::class)->dispatch('studio.booking.confirmed', $booking);
Mail::assertSentCount(1);
Mail::assertSent(Letter::class, fn ($mail) => str_contains($mail->render(), 'Sampai jumpa, Ayu!'));
```

The two calls demonstrate alternative entry points. The same occurrence and destination deduplicate. See [the complete example](src/BookingConfirmed.php) and [integration tests](tests/EngineTest.php).

## Register a definition

- Choose a unique dotted event key. Set `listener` to the Laravel event class or leave it null for direct dispatch. Supply a stable occurrence ID with `identity`. Use a new occurrence ID when the same entity can legitimately trigger another delivery.
- Declare every variable in `types` as `text`, `number` or `boolean`. Both `sample` and the `values` callback must match exactly. Only pass synthetic sample data. Project trusted source objects into explicitly chosen scalars. Keep credentials, signed URLs, tokens and private attributes out of definitions. Never capture request or tenant state in the singleton registry.
- Provide named `recipients` closures returning iterables of email strings. Named `attachments` closures return a pair of filename and bytes, with 5 MiB total per message. The developer is responsible for tenant ownership and intended audience. Every enabled provider and field must be safe for every permitted destination on this event.
- Supply subject, preheader, heading and HTML body under each language key in `messages`. The locale callback can choose the recipient language, otherwise the application locale applies. The first configured language is the fallback. An event produces one language per occurrence. Supply separate events for different audiences when needed.
- Set `system: true` for an enabled built-in notification. The first recipient is selected unless `defaultRecipients` is supplied. Set `defaultFiles` to add files by default. A locked system notification skips all stored overrides and disallows custom rules on its event. Use `Store::save(null, $rule)` for trusted programmatic creation from `$definition->defaults()`. Application callers must enforce their own authorization. System keys are `system:<event>`, custom keys are UUIDs.
- A rule matches all or any of its comparisons. Text supports exact equality, inequality and case-sensitive containment. Numbers add ordering. Booleans support equality and inequality. An empty list always matches. Keep event schemas compatible with saved rules when deploying changes.

## Custom delivery

Set `providersOnly: true` to restrict an event to its named recipient providers, even for users with routing permission. The [editor](docs/providers-only-id.png) hides roles and direct addresses. Clear these fields on existing rules before enabling the restriction. Save and dispatch reject nonempty lists, including stale settings. Opening a stale rule in the editor clears those fields in the draft.

An optional `deliver` closure receives `(object $source, string $ruleId, array $rule, array $values, string $locale, array $uniqueAddresses)`. Dispatch calls it synchronously once per enabled matching rule with recipients. Addresses are validated, lowercased and deduplicated within that rule. The return value is ignored. Preview and test use the normal sample renderer only.

The callback replaces rendering, attachment generation and snapshot creation. Treat rule content as untrusted. Enforce tenant ownership, escape substitutions and use only approved files and destinations. Repeated dispatch calls the callback again. If using your own transport, persist work transactionally, send after commit, restore tenant context in workers, deduplicate by tenant, event, occurrence, rule and address, and maintain your own history and safe retry policy.

To reuse the package queue, register `prepare` on every process and call the following from trusted application code for each resolved address inside the business transaction.

```php
$inserted = app(Engine::class)->enqueue($rule['event'], $identity, $ruleId, $address, $payload);
```

Use the same stable occurrence identity as the definition. This API trusts the caller to authorize the recipient and supply a serializable array of safe data. It returns true for a new encrypted snapshot and false for a duplicate. The normal after-commit job, history and retry rules apply.

Under the restored tenant, `prepare(array $payload, string $address): ?Closure` checks current eligibility and builds a synchronous sender. Preparation may run more than once and must never send. Missing handlers or preparation exceptions leave a failed snapshot for retry. Return null to skip permanently and erase the snapshot. Otherwise the worker claims the row and erases its snapshot before invoking the zero-argument sender. Normal completion records sent. Throw on unsuccessful or ambiguous handoff to record uncertain. Keep sensitive data out of logs and support older queued payloads across deployments.

## Sunrice Admin

The editor requires `sunrice/admin` 0.8.22 or later for impersonation detection. Upgrade older Admin installations before or alongside Notifications. The Laravel engine works without Admin.

Add `$panel->plugin(\Sunrice\Notifications\NotificationsPlugin::make())` in the panel provider and run `php artisan sunrice:assets`. The checked-in bundle uses the panel’s React, Inertia, page header, controls and rich-text editor. Open **Settings → Email notifications**. New rules and duplicates start inactive. Select the event before editing because switching events restores that event’s defaults. Click a tag to insert it in the last focused field. Preview uses the selected language and sample values. Test sends go only to the signed-in editor without attachments.

**Panduan singkat** — Buka **Pengaturan → Notifikasi email**, lalu pilih **Buat notifikasi**. Pilih pemicu, tentukan penerima, dan tambahkan kondisi jika diperlukan. Letakkan kursor di dalam pesan lalu klik tag untuk menyisipkan data. Periksa setiap bahasa melalui **Pratinjau**. Pilih **Kirim uji coba** untuk menerima contoh di alamat email Anda. Aktifkan notifikasi dan pilih **Simpan notifikasi**.

| Permission | Access |
| --- | --- |
| notifications.manage | Open the editor, manage rules, choose registered providers and preview |
| notifications.route | View or change rules with explicit addresses or roles |
| notifications.test | Send samples to your own address |
| notifications.history | See the latest 100 deliveries for this tenant |
| notifications.retry | Retry pending or failed deliveries with history access |

Every action requires manage access. Grant these privileged permissions only to trusted staff. Set `sunrice-notifications.roles` to an explicit list of permitted staff role names. The default panel resolver filters by guard and takes up to 100 users per role. Outside Sunrice, override `Context::roles()` and `addresses()` to enable roles.

### Access and upgrading from v0.1.0

Starting with v0.1.1 the default administrator wildcard excludes `notifications.*`. Super admins retain their usual access. Grant specific permissions through **Administration → Roles** or a separate staff role. The exclusion takes precedence over other patterns in the administrator role’s seed definition. It does not override stored grants or host authorization policies. During impersonation, authorized users can open the editor, but every editor POST is blocked, including previews, tests and retries.

**Existing installations keep all previous grants.** If your application caches routes, run `php artisan route:cache` after upgrading to apply the new middleware. Before reopening the editor, review the administrator role in **Administration → Roles**. Remove only unintended grants from the five permissions above. Check other roles and direct user grants too. If you normally run `php artisan sunrice:roles`, it lists permissions outside the defaults and keeps them. This command can also add missing default permissions across the panel. Verify access with a regular administrator and a designated editor.

The frame uses the panel mail brand when available, otherwise the application name. Override `Context::brand()` for a trusted name and logo or place trusted Blade overrides under `resources/views/vendor/sunrice-notifications`. Admin HTML is rebuilt from formatting elements with all attributes removed. Links, images and executable markup are excluded. Substitution escapes scalar values and never compiles user text as Blade.

## Operations

Use a persistent queue and run `php artisan queue:work`. Run dispatch in the same default database transaction as the business change. Rendering, recipient resolution and attachment generation happen before commit. The encrypted delivery snapshot and encrypted rule settings use the app key. After commit an encrypted job carries only a tenant key and delivery UUID. Editing or disabling a rule affects future events. Jobs use the original snapshot.

**Multi-tenant hosts must bind a scoped subclass of Context before use.** The default is single-site. Resolve a stable tenant ID from trusted application state and fail if missing. Override `run($tenant, $callback)` to enter the validated tenant, invoke the callback and restore prior state in a finally block. Include any tenant-specific database, mailer and user scopes. Use tenant-scoped user queries or override role resolution. Do not take the tenant from the editor. The worker checks the active tenant and snapshot identity again.

An atomic database claim clears the snapshot before handing mail to the transport. Pending rows can be queued again after an enqueue failure. A failed preflight retains the encrypted snapshot for retry after repair. A transport error becomes uncertain. A crashed worker can leave a sending row. Investigate both with the provider and never automatically replay either. Sent means the transport accepted the message. The unique fingerprint covers tenant, event, occurrence, rule and normalized address. Preserve rows for the deduplication period. Pruning or key rotation affects deduplication. Monitor stale pending and failed rows and apply a retention policy for encrypted payloads. Keep application request logs, mail listeners and third-party diagnostics free of email content.

## Account security boundary

Never register a reset or OTP event. Account owns identity verification, fixed recipient selection, issuance, expiration, throttling and the final plain text. Construct `Transactional` with a dedicated synchronous Symfony transport and trusted sender. Use a private transport without logging, listeners, retries, failover or address rewriting. Call `send($accountEmail, $subject, $plainText)` once after commit. It bypasses the registry, Laravel mail events, templates, queue and delivery history. Exceptions are discarded and a false result must be treated as unconfirmed. Do not log arguments or replay a secret. Use Account’s normal issuance flow if a new message is needed. The host is responsible for secure transport configuration. This package does not migrate Account or Commerce.

## Development

Run `composer install`, `composer test` and `vendor/bin/pint --test src database tests`. Testbench uses SQLite in memory with transactional rollback. Tests fake mail or use a mock transport. Rebuild the panel bundle with `npm ci && npm run build`. Screenshots use the compiled Sunrice panel in headless Chromium with sample Inertia props and the real booking definition. The provider-only screenshot uses the same sample with restricted routing.
