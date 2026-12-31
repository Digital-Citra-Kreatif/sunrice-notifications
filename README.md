# Sunrice Notifications

Laravel 13 email automation for PHP 8.4+ with ext-dom. Sunrice Admin is optional. The engine uses Laravel mail, database, encryption and queues. No Account or Commerce listener is installed.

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
- Set `system: true` for an enabled built-in notification. The first recipient is selected unless `defaultRecipients` is supplied. Set `defaultFiles` to add files by default. A locked system notification skips all stored overrides and disallows custom rules on its event. Use `Store::save(null, $rule)` for trusted programmatic creation from `$definition->defaults()`. Application callers must enforce their own authorization. To refuse a save or delete over someone else’s change, pass what `Store::version($rule)` gave for the rule you read as the last argument of `save()` or `delete()`. A changed rule then throws a `ValidationException` for `version`. Without it, the last save wins. System keys are `system:<event>`, custom keys are UUIDs.
- A rule matches all or any of its comparisons. Text supports exact equality, inequality and case-sensitive containment. Numbers add ordering. Booleans support equality and inequality. An empty list always matches. Keep event schemas compatible with saved rules when deploying changes.

### Readable names in the editor

People see names, not keys. Without any labels a key is made readable: `form_id` shows as “Form ID”. These optional named arguments of `Definition` give better words. Stored rules and message text keep the keys and `{tags}`, so labels can be added or changed at any time.

```php
label: fn () => __('New submission'),
fieldLabels: ['form_id' => 'Form', 'name' => 'Customer name'],
recipientLabels: ['submission_viewers' => 'Staff who can see submissions'],
attachmentLabels: ['receipt' => 'Payment receipt'],
choices: ['form_id' => fn () => Form::pluck('title', 'id')->all()],
overlapLabel: 'Several active notifications use this event. Only the first in the list that matches is sent.',
```

- A label is a string or a closure. Strings go through `__()` with your application’s or package’s JSON language files. Closures run when a page opens, so both follow the panel language. `label` accepts a closure too.
- `choices` lists the values a field can have as `value => label`, or a closure returning that. Conditions then offer a list instead of a text box. It is only a help for the editor and never limits which values are accepted. Everyone with `notifications.manage` can read the choices, so scope them to the tenant and leave out private data.
- `overlapLabel` says what happens when several active notifications share one event. Set it when your `deliver` closure chooses between them. The default says that each matching one is sent, or for events with `deliver` that possibly only one is.

## Custom delivery

Set `providersOnly: true` to restrict an event to its named recipient providers, even for users with routing permission. The editor hides roles and direct addresses. Clear these fields on existing rules before enabling the restriction. Save and dispatch reject nonempty lists, including stale settings. Opening a stale rule in the editor clears those fields in the draft.

An optional `deliver` closure receives `(object $source, string $ruleId, array $rule, array $values, string $locale, array $uniqueAddresses)`. Dispatch calls it synchronously once per enabled matching rule with recipients. Addresses are validated, lowercased and deduplicated within that rule. The return value is ignored. Preview and test use the normal sample renderer only.

The callback replaces rendering, attachment generation and snapshot creation. Treat rule content as untrusted. Enforce tenant ownership, escape substitutions and use only approved files and destinations. Repeated dispatch calls the callback again. If using your own transport, persist work transactionally, send after commit, restore tenant context in workers, deduplicate by tenant, event, occurrence, rule and address, and maintain your own history and safe retry policy.

To reuse the package queue, register `prepare` on every process and call the following from trusted application code for each resolved address inside the business transaction.

```php
$inserted = app(Engine::class)->enqueue($rule['event'], $identity, $ruleId, $address, $payload);
```

Use the same stable occurrence identity as the definition. This API trusts the caller to authorize the recipient and supply a serializable array of safe data. It returns true for a new encrypted snapshot and false for a duplicate. The normal after-commit job, history and retry rules apply.

Under the restored tenant, `prepare(array $payload, string $address): ?Closure` checks current eligibility and builds a synchronous sender. Preparation may run more than once and must never send. Missing handlers or preparation exceptions leave a failed snapshot for retry. Return null to skip permanently and erase the snapshot. Otherwise the worker claims the row and erases its snapshot before invoking the zero-argument sender. Normal completion records sent. Throw on unsuccessful or ambiguous handoff to record uncertain. Keep sensitive data out of logs and support older queued payloads across deployments.

## Sunrice Admin

The editor requires `sunrice/admin` 0.8.33 or later. Upgrade older Admin installations before or alongside Notifications. The Laravel engine works without Admin.

The message toolbar uses `RichTextEditor` with `hideTools` to omit Link and Divider in every language. Images stay disabled. These controls mirror the formatting the server keeps when saving a template.

Add `$panel->plugin(\Sunrice\Notifications\NotificationsPlugin::make())` in the panel provider and run `php artisan sunrice:assets`. The checked-in bundle uses the panel’s own components, light and dark, in English and Indonesian. On a phone the lists show as cards.

The panel shares its Indonesian dictionary with other plugins. In the booking example, **Lunas** is the label for the `paid` condition. **Belum dipastikan** in delivery history means the mail server did not confirm delivery. The email may have arrived, so it is not retried automatically.

**Settings → Email notifications** has three screens:

