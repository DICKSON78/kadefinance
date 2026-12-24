<?php

namespace App\Console\Commands;

use App\Mail\RepaymentReminder;
use App\Models\InstitutionSetting;
use App\Models\NotificationLog;
use App\Models\RepaymentSchedule;
use App\Services\SmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Sends repayment reminders for installments falling due within the configured
 * look-ahead window (default 3 days). Each reminder is logged to notification_logs
 * for auditability and to avoid re-sending within the same window.
 */
class SendRepaymentReminders extends Command
{
    protected $signature = 'notifications:repayment-reminders {--as-of= : Base date (YYYY-MM-DD), default today}';

    protected $description = 'Send SMS/email reminders for pending loan installments due soon';

    /** @var array<string, mixed>|null */
    protected ?array $defaultMailConfig = null;

    public function handle(SmsService $sms): int
    {
        $asOf = $this->option('as-of') ? Carbon::parse($this->option('as-of'))->startOfDay() : now()->startOfDay();
        $from = $asOf->copy();
        $to = $asOf->copy()->addDays((int) (config('notifications.reminder_lookahead_days', 3)));

        $dueSchedules = RepaymentSchedule::with(['loan.client', 'loan.product', 'loan.institution'])
            ->whereIn('status', ['Pending', 'Partially_Paid'])
            ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
            ->get();

        $reminded = 0;
        $mailerFor = false; // no institution's mailer applied yet
        foreach ($dueSchedules->sortBy(fn ($schedule) => $schedule->loan?->institution_id) as $schedule) {
            $loan = $schedule->loan;
            $client = $loan?->client;

            if (! $client) {
                continue;
            }

            if ($mailerFor !== $loan->institution_id) {
                $mailerFor = $loan->institution_id;
                $this->applyMailerSettings($mailerFor);
            }

            $subject = 'Repayment reminder — '.($loan?->loan_no ?? 'loan');
            $message = 'Dear '.($client->first_name ?? 'Customer').', your installment of TZS '
                .number_format((float) $schedule->total, 0)
                .' for loan '.($loan?->loan_no ?? '')
                .' is due on '.$schedule->due_date?->format('d/m/Y')
                .'. Outstanding: TZS '.number_format((float) $schedule->balance, 0)
                .'. Thank you.';

            $sentAny = false;

            if ($client->phone && ! $this->alreadyReminded($schedule, $asOf, 'sms')) {
                $sms->send($client->phone, $message, $loan?->institution_id, $schedule);
                $sentAny = true;
            }

            if ($client->email && ! $this->alreadyReminded($schedule, $asOf, 'email')) {
                Mail::to($client->email)->send(new RepaymentReminder(
                    (string) ($client->first_name ?? 'Customer'),
                    (string) ($loan?->loan_no ?? ''),
                    (float) $schedule->total,
                    $schedule->due_date?->format('d/m/Y') ?? '',
                    (float) $schedule->balance,
                ));

                NotificationLog::create([
                    'institution_id' => $loan?->institution_id,
                    'channel' => 'email',
                    'recipient' => $client->email,
                    'subject' => $subject,
                    'content' => $message,
                    'status' => 'Sent',
                    'related_type' => RepaymentSchedule::class,
                    'related_id' => $schedule->id,
                    'sent_at' => now(),
                ]);
                $sentAny = true;
            }

            if ($sentAny) {
                $reminded++;
            }
        }

        $this->info("Sent {$reminded} repayment reminder(s) for installments due {$from->toDateString()} .. {$to->toDateString()}.");

        return self::SUCCESS;
    }

    protected function alreadyReminded(RepaymentSchedule $schedule, Carbon $asOf, string $channel): bool
    {
        return NotificationLog::where('related_type', RepaymentSchedule::class)
            ->where('related_id', $schedule->id)
            ->where('channel', $channel)
            ->where('sent_at', '>=', $asOf->toDateTimeString())
            ->exists();
    }

    /**
     * Send as the institution when it saved its own SMTP account, else as the
     * platform. Starts from the original configuration every time so one
     * institution's credentials are never reused for the next.
     */
    protected function applyMailerSettings(?int $institutionId): void
    {
        $this->defaultMailConfig ??= config('mail');

        $settings = InstitutionSetting::group($institutionId, 'smtp_host', [
            'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_address', 'smtp_from_name',
        ]);

        config(['mail' => $this->defaultMailConfig]);

        if (filled($settings['smtp_host'])) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $settings['smtp_host'],
                'mail.mailers.smtp.port' => (int) ($settings['smtp_port'] ?: 587),
                'mail.mailers.smtp.username' => (string) $settings['smtp_username'],
                'mail.mailers.smtp.password' => (string) $settings['smtp_password'],
                'mail.from.address' => $settings['smtp_from_address'] ?: config('mail.from.address'),
                'mail.from.name' => $settings['smtp_from_name'] ?: config('mail.from.name'),
            ]);
        }

        Mail::forgetMailers();
    }
}
