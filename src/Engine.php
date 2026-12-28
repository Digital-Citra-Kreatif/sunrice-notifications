<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Engine
{
    public function __construct(private Registry $registry, private Store $store, private Context $context, private Renderer $renderer) {}

    public function dispatch(string $key, object $source): void
    {
        $event = $this->registry->get($key);
        $values = Rules::values($event, ($event->values)($source));
        $identity = ($event->identity)($source);
        if (! is_string($identity) || trim($identity) === '') {
            throw new \InvalidArgumentException('Missing occurrence ID.');
        }
        $locale = $event->locale ? ($event->locale)($source) : app()->getLocale();
        foreach ($this->store->rules() as $id => $rule) {
            if ($rule['event'] !== $key || ! $rule['enabled']) {
                continue;
            }
            Rules::check($event, $rule);
            if (! Rules::matches($rule, $values)) {
                continue;
            }
            if ($event->deliver !== null) {
                $addresses = array_keys($this->addresses($event, $source, $rule));
                if ($addresses) {
                    ($event->deliver)($source, $id, $rule, $values, $locale, $addresses);
                }

                continue;
            }
            [$subject, $body] = $this->renderer->render($rule, $values, $locale);
            $files = $this->files($event, $source, $rule);
            foreach ($this->addresses($event, $source, $rule) as $address) {
                $this->snapshot($key, $identity, $id, $address, compact('subject', 'body', 'files'));
            }
        }
    }

    public function enqueue(string $key, string $identity, string $ruleId, string $address, array $payload): bool
    {
        if ($this->registry->get($key)->prepare === null || trim($identity) === '' || trim($ruleId) === '') {
            throw new \InvalidArgumentException('Invalid custom delivery.');
        }

        return $this->snapshot($key, $identity, $ruleId, strtolower(Rules::address($address)), ['custom' => $key, 'payload' => $payload]);
    }

    private function snapshot(string $key, string $identity, string $ruleId, string $address, array $data): bool
    {
        $scope = $this->context->scope();
        $fingerprint = hash_hmac('sha256', serialize([$scope, $key, $identity, $ruleId, strtolower($address)]), config('app.key'));
        $uuid = (string) Str::uuid();
        $payload = encrypt(compact('address', 'scope', 'uuid') + $data);
        $inserted = DB::table('sn_deliveries')->insertOrIgnore([
            'scope' => $scope, 'fingerprint' => $fingerprint, 'event' => $key, 'id' => $uuid,
            'payload' => $payload, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($inserted) {
            Deliver::dispatch($this->context->tenant(), $uuid)->afterCommit();

            return true;
        }
        if (! $this->store->table('sn_deliveries')->where('fingerprint', $fingerprint)->exists()) {
            throw new \RuntimeException('Cannot store notification.');
        }

        return false;
    }

    private function files(Definition $event, object $source, array $rule): array
    {
        $files = [];
        $size = 0;
        foreach ($rule['files'] as $file) {
            [$name, $bytes] = ($event->attachments[$file])($source);
            if (! is_string($name) || ! preg_match('/^[\w .-]{1,128}$/D', $name) || ! is_string($bytes)) {
                throw new \InvalidArgumentException('Invalid attachment.');
            }
            $size += strlen($bytes);
            if ($size > 5 * 1024 * 1024) {
                throw new \InvalidArgumentException('Attachments exceed 5 MiB.');
            }
            $files[] = [$name, $bytes];
        }

        return $files;
    }

    private function addresses(Definition $event, object $source, array $rule): array
    {
        $addresses = $rule['addresses'];
        foreach ($rule['to'] as $provider) {
            foreach (($event->recipients[$provider])($source) as $address) {
                $addresses[] = $address;
            }
        }
        foreach ($rule['roles'] as $role) {
            foreach ($this->context->addresses($role) as $address) {
                $addresses[] = $address;
            }
        }
        $unique = [];
        foreach ($addresses as $address) {
            $address = Rules::address($address);
            $unique[strtolower($address)] ??= $address;
        }

        return $unique;
    }

    public function retry(string $id): void
    {
        $updated = $this->store->table('sn_deliveries')->where('id', $id)->whereIn('status', ['pending', 'failed'])->whereNotNull('payload')->update(['status' => 'pending', 'updated_at' => now()]);
        if (! $updated && ! $this->store->table('sn_deliveries')->where(['id' => $id, 'status' => 'pending'])->exists()) {
            abort(409);
        }
        Deliver::dispatch($this->context->tenant(), $id)->afterCommit();
    }
}
