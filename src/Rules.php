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

    private static function typed(string $type, mixed $value): bool
    {
        return match ($type) {
            'text' => is_string($value) && strlen($value) <= 10000,
            'number' => (is_int($value) || is_float($value)) && is_finite($value),
            'boolean' => is_bool($value),
            default => false
        };
    }

    public static function values(Definition $event, array $values): array
    {
        $safe = [];
        foreach ($event->types as $key => $type) {
            self::require(self::typed($type, $values[$key] ?? null));
            $safe[$key] = $values[$key];
        }
        self::require(count($values) === count($safe));

        return $safe;
    }

    public static function address(mixed $value): string
    {
        self::require(self::isAddress($value));

        return $value;
    }

    private static function isAddress(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false && ! preg_match('/[\r\n]/', $value);
    }

    public static function check(Definition $event, array $rule): void
    {
        self::require(self::errors($event, $rule) === []);
    }

    /**
     * What is wrong with a rule, in words for the person editing it: "conditions.0.value" => "Enter a number.".
     * "rule" holds what no field of the editor can cause.
     *
     * @return array<string, string>
     */
    public static function errors(Definition $event, array $rule): array
    {
        $defaults = $event->defaults();
        $broken = fn (): array => ['rule' => __('These settings can’t be used. Reload the page and try again.')];
        if (array_diff_key($rule, $defaults) || array_diff_key($defaults, $rule) || $rule['event'] !== $event->key || ! is_bool($rule['enabled']) || ! is_string($rule['name']) && $rule['name'] !== null || ! in_array($rule['match'], ['all', 'any'], true) || ! is_array($rule['messages'])) {
            return $broken();
        }
        $errors = [];
        if (trim((string) $rule['name']) === '') {
            $errors['name'] = __('Enter a name.');
        } elseif (strlen($rule['name']) > 160) {
            $errors['name'] = __('This name is too long.');
        }
        foreach (['to', 'roles', 'addresses', 'files', 'conditions'] as $key) {
            if (! is_array($rule[$key]) || ! array_is_list($rule[$key])) {
                return $broken();
            }
            if (count($rule[$key]) > 40) {
                $errors[$key] = __('Use at most 40.');
            }
        }
        if (! $rule['to'] && ! $rule['roles'] && ! $rule['addresses']) {
            $errors['to'] = __('Choose at least one recipient.');
        }
        if ($event->providersOnly && ($rule['addresses'] || $rule['roles'])) {
            $errors['to'] = __('This email can’t go to roles or other addresses.');
        }
        foreach (['to' => $event->recipients, 'files' => $event->attachments] as $key => $options) {
            $known = array_filter($rule[$key], fn ($item) => is_string($item) && isset($options[$item]));
            if (count(array_unique($known)) !== count($rule[$key])) {
                $errors[$key] = __('One of these is no longer available. Choose again.');
            }
        }
        foreach ($rule['addresses'] as $i => $address) {
            if (! self::isAddress($address)) {
                $errors["addresses.$i"] = __('“:address” isn’t a valid email address.', ['address' => is_string($address) ? $address : '']);
            }
        }
        foreach ($rule['roles'] as $role) {
            if (! is_string($role) || ! in_array($role, app(Context::class)->roles(), true)) {
                $errors['roles'] = __('One of these roles can’t receive email. Choose again.');
            }
        }
        foreach ($rule['conditions'] as $i => $condition) {
            if (! is_array($condition) || count($condition) !== 3 || ! is_string($condition['field'] ?? null)) {
                return $broken();
            }
            $type = $event->types[$condition['field']] ?? '';
            if (! in_array($condition['op'] ?? null, self::OPS[$type] ?? [], true)) {
                $errors["conditions.$i.".($type === '' ? 'field' : 'op')] = __('Choose from the list.');
            } elseif (! self::typed($type, $condition['value'] ?? null)) {
                $errors["conditions.$i.value"] = match (true) {
                    is_string($condition['value'] ?? null) && $type === 'text' => __('This text is too long.'),
                    isset($event->choices[$condition['field']]) => __('Choose from the list.'),
                    $type === 'number' => __('Enter a number.'),
                    default => __('Enter a value.'),
                };
            }
        }
        if (array_diff_key($event->messages, $rule['messages']) || count($rule['messages']) > 30) {
            return $broken();
        }
        foreach ($rule['messages'] as $locale => $message) {
            if (! is_string($locale) || preg_match('/^[a-zA-Z_-]{2,16}$/D', $locale) !== 1 || ! is_array($message) || count($message) !== 4) {
                return $broken();
            }
            foreach (['subject', 'preheader', 'heading', 'body'] as $part) {
                if (! array_key_exists($part, $message)) {
                    return $broken();
                }
                $error = self::text($event, $part, $message[$part]);
                if ($error !== null) {
                    $errors["messages.$locale.$part"] = $error;
                }
            }
        }

        return $errors;
    }

    /** What is wrong with one part of a message, or null. */
    private static function text(Definition $event, string $part, mixed $line): ?string
    {
        $limit = $part === 'body' ? 30000 : 500;
        if (is_string($line) && strlen($line) > $limit) {
            return __('This text is too long.');
        }
        if ($part === 'body' && is_string($line)) {
            try {
                $line = RichText::clean($line);
            } catch (InvalidArgumentException) {
                return __('The formatting is too complex. Paste the message as plain text.');
            }
            if (strlen($line) > $limit) {
                return __('This text is too long.');
            }
        }
        if (! is_string($line) || ($part !== 'preheader' && trim($part === 'body' ? strip_tags($line) : $line) === '')) {
            return match ($part) {
                'subject' => __('Enter a subject.'),
                'heading' => __('Enter a heading.'),
                default => __('Write the message.'),
            };
        }
        preg_match_all('/\{([a-z][a-z0-9_.-]*)\}/', $line, $tags);
        foreach ($tags[1] as $tag) {
            if (! isset($event->types[$tag])) {
                return __('{:tag} isn’t available for this event. Use “Insert data” to pick one that is.', ['tag' => $tag]);
            }
        }

        return strpbrk((string) preg_replace('/\{[a-z][a-z0-9_.-]*\}/', '', $line), '{}') === false ? null
            : __('Curly brackets only work around data, such as {:tag}. Remove the others.', ['tag' => array_key_first($event->types) ?? 'name']);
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
