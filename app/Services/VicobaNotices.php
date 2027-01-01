<?php

namespace App\Services;

use App\Models\Group;
use App\Models\InstitutionSetting;
use App\Models\OnlineMeeting;
use App\Models\OutgoingMessage;
use App\Models\VicobaFine;
use App\Models\VicobaLoan;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Support\Tenant;
use Carbon\CarbonImmutable;

/** What members of a group are told by SMS. Each message costs, so both kinds are off until the institution switches them on. */
class VicobaNotices
{
    /** After a meeting: what was written for the member, so that a wrong figure is seen the same day. */
    public const RECEIPTS = 'vicoba_receipts';

    /** The day before a meeting. */
    public const REMINDERS = 'vicoba_reminders';

    public static function isOn(int $institutionId, string $setting): bool
    {
        return InstitutionSetting::getValue($institutionId, $setting) === 'on';
    }

    public function afterMeeting(VicobaMeeting $meeting): void
    {
        $group = $meeting->group;
        if (! self::isOn((int) $group->institution_id, self::RECEIPTS)) {
            return;
        }
        $fines = VicobaFine::where('meeting_id', $meeting->id)->where('status', 'Open')->get()->groupBy('member_id');
        foreach ($meeting->items()->with('member.client')->get() as $item) {
            $parts = array_filter([
                $item->share_amount > 0 ? 'hisa '.$this->money($item->share_amount) : null, $item->social_fund > 0 ? 'mfuko wa jamii '.$this->money($item->social_fund) : null, $item->fine > 0 ? 'faini '.$this->money($item->fine) : null,
                $item->loan_repayment > 0 ? 'rejesho '.$this->money($item->loan_repayment) : null, $item->loan_disbursed > 0 ? 'umepewa mkopo '.$this->money($item->loan_disbursed) : null,
            ]);
            $owes = (float) VicobaLoan::where('member_id', $item->member_id)->where('status', 'Open')->sum('balance') + (float) $fines->get($item->member_id)?->sum(fn (VicobaFine $fine) => $fine->owed());
            $this->tell($item->member, 'VICOBA', $group->name.', mkutano wa '.$meeting->meeting_date->format('d/m/Y').': '.implode(', ', $parts).'. Hisa zako sasa '.$this->money($item->member->share_capital).', unadaiwa '.$this->money($owes).'. Kama si sahihi, mwambie katibu leo.');
        }
    }

    /** An online meeting, also to members whose phone is a simple one: they sit with somebody who has a smartphone. */
    public function onlineMeeting(OnlineMeeting $meeting): int
    {
        return $this->tellAll($meeting, $meeting->group->name.' inakutana mtandaoni '.$meeting->starts_at->format('d/m/Y').' saa '.$meeting->starts_at->format('H:i').'. Fungua '.MeetingWhatsApp::portal($meeting).' Kama simu yako si smartphone, kaa na mwanachama mwenye nayo.');
    }

    /** What was decided, in a few words, to every member. */
    public function decided(OnlineMeeting $meeting, string $words): int
    {
        return $this->tellAll($meeting, $meeting->group->name.', mkutano wa '.$meeting->starts_at->format('d/m/Y').': '.$words);
    }

    private function tellAll(OnlineMeeting $meeting, string $text): int
    {
        return $meeting->group->vicobaMembers()->with('client')->where('is_active', true)->get()->filter(fn (VicobaMember $member) => $this->tell($member, 'VICOBA', $text))->count();
    }

    /** Run every day: groups that meet tomorrow. Each meeting is reminded of once. */
    public function remindAll(): int
    {
        $sent = 0;
        $tomorrow = CarbonImmutable::tomorrow();
        foreach (InstitutionSetting::withoutGlobalScopes()->where('setting_key', self::REMINDERS)->where('setting_value', 'on')->pluck('institution_id') as $institutionId) {
            Tenant::runAs((int) $institutionId, function () use (&$sent, $tomorrow): void {
                foreach (Group::where('is_vicoba', true)->where('is_active', true)->where('cycle_status', 'Active')->get() as $group) {
                    if ($group->reminded_for?->isSameDay($tomorrow) || ! $group->nextMeeting()->isSameDay($tomorrow)) {
                        continue;
                    }
                    $group->update(['reminded_for' => $tomorrow]);
                    $sent += $this->remind($group, $tomorrow);
                }
            });
        }

        return $sent;
    }

    private function remind(Group $group, CarbonImmutable $day): int
    {
        $loans = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->with('repayments')->get()->groupBy('member_id');
        $where = trim(($group->config['meeting_time'] ? ' saa '.$group->config['meeting_time'] : '').($group->config['meeting_place'] ? ', '.$group->config['meeting_place'] : ''), ' ,');

        return $group->vicobaMembers()->with('client')->where('is_active', true)->get()->filter(function (VicobaMember $member) use ($group, $day, $loans, $where): bool {
            $due = $loans->get($member->id, collect())->sum(fn (VicobaLoan $loan) => min((float) $loan->balance, $loan->arrears + (float) $loan->weekly_installment));

            return $this->tell($member, 'VICOBA', 'Habari '.$member->client?->first_name.', '.$group->name.' inakutana kesho '.$day->format('d/m/Y').($where ? ', '.$where : '').'.'.($due > 0 ? ' Rejesho la mkopo wako ni '.$this->money($due).'.' : ''));
        })->count();
    }

    /** Groups whose report of the quarter that ended is not yet marked as sent: regulation 21 of GN 678 of 2019. */
    public function quarterWaits(): void
    {
        $ended = CarbonImmutable::today()->subQuarterNoOverflow();
        $name = $ended->year.'-'.$ended->quarter;
        $waiting = Group::withoutGlobalScopes()->where('is_vicoba', true)->where('is_active', true)->whereDate('created_at', '<=', $ended->endOfQuarter())
            ->where(fn ($query) => $query->whereNull('quarter_sent')->orWhere('quarter_sent', '<', $name))->get();
        foreach ($waiting->groupBy('institution_id') as $institutionId => $groups) {
            app(Alerts::class)->vicobaQuarterWaits((int) $institutionId, $groups->count(), $ended);
        }
    }

    private function tell(?VicobaMember $member, string $subject, string $text): bool
    {
        $client = $member?->client;
        if (! $client || $client->died_on || blank($client->phone)) {
            return false;
        }
        OutgoingMessage::create(['institution_id' => $client->institution_id, 'client_id' => $client->id, 'channel' => 'sms', 'subject' => $subject, 'status' => 'Waiting', 'text' => mb_substr($text, 0, 600)]);

        return true;
    }

    private function money(mixed $amount): string
    {
        return 'TZS '.number_format((float) $amount);
    }
}
