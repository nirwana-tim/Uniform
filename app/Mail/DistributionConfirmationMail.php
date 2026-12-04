<?php

namespace App\Mail;

use App\Models\DistributionTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DistributionConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly DistributionTransaction $transaction,
    ) {
        $this->transaction->loadMissing(['student', 'schedule', 'items.item']);
    }

    public function envelope(): Envelope
    {
        $student = $this->transaction->student;

        return new Envelope(
            subject: 'Konfirmasi Pengambilan Seragam — '.($student?->name ?? 'Mahasiswa'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.distribution-confirmation',
            with: [
                'student' => $this->transaction->student,
                'schedule' => $this->transaction->schedule,
                'items' => $this->transaction->items,
            ],
        );
    }
}
