<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Confirmation sent when someone joins the daily briefing list (only if SMTP is configured). */
class NewsletterWelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $subscriberEmail) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'You are on the TMN Sport daily briefing list',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.newsletter-welcome',
        );
    }
}
