<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Closure;
use InvalidArgumentException;

final readonly class Definition
{
    /**
     * Providers receive the source in-process. Attachments supply a filename and bytes.
     *
     * Labels are optional words for the editor, by field, recipient or attachment key: a string (translated through the
     * app's language files) or a closure, read when the page opens. Without one, the key is made readable.
     *
     * @param  array<string, string|Closure>  $fieldLabels
     * @param  array<string, string|Closure>  $recipientLabels
     * @param  array<string, string|Closure>  $attachmentLabels
     * @param  array<string, array<int|string, string>|Closure>  $choices  what a field may hold, as value => label
     * @param  string|Closure|null  $overlapLabel  what happens when several active notifications use this event, in a sentence
     */
    public function __construct(
        public string $key,
        public string|Closure $label,
        public array $types,
        public array $sample,
        public Closure $values,
        public Closure $identity,
        public array $recipients,
        public array $messages,
        public array $attachments = [],
        public ?string $listener = null,
        public bool $system = false,
        public bool $locked = false,
        public ?Closure $locale = null,
        public array $defaultRecipients = [],
        public array $defaultFiles = [],
        public bool $providersOnly = false,
        public ?Closure $deliver = null,
        public ?Closure $prepare = null,
        public array $fieldLabels = [],
        public array $recipientLabels = [],
        public array $attachmentLabels = [],
        public array $choices = [],
        public string|Closure|null $overlapLabel = null,
    ) {
        if (! preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/D', $key) || strlen($key) > 120 || ! $messages || ! $recipients || ($locked && ! $system)) {
            throw new InvalidArgumentException('Invalid notification definition.');
        }
        foreach ([...array_values($recipients), ...array_values($attachments)] as $provider) {
            if (! $provider instanceof Closure) {
                throw new InvalidArgumentException('Expected provider closure.');
            }
        }
        foreach ([...array_keys($types), ...array_keys($recipients), ...array_keys($attachments)] as $field) {
            if (! is_string($field) || ! preg_match('/^[a-z][a-z0-9_.-]*$/D', $field)) {
                throw new InvalidArgumentException('Invalid field.');
            }
        }
    }

    public function defaults(): array
    {
        return [
            'event' => $this->key,
            'name' => $this->title(),
            'enabled' => $this->system,
            'messages' => $this->messages,
            'to' => $this->defaultRecipients ?: [array_key_first($this->recipients)],
            'roles' => [],
            'addresses' => [],
            'files' => $this->defaultFiles,
            'match' => 'all',
            'conditions' => [],
        ];
    }

    public function editor(): array
    {
        return [
            'label' => $this->title(),
            'types' => $this->types,
            'sample' => $this->sample,
            'recipients' => array_keys($this->recipients),
            'attachments' => array_keys($this->attachments),
            'defaults' => $this->defaults(),
            'locked' => $this->locked,
            'providersOnly' => $this->providersOnly,
            'labels' => [
                'fields' => self::labels($this->types, $this->fieldLabels),
                'recipients' => self::labels($this->recipients, $this->recipientLabels),
                'attachments' => self::labels($this->attachments, $this->attachmentLabels),
            ],
            'choices' => $this->choices(),
            'overlap' => self::say($this->overlapLabel ?? ($this->deliver
                ? 'Several active notifications use this event, and it may send only one of them. Turn off the ones you don’t need.'
                : 'Several active notifications use this event. Each one that matches is sent.')),
        ];
    }

    public function title(): string
    {
        return self::say($this->label);
    }

    /** A key as words, for what has no label: "form_id" becomes "Form ID". */
    public static function readable(string $key): string
    {
        return (string) preg_replace_callback('/\b(id|url)\b/', fn ($m) => strtoupper($m[1]), ucfirst(trim((string) preg_replace('/[_.-]+/', ' ', $key))));
    }

    private static function say(string|Closure $label): string
    {
        if ($label instanceof Closure) {
            return (string) $label();
        }
        $said = __($label);

        // A label that names a whole language file ("auth") gives an array.
        return is_string($said) ? $said : $label;
    }

    private static function labels(array $items, array $labels): array
    {
        $said = [];
        foreach (array_keys($items) as $key) {
            $said[$key] = self::say($labels[$key] ?? self::readable($key));
        }

        return $said;
    }

    /** Lists, not maps: the values keep the field's type and their order. */
    private function choices(): array
    {
        $choices = [];
        foreach (array_intersect_key($this->choices, $this->types) as $field => $options) {
            foreach ($options instanceof Closure ? $options() : $options as $value => $label) {
                $choices[$field][] = ['value' => $this->types[$field] === 'number' ? $value + 0 : (string) $value, 'label' => (string) $label];
            }
        }

        return $choices;
    }
}
