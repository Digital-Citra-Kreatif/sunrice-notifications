<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use InvalidArgumentException;

final class Rules
{
    public const OPS = ['text' => ['=', '!=', 'contains'], 'number' => ['=', '!=', '>', '<', '>=', '<='], 'boolean' => ['=', '!=']];

    private static function require(bool $valid): void
    {
        if (! $valid) {
            throw new InvalidArgumentException('Invalid notification settings.');
        }
    }

    private static function typed(string $type, mixed $value): void
    {
        self::require(match ($type) {
            'text' => is_string($value) && strlen($value) <= 10000,
            'number' => (is_int($value) || is_float($value)) && is_finite($value),
            'boolean' => is_bool($value),
            default => false
        });
    }

    public static function values(Definition $event, array $values): array
    {
        $safe = [];
        foreach ($event->types as $key => $type) {
            self::typed($type, $values[$key] ?? null);
            $safe[$key] = $values[$key];
        }
        self::require(count($values) === count($safe));

        return $safe;
    }

    public static function address(mixed $value): string
    {
        self::require(is_string($value) && strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false && ! preg_match('/[\r\n]/', $value));

        return $value;
    }

    public static function check(Definition $event, array $rule): void
    {
        $defaults = $event->defaults();
        self::require(! array_diff_key($rule, $defaults) && ! array_diff_key($defaults, $rule) && $rule['event'] === $event->key && is_bool($rule['enabled']) && is_string($rule['name']) && trim($rule['name']) !== '' && strlen($rule['name']) <= 160);
        foreach (['to', 'roles', 'addresses', 'files', 'conditions'] as $key) {
            self::require(is_array($rule[$key]) && array_is_list($rule[$key]) && count($rule[$key]) <= 40);
        }
        self::require(! $event->providersOnly || (! $rule['addresses'] && ! $rule['roles']));
        self::require((bool) ($rule['to'] || $rule['roles'] || $rule['addresses']));
        foreach (['to' => $event->recipients, 'files' => $event->attachments] as $key => $options) {
            foreach ($rule[$key] as $item) {
                self::require(is_string($item) && isset($options[$item]));
            }
            self::require(count(array_unique($rule[$key])) === count($rule[$key]));
        }
        foreach ($rule['addresses'] as $address) {
            self::address($address);
        }
        foreach ($rule['roles'] as $role) {
            self::require(is_string($role) && in_array($role, app(Context::class)->roles(), true));
        }
        self::require(in_array($rule['match'], ['all', 'any'], true));
        foreach ($rule['conditions'] as $condition) {
            self::require(is_array($condition) && count($condition) === 3 && is_string($condition['field'] ?? null));
            $type = $event->types[$condition['field']] ?? '';
            self::require(in_array($condition['op'] ?? null, self::OPS[$type] ?? [], true));
            self::typed($type, $condition['value'] ?? null);
        }
        self::require(is_array($rule['messages']) && ! array_diff_key($event->messages, $rule['messages']) && count($rule['messages']) <= 30);
        foreach ($rule['messages'] as $locale => $message) {
            self::require(is_string($locale) && preg_match('/^[a-zA-Z_-]{2,16}$/D', $locale) === 1 && is_array($message) && count($message) === 4);
            foreach (['subject', 'heading', 'preheader', 'body'] as $part) {
                $line = $message[$part] ?? null;
                self::require(is_string($line) && ($part === 'preheader' || trim($line) !== '') && strlen($line) <= ($part === 'body' ? 30000 : 500));
                if ($part === 'body') {
                    $line = RichText::clean($line);
                    self::require(trim(strip_tags($line)) !== '' && strlen($line) <= 30000);
                }
                self::require(! strpbrk((string) preg_replace_callback('/\{([a-z][a-z0-9_.-]*)\}/', function ($m) use ($event) {
                    self::require(isset($event->types[$m[1]]));

                    return '';
                }, $line), '{}'));
            }
        }
    }

    public static function matches(array $rule, array $values): bool
    {
        $all = $rule['match'] === 'all';
        foreach ($rule['conditions'] as $c) {
            $a = $values[$c['field']];
            $b = $c['value'];
            $equal = $a === $b || ((is_float($a) || is_float($b)) && $a == $b);
            $ok = match ($c['op']) {
                '=' => $equal,'!=' => ! $equal,'>' => $a > $b,'<' => $a < $b,'>=' => $a >= $b,'<=' => $a <= $b,'contains' => str_contains($a, $b)
            };
            if ($ok !== $all) {
                return ! $all;
            }
        }

        return $all || ! $rule['conditions'];
    }
}
