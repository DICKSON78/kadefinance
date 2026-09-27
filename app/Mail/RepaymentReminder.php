<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RepaymentReminder extends Mailable
{
    use Queueable;
    use SerializesModels;

    public string $clientName;

    public string $loanNo;

    public float $installmentAmount;

    public string $dueDate;

    public float $outstandingBalance;

    public function __construct(
        string $clientName,
        string $loanNo,
        float $installmentAmount,
        string $dueDate,
        float $outstandingBalance
    ) {
        $this->clientName = $clientName;
        $this->loanNo = $loanNo;
        $this->installmentAmount = $installmentAmount;
        $this->dueDate = $dueDate;
        $this->outstandingBalance = $outstandingBalance;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Repayment reminder — ' . $this->loanNo,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.repayment-reminder',
        );
    }
}