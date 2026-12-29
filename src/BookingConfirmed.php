<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

/** A runnable integration example, never registered automatically. */
final readonly class BookingConfirmed
{
    public function __construct(public string $reference, public string $name, public string $email, public int $seats = 2, public bool $paid = true, public string $locale = 'en') {}

    public static function definition(bool $locked = false): Definition
    {
        return new Definition(
            key: 'studio.booking.confirmed', label: 'Booking confirmation',
            types: ['name' => 'text', 'reference' => 'text', 'seats' => 'number', 'paid' => 'boolean'],
            sample: ['name' => 'Ayu', 'reference' => 'ST-204', 'seats' => 2, 'paid' => true],
            values: fn (self $b) => ['name' => $b->name, 'reference' => $b->reference, 'seats' => $b->seats, 'paid' => $b->paid],
            identity: fn (self $b) => $b->reference,
            recipients: ['guest' => fn (self $b) => [$b->email]],
            messages: [
                'en' => ['subject' => 'Your booking {reference} is confirmed', 'preheader' => 'We’ve saved {seats} seats for you.', 'heading' => 'See you soon, {name}!', 'body' => '<p>Thanks for booking with us. We’ve reserved <strong>{seats} seats</strong> for you.</p><p>Please show your booking number <strong>{reference}</strong> when you arrive.</p>'],
                'id' => ['subject' => 'Reservasi {reference} sudah dikonfirmasi', 'preheader' => 'Kami sudah menyiapkan {seats} kursi untuk Anda.', 'heading' => 'Sampai jumpa, {name}!', 'body' => '<p>Terima kasih sudah memesan. Kami sudah menyiapkan <strong>{seats} kursi</strong> untuk Anda.</p><p>Silakan tunjukkan nomor reservasi <strong>{reference}</strong> saat Anda tiba.</p>'],
            ],
            attachments: ['receipt' => fn (self $b) => ['receipt.txt', $b->reference]],
            listener: self::class, system: true, locked: $locked, locale: fn (self $b) => $b->locale,
            fieldLabels: ['name' => 'Guest name', 'reference' => 'Booking number', 'seats' => 'Number of seats', 'paid' => 'Paid'],
            recipientLabels: ['guest' => 'The guest who booked'],
            attachmentLabels: ['receipt' => 'Payment receipt'],
        );
    }
}
