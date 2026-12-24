<?php

namespace App\Mail\Auth;

use App\Models\Institution;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class WelcomeEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public Institution $institution,
        public ?Subscription $subscription = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Welcome to FedhaDesk — your 5-day free trial is live',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.welcome',
            with: [
                'name' => $this->user->name,
                'institutionName' => $this->institution->name,
                'trialEndsAt' => $this->subscription?->trial_ends_at,
                'verifyUrl' => URL::temporarySignedRoute(
                    'verification.verify',
                    now()->addDays(2),
                    ['user' => $this->user->id, 'hash' => sha1($this->user->email)]
                ),
            ],
        );
    }
}
