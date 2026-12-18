<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One email per person per day with all their reminders. */
class ReminderMail extends Mailable
{
    use Queueable;

    public function __construct(public string $name, public array $items) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'AVOS: '.__(':n reminder(s) for today', ['n' => count($this->items)]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.reminders');
    }
}
