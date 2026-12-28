<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class Deliver implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(private string $tenant, private string $id) {}

    public function handle(Context $context): void
    {
        $context->run($this->tenant, function () {
            $context = app(Context::class);
            if ($context->tenant() !== $this->tenant) {
                throw new \RuntimeException('Notification tenant mismatch.');
            }
            $query = app(Store::class)->table('sn_deliveries')->where('id', $this->id);
            $cipher = (clone $query)->where('status', 'pending')->value('payload');
            if (! $cipher) {
                return;
            }
            try {
                $data = decrypt($cipher);
                if ($data['scope'] !== $context->scope() || $data['uuid'] !== $this->id) {
                    throw new \RuntimeException;
                }
                if (isset($data['custom'])) {
                    $prepare = app(Registry::class)->get($data['custom'])->prepare ?? throw new \RuntimeException;
                    $send = $prepare($data['payload'], $data['address']);
                    if ($send !== null && ! $send instanceof \Closure) {
                        throw new \RuntimeException;
                    }
                } else {
                    $letter = new Letter($data['subject'], $data['body'], $data['files']);
                    $mailer = Mail::to($data['address']);
                    $send = static function () use ($mailer, $letter) {
                        if ($mailer->send($letter) === null && ! Mail::isFake()) {
                            throw new \RuntimeException;
                        }
                    };
                }
            } catch (Throwable) {
                (clone $query)->where('status', 'pending')->update(['status' => 'failed', 'updated_at' => now()]);

                return;
            }
            // Claim once. After this point a timeout may mean the transport already accepted it.
            $claim = ['status' => $send === null ? 'skipped' : 'sending', 'payload' => null, 'updated_at' => now()];
            if (! (clone $query)->where('status', 'pending')->update($claim) || $send === null) {
                return;
            }
            try {
                $send();
                $status = 'sent';
            } catch (Throwable) {
                $status = 'uncertain';
            }
            $query->update(['status' => $status, 'updated_at' => now()]);
        });
    }
}
