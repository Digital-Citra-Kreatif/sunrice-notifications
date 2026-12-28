<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Mail\Mailable;

final class Letter extends Mailable
{
    public function __construct(string $title, string $body, array $files = [])
    {
        $this->subject($title)->html($body);
        foreach ($files as [$name,$bytes]) {
            $this->attachData($bytes, $name);
        }
    }
}
