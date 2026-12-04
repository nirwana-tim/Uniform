<?php

namespace App\Mail;

use App\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PickupReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{name: string, size: string, remaining_qty: int}>  $pendingItems
     */
    public function __construct(
        public readonly Student $student,
        public readonly string $period,
        public readonly string $pickupDate,
        public readonly string $pickupTime,
        public readonly string $pickupLocation,
        public readonly array $pendingItems,
        public readonly ?string $qrDataUrl = null,
        public readonly ?string $customMessage = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pengingat Pengambilan Seragam — Periode '.$this->period,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.pickup-reminder',
        );
    }
}
