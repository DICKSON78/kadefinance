<?php

namespace App\Services\Mail;

use App\Models\InstitutionSetting;
use App\Services\Messenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

/** Signs in to the mail servers of an institution, or of the platform, to see whether they work. Sends and reads nothing. */
class MailCheck
{
    public function __construct(private Messenger $messenger, private Inbox $inbox) {}

    public function answer(?int $institutionId): RedirectResponse
    {
        $found = [];
        $problems = [];
        try {
            $this->messenger->useMailOf($institutionId);
            $transport = Mail::mailer()->getSymfonyTransport();
            if ($transport instanceof SmtpTransport) {
                $transport->start();
                $transport->stop();
                $found[] = 'Emails can leave.';
            } else {
                $problems[] = 'Write the server for sending first.';
            }
        } catch (\Throwable $e) {
            $problems[] = 'Sending: '.Str::limit($e->getMessage(), 250);
        }
        if ($institutionId && filled(InstitutionSetting::getValue($institutionId, 'imap_host'))) {
            try {
                $this->inbox->check($institutionId);
                $found[] = 'The inbox opens.';
            } catch (\Throwable $e) {
                $problems[] = 'Incoming: '.Str::limit($e->getMessage(), 250);
            }
        }

        return $problems ? back()->withErrors([...$problems, ...$found]) : back()->with('success', implode(' ', $found));
    }
}
