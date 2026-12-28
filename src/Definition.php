<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Closure;
use InvalidArgumentException;

final readonly class Definition
{
    /** Providers receive the source in-process. Attachments supply a filename and bytes. */
    public function __construct(
        public string $key,
        public string $label,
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
            'name' => $this->label,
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
            'label' => $this->label,
            'types' => $this->types,
            'sample' => $this->sample,
            'recipients' => array_keys($this->recipients),
            'attachments' => array_keys($this->attachments),
            'defaults' => $this->defaults(),
            'locked' => $this->locked,
            'providersOnly' => $this->providersOnly,
        ];
    }
}
