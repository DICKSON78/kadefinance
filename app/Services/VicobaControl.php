<?php

namespace App\Services;

use App\Models\Group;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Models\VicobaRuleChange;
use App\Models\VicobaTransfer;
use Carbon\CarbonImmutable;

/**
 * What the person for internal control looks at: regulation 26 of the Microfinance (Community Microfinance
 * Groups) Regulations, 2019 (GN 678). The system brings the facts; the person judges them.
 */
class VicobaControl
{
    /** What is checked => what it means, and its name on the paper that the members read. */
    public const CHECKS = [
        'records' => ['Money books', 'Every amount in the books is true and was seen by the members', 'Vitabu vya fedha'],
        'register' => ['Register of members', 'Names, identity numbers and dates of birth are complete', 'Daftari la wanachama'],
        'loan_forms' => ['Loan forms', 'Loans were asked for, guaranteed and agreed to as the rules say', 'Fomu za mikopo'],
        'minutes' => ['Minutes', 'Every meeting has minutes and a list of who came', 'Mihtasari ya mikutano'],
        'money' => ['Money counted', 'The money in the box, at the bank and on the phone agrees with the books', 'Fedha zilizohesabiwa'],
        'duties' => ['Separate duties', 'Nobody both agrees to loans, writes the books and keeps the money', 'Mgawanyo wa majukumu'],
        'reports' => ['Reports sent', 'Quarterly reports went to the Bank of Tanzania or the council in time', 'Taarifa za robo mwaka'],
    ];

    /** The facts in the words of the members. */
    public const IN_SWAHILI = [
        'meetings' => 'Mikutano iliyofanyika', 'different' => 'Mikutano ambayo fedha hazikulingana', 'uncounted' => 'Mikutano bila fedha kuhesabiwa', 'minutes' => 'Mikutano bila muhtasari', 'attendance' => 'Mikutano bila mahudhurio',
        'loans' => 'Mikopo iliyotolewa', 'guarantors' => 'Mikopo yenye wadhamini pungufu', 'same_hand' => 'Maombi yaliyoandikwa na kukubaliwa na mtu mmoja', 'late' => 'Mikopo iliyochelewa', 'taken_back' => 'Miamala iliyorudishwa', 'rules' => 'Mabadiliko ya kanuni',
        'slips' => 'Fedha za benki au simu bila namba ya risiti', 'register' => 'Wanachama wenye taarifa pungufu', 'consent' => 'Wanachama ambao hawajasaini ridhaa ya taarifa za mikopo', 'money' => 'Fedha zinazotakiwa kuwepo',
    ];

    /** @return array{name: string, phone: ?string, education: ?string, member: ?VicobaMember}|null */
    public function person(Group $group): ?array
    {
        $member = $group->vicobaMembers()->with('client')->where('is_active', true)->where('role', 'Internal controller')->first();
        $outside = $group->controller ?? [];

        return match (true) {
            $member !== null => ['name' => $member->name, 'phone' => $member->client?->phone, 'education' => $outside['education'] ?? null, 'member' => $member],
            filled($outside['name'] ?? null) => ['name' => $outside['name'], 'phone' => $outside['phone'] ?? null, 'education' => $outside['education'] ?? null, 'member' => null],
            default => null,
        };
    }

    /**
     * Facts from the books of the group between two days.
     *
     * @return array<string, array{label: string, value: string, isBad: bool}>
     */
    public function figures(Group $group, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $between = fn ($query, string $column) => $query->where('group_id', $group->id)->whereDate($column, '>=', $from)->whereDate($column, '<=', $to);
        $meetings = $between(VicobaMeeting::query(), 'meeting_date')->withCount('attendance')->get();
        $different = $meetings->filter(fn (VicobaMeeting $meeting) => $meeting->cash_difference !== null && abs((float) $meeting->cash_difference) > 0.5);
        $uncounted = $meetings->whereNull('cash_counted')->count();
        $loans = $between(VicobaLoan::query(), 'disbursed_at')->get();
        $needed = (int) $group->config['guarantors_needed'];
        $bare = $needed > 0 ? $loans->filter(fn (VicobaLoan $loan) => count($loan->guarantors ?? []) < $needed)->count() : 0;
        $sameHand = $between(VicobaLoanRequest::query(), 'requested_on')->whereNotNull('decided_by')->whereColumn('created_by', 'decided_by')->where('status', '!=', 'Cancelled')->count();
        $late = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->with('repayments')->get()->filter(fn (VicobaLoan $loan) => $loan->arrears > 0);
        $back = $between(VicobaFundLedger::withoutGlobalScope('not_reversed'), 'reversed_at')->whereNotNull('reversed_at')->count() + $between(VicobaTransfer::withoutGlobalScope('not_reversed'), 'reversed_at')->whereNotNull('reversed_at')->count();
        $members = $group->vicobaMembers()->with('client')->where('is_active', true)->get();
        $half = $members->filter(fn (VicobaMember $member) => blank($member->client?->id_number) || ! $member->client?->date_of_birth)->count();
        $unsigned = $members->reject(fn (VicobaMember $member) => (bool) $member->client?->consent_shared)->count();
        $slip = $between(VicobaFundLedger::query(), 'happened_on')->whereIn('place', ['bank', 'mobile'])->whereNull('reference')->count();
        $row = fn (string $label, string $value, bool $isBad = false): array => ['label' => $label, 'value' => $value, 'isBad' => $isBad];

        return [
            'meetings' => $row('Meetings held', number_format($meetings->count()), $meetings->isEmpty()),
            'different' => $row('Meetings where the count did not agree', number_format($different->count()).($different->isNotEmpty() ? ', TZS '.number_format($different->sum(fn (VicobaMeeting $meeting) => abs((float) $meeting->cash_difference))) : ''), $different->isNotEmpty()),
            'uncounted' => $row('Meetings without a count of the money', number_format($uncounted), $uncounted > 0),
            'minutes' => $row('Meetings without minutes', number_format($none = $meetings->filter(fn (VicobaMeeting $meeting) => blank($meeting->minutes))->count()), $none > 0),
            'attendance' => $row('Meetings where nobody was marked', number_format($none = $meetings->where('attendance_count', 0)->count()), $none > 0),
            'loans' => $row('Loans given', number_format($loans->count()).', TZS '.number_format((float) $loans->sum('principal'))),
            'guarantors' => $row('Loans with too few guarantors', number_format($bare), $bare > 0),
            'same_hand' => $row('Requests written and agreed to by one person', number_format($sameHand), $sameHand > 0),
            'late' => $row('Loans late today', number_format($late->count()).($late->isNotEmpty() ? ', TZS '.number_format($late->sum('arrears')) : ''), $late->isNotEmpty()),
            'taken_back' => $row('Entries taken back', number_format($back), $back > 0),
            'rules' => $row('Changes of the rules', number_format($changed = $between(VicobaRuleChange::query(), 'created_at')->count()), $changed > 0),
            'slips' => $row('Bank or phone money without a number', number_format($slip), $slip > 0),
            'register' => $row('Members with an unfinished register', number_format($half).' of '.number_format($members->count()), $half > 0),
            'consent' => $row('Members who have not signed the credit consent', number_format($unsigned).' of '.number_format($members->count()), $unsigned > 0),
            'money' => $row('Money the books say is there', 'TZS '.number_format($group->held('box') + $group->held('bank') + $group->held('mobile') + $group->held('office'))),
        ];
    }
}
