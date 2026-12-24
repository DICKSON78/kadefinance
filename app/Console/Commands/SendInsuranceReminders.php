<?php

namespace App\Console\Commands;

use App\Models\Institution;
use App\Models\InstitutionType;
use App\Models\Insurance\Instalment;
use App\Models\Insurance\Policy;
use App\Models\NotificationLog;
use App\Services\SmsService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Tells insured customers by SMS that premium falls due, or that their cover is about to end. Each is sent once. */
class SendInsuranceReminders extends Command
{
    /** Days before the event that the message goes out. */
    private const PREMIUM_DAYS = 3;

    private const RENEWAL_DAYS = 30;

    protected $signature = 'insurance:reminders';

    protected $description = 'Send SMS reminders for premium due soon and policies about to end';

    public function handle(SmsService $sms): int
    {
        $sent = 0;
        $names = Institution::withoutGlobalScopes()->where('mfi_tier', InstitutionType::INSURER)->where('is_active', true)->pluck('name', 'id');
        $live = fn (Builder $query) => $query->where('status', 'Active')->whereIn('institution_id', $names->keys());

        $instalments = Instalment::whereDate('due_on', '>=', today())->whereDate('due_on', '<=', today()->addDays(self::PREMIUM_DAYS))
            ->whereHas('policy', $live)->with('policy.customer', 'policy.instalmentPlan', 'policy.receipts')->get();
        foreach ($instalments as $row) {
            $owed = $row->policy->overdueOn($row->due_on->toDateString());
            $sent += $owed > 0 ? $this->send($sms, $row->policy, $row, "{$names[$row->institution_id]}: TZS ".number_format($owed)." of premium for policy {$row->policy->policy_no} is due on ".$row->due_on->format('d/m/Y').'.') : 0;
        }

        $ending = $live(Policy::query())->whereDate('ends_on', '>=', today())->whereDate('ends_on', '<=', today()->addDays(self::RENEWAL_DAYS))
            ->whereDoesntHave('renewal')->with('customer')->get();
        foreach ($ending as $policy) {
            $sent += $this->send($sms, $policy, $policy, "{$names[$policy->institution_id]}: your cover under policy {$policy->policy_no} ends on ".$policy->ends_on->format('d/m/Y').'. Contact us to renew it.');
        }

        $this->info("Sent {$sent} insurance reminder(s).");

        return self::SUCCESS;
    }

    private function send(SmsService $sms, Policy $policy, Model $about, string $message): int
    {
        $known = NotificationLog::where('related_type', $about::class)->where('related_id', $about->getKey())->where('channel', 'sms')->where('status', 'Sent')->exists();
        if ($known || ! $policy->customer->phone) {
            return 0;
        }
        $sms->send($policy->customer->phone, $message, $policy->institution_id, $about);

        return 1;
    }
}
