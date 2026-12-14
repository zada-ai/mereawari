<?php

namespace App\Mail\Mailer;

use App\Models\Admin\LandingApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the admin that a seller or delivery partner applied on the landing page. */
class LandingApplicationEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public LandingApplication $application)
    {
    }

    public function envelope(): Envelope
    {
        $who = $this->application->type === 'vendor' ? 'seller' : 'delivery partner';

        return new Envelope(subject: "New {$who} application: {$this->application->name}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.landingApplication');
    }
}