- **The list** shows each notification with its event, conditions, recipients and an active switch. The row menu edits, duplicates or deletes. Built-in notifications can be turned off but not deleted. When a notification was changed since the list was opened, switching or deleting it does nothing yet: the list shows the change first. Search and an event filter appear once there are more than a few, and are kept in the address. When several active notifications share an event, the first one says how many, and a click on that says what happens. **Delivery history** is in the ⋮ menu.
- **The editor** has its own address per notification (`email-notifications/create` and `email-notifications/{key}/edit`). Required fields have a red `*`, mistakes are shown at the field, and leaving with unsaved changes asks first. When a colleague saved first, nothing is overwritten and everything typed stays: load theirs, or save yours anyway. **Insert data** adds a value such as the customer’s name, stored as its `{tag}`. The preview uses example data and the open language. **Send me a test** goes only to the signed-in person, without attachments. New notifications and copies start inactive.
- **Delivery history** lists the latest 100 emails with their event, time and status, and what the status means. Its filters are in the address too. Pending and failed emails can be tried again from the row. Recipients are not shown: they are only kept, encrypted, until the email is sent.

**Panduan singkat** — Buka **Pengaturan → Notifikasi email**, lalu pilih **Notifikasi baru**. Pilih pemicunya, tambahkan syarat jika perlu, lalu tentukan penerimanya. Gunakan **Sisipkan data** untuk memasukkan data seperti nama pelanggan ke dalam pesan. Periksa setiap bahasa lewat **Pratinjau**, atau pilih **Kirim uji coba ke saya** untuk menerima contohnya. Jika sudah siap, aktifkan notifikasi dan simpan.

| Permission | Access |
| --- | --- |
| notifications.manage | Open the editor, manage rules, choose registered providers and preview |
| notifications.route | View or change rules with explicit addresses or roles |
| notifications.test | Send samples to your own address |
| notifications.history | See the latest 100 deliveries for this tenant. Without manage access, **Email notifications** opens the history and nothing else |
| notifications.retry | Retry pending or failed deliveries with history access |

Every action requires manage access, except retrying from the history. Grant these privileged permissions only to trusted staff. Set `sunrice-notifications.roles` to an explicit list of permitted staff role names. The default panel resolver filters by guard and takes up to 100 users per role. Outside Sunrice, override `Context::roles()` and `addresses()` to enable roles.

### Access and upgrading from v0.1.0

Starting with v0.1.1 the default administrator wildcard excludes `notifications.*`. Super admins retain their usual access. Grant specific permissions through **Administration → Roles** or a separate staff role. The exclusion takes precedence over other patterns in the administrator role’s seed definition. It does not override stored grants or host authorization policies. During impersonation, authorized users can open the editor, but every editor POST is blocked, including previews, tests and retries.

**Existing installations keep all previous grants.** If your application caches routes, run `php artisan route:cache` after every upgrade to apply new routes and middleware. Before reopening the editor, review the administrator role in **Administration → Roles**. Remove only unintended grants from the five permissions above. Check other roles and direct user grants too. If you normally run `php artisan sunrice:roles`, it lists permissions outside the defaults and keeps them. This command can also add missing default permissions across the panel. Verify access with a regular administrator and a designated editor.

The frame uses the panel mail brand when available, otherwise the application name. Override `Context::brand()` for a trusted name and logo or place trusted Blade overrides under `resources/views/vendor/sunrice-notifications`. Admin HTML is rebuilt from formatting elements with all attributes removed. Links, images and executable markup are excluded. Substitution escapes scalar values and never compiles user text as Blade.

## Operations

Use a persistent queue and run `php artisan queue:work`. Run dispatch in the same default database transaction as the business change. Rendering, recipient resolution and attachment generation happen before commit. The encrypted delivery snapshot and encrypted rule settings use the app key. After commit an encrypted job carries only a tenant key and delivery UUID. Editing or disabling a rule affects future events. Jobs use the original snapshot.

**Multi-tenant hosts must bind a scoped subclass of Context before use.** The default is single-site. Resolve a stable tenant ID from trusted application state and fail if missing. Override `run($tenant, $callback)` to enter the validated tenant, invoke the callback and restore prior state in a finally block. Include any tenant-specific database, mailer and user scopes. Use tenant-scoped user queries or override role resolution. Do not take the tenant from the editor. The worker checks the active tenant and snapshot identity again.

An atomic database claim clears the snapshot before handing mail to the transport. Pending rows can be queued again after an enqueue failure. A failed preflight retains the encrypted snapshot for retry after repair. A transport error becomes uncertain. A crashed worker can leave a sending row. Investigate both with the provider and never automatically replay either. Sent means the transport accepted the message. The unique fingerprint covers tenant, event, occurrence, rule and normalized address. Preserve rows for the deduplication period. Pruning or key rotation affects deduplication. Monitor stale pending and failed rows and apply a retention policy for encrypted payloads. Keep application request logs, mail listeners and third-party diagnostics free of email content.

## Account security boundary

Never register a reset or OTP event. Account owns identity verification, fixed recipient selection, issuance, expiration, throttling and the final plain text. Construct `Transactional` with a dedicated synchronous Symfony transport and trusted sender. Use a private transport without logging, listeners, retries, failover or address rewriting. Call `send($accountEmail, $subject, $plainText)` once after commit. It bypasses the registry, Laravel mail events, templates, queue and delivery history. Exceptions are discarded and a false result must be treated as unconfirmed. Do not log arguments or replay a secret. Use Account’s normal issuance flow if a new message is needed. The host is responsible for secure transport configuration. This package does not migrate Account or Commerce.

## Development

Run `composer install`, `composer test` and `vendor/bin/pint --test src database tests`. Testbench uses SQLite in memory with transactional rollback. Tests fake mail or use a mock transport. Rebuild the panel bundle with `npm ci && npm run build`, and test the pages with `npm test`. Every text on the screens needs a line in `lang/id.json` unless the panel already has it. A test checks this.
