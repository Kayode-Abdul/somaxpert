<?php

namespace App\Mail;

use App\Models\AccessKey;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccessKeyPurchasedMail extends Mailable
{
    use Queueable, SerializesModels;

    public AccessKey $accessKey;
    public string $email;

    /**
     * Create a new message instance.
     */
    public function __construct(AccessKey $accessKey, string $email)
    {
        $this->accessKey = $accessKey;
        $this->email = $email;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your LIMS Access Key Purchase Details',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.access-key-purchased',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
