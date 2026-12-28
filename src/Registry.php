<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

final class Registry
{
    private array $events = [];

    public function register(Definition $event): void
    {
        $key = $event->key;
        if (isset($this->events[$key])) {
            throw new InvalidArgumentException('Duplicate event.');
        }
        Rules::values($event, $event->sample);
        Rules::check($event, $event->defaults());
        $this->events[$key] = $event;
        if ($event->listener) {
            Event::listen($event->listener, static function (object $source) use ($key) {
                app(Engine::class)->dispatch($key, $source);
            });
        }
    }

    public function get(string $key): Definition
    {
        return $this->events[$key] ?? throw new InvalidArgumentException('Unknown event.');
    }

    public function all(): array
    {
        return $this->events;
    }
}
