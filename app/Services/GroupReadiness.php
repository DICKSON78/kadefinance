<?php

namespace App\Services;

use App\Models\Group;
use App\Models\InstitutionSetting;
use App\Models\VicobaLoan;
use App\Models\VicobaMember;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * How far a savings group is from a council loan: the published requirements it
 * meets, and what its own records say about how it handles money.
 *
 * A requirement is `met`, `not_met`, `missing` (nobody recorded it) or `review`
 * (recorded, but the published sources leave the decision to the council).
 */
class GroupReadiness
{
    public const LEADERS = ['Chairperson', 'Secretary', 'Treasurer'];

    /** @return array<string, mixed> */
    public function assess(Group $group): array
    {
        return $this->forGroups(new EloquentCollection([$group]))->first();
    }

    /**
     * @param  EloquentCollection<int, Group>  $groups
     * @return Collection<int, array<string, mixed>> Assessments by group id.
     */
    public function forGroups(EloquentCollection $groups): Collection
    {
        $groups->load(['vicobaMembers.client', 'vicobaLoans.repayments']);
        $groups->load(['meetings' => fn ($query) => $query->with('items')->withCount('items')->orderByDesc('meeting_date')->orderByDesc('id')]);
        $limits = $groups->pluck('institution_id')->unique()->mapWithKeys(fn ($id) => [$id => $this->limits($id)]);

        return $groups->mapWithKeys(function (Group $group) use ($limits): array {
            $requirements = $this->requirements($group, $limits[$group->institution_id]);
            $performance = $this->performance($group);
            $states = array_count_values(array_column($requirements, 'state'));
            $measured = array_filter($performance, fn (array $measure) => $measure['grade'] !== 'none');

            return [$group->id => [
                'group' => $group,
                'category' => config('council_loans.categories.'.($group->council_profile['category'] ?? '').'.label'),
                'status' => match (true) {
                    isset($states['not_met']) => 'not_yet',
                    isset($states['missing']) => 'incomplete',
                    default => 'ready',
                },
                'requirements' => $requirements,
                'met' => $states['met'] ?? 0,
                'performance' => $performance,
                'strong' => count(array_filter($measured, fn (array $measure) => $measure['grade'] === 'good')),
                'measured' => count($measured),
                'savings' => $this->savingsPace($group),
            ]];
        });
    }

    /** @return array{min_members: int, youth_min_age: int, youth_max_age: int, min_disability: int} */
    public function limits(?int $institutionId): array
    {
        $own = $institutionId ? InstitutionSetting::where('institution_id', $institutionId)
            ->whereIn('setting_key', ['council_min_members', 'council_youth_max_age'])->pluck('setting_value', 'setting_key') : collect();

        return [
            'min_members' => (int) ($own['council_min_members'] ?? config('council_loans.min_members')),
            'youth_min_age' => (int) config('council_loans.youth_min_age'),
            'youth_max_age' => (int) ($own['council_youth_max_age'] ?? config('council_loans.youth_max_age')),
            'min_disability' => (int) config('council_loans.categories.disability.min_members'),
        ];
    }

    /** @return Collection<int, VicobaMember> */
    private function activeMembers(Group $group): Collection
    {
        return $group->vicobaMembers->filter(fn (VicobaMember $member) => $member->is_active)->values();
    }

    /**
     * @param  array{min_members: int, youth_min_age: int, youth_max_age: int, min_disability: int}  $limits
     * @return list<array{label: string, state: string, detail: string, sources: list<string>}>
     */
    private function requirements(Group $group, array $limits): array
    {
        $profile = $group->council_profile ?? [];
        $members = $this->activeMembers($group);
        $total = $members->count();
        $recorded = fn (string $label, string $key, string $missing, array $sources, ?string $detail = null) => [
            'label' => $label,
            'state' => filled($profile[$key] ?? null) ? 'met' : 'missing',
            'detail' => filled($profile[$key] ?? null) ? ($detail ?? (string) $profile[$key]) : $missing,
            'sources' => $sources,
        ];

        $noId = $members->filter(fn ($member) => blank($member->client?->id_number))->count();
        $employed = $members->filter(fn ($member) => $member->client?->is_formally_employed === true)->count();
        $notAsked = $members->filter(fn ($member) => $member->client?->is_formally_employed === null)->count();
        $debt = $profile['owes_council'] ?? null;
        $isDisability = ($profile['category'] ?? null) === 'disability';
        $least = $isDisability ? $limits['min_disability'] : $limits['min_members'];
        $bank = array_filter([$profile['bank_name'] ?? null, $profile['bank_account_no'] ?? null]);

        return [
            $this->categoryRequirement($profile['category'] ?? null, $members, $limits),
            [
                'label' => 'Enough members',
                'state' => $total >= $least ? 'met' : 'not_met',
                'detail' => "{$total} active members; at least {$least} expected.".($isDisability ? ' A person with a disability may also borrow alone.' : ''),
                'sources' => ['minister', 'repoa'],
            ],
            [
                'label' => 'Members are not in formal employment',
                'state' => match (true) {
                    $employed > 0 => 'not_met', $notAsked > 0 || $total === 0 => 'missing', default => 'met'
                },
                'detail' => match (true) {
                    $employed > 0 => "{$employed} of {$total} members are formally employed.",
                    $total === 0 => 'The group has no active members.',
                    $notAsked > 0 => "Not recorded for {$notAsked} of {$total} members.",
                    default => 'No member is formally employed.',
                },
                'sources' => ['ansaf'],
            ],
            [
                'label' => 'Identity number for every member',
                'state' => $noId > 0 || $total === 0 ? 'missing' : 'met',
                'detail' => $noId > 0 || $total === 0 ? "Not recorded for {$noId} of {$total} members." : "Recorded for all {$total} members.",
                'sources' => ['repoa'],
            ],
            $recorded('Registered, with a certificate', 'registration_no', 'No registration number recorded.', ['act', 'tanga'],
                'No. '.($profile['registration_no'] ?? '').(filled($profile['registered_at'] ?? null) ? ', '.date('d M Y', strtotime($profile['registered_at'])) : '')),
            [
                'label' => 'Group bank account',
                'state' => count($bank) === 2 ? 'met' : 'missing',
                'detail' => count($bank) === 2 ? implode(' ', $bank) : 'Bank name or account number not recorded.',
                'sources' => ['repoa', 'tanga'],
            ],
            $recorded('Group constitution', 'constitution', 'Not confirmed yet.', ['repoa'], 'Written and registered.'),
            $recorded('Taxpayer number (TIN)', 'tin', 'No TIN recorded.', ['repoa']),
            $recorded('A running business or a workable plan', 'activity', 'Not described yet.', ['tanga']),
            $recorded('Plan for using the loan', 'loan_purpose', 'Not described yet.', ['tanga']),
            [
                'label' => 'No unpaid council loan',
                'state' => match ($debt) {
                    null => 'missing', true => 'not_met', default => 'met'
                },
                'detail' => match ($debt) {
                    null => 'Not recorded.', true => 'The group still owes an earlier council loan.', default => 'The group owes no earlier council loan.'
                },
                'sources' => ['tanga'],
            ],
        ];
    }

    /**
     * @param  Collection<int, VicobaMember>  $members
     * @param  array{min_members: int, youth_min_age: int, youth_max_age: int, min_disability: int}  $limits
     * @return array{label: string, state: string, detail: string, sources: list<string>}
     */
    private function categoryRequirement(?string $category, Collection $members, array $limits): array
    {
        $total = $members->count();
        [$label, $noun, $sources, $test] = match ($category) {
            'women' => ['Members are women', 'women', ['act'], fn ($client) => $client?->gender === null ? null : $client->gender === 'Female'],
            'youth' => ["Members are aged {$limits['youth_min_age']} to {$limits['youth_max_age']}", 'in that age range', ['act', 'kahama', 'tanga_new'],
                fn ($client) => $client?->date_of_birth === null ? null : ($client->date_of_birth->age >= $limits['youth_min_age'] && $client->date_of_birth->age <= $limits['youth_max_age'])],
            'disability' => ['Members are persons with disabilities', 'persons with disabilities', ['act'], fn ($client) => $client?->has_disability],
            default => ['Group category chosen', '', ['act'], null],
        };

        if (! $test || $total === 0) {
            return ['label' => $label, 'state' => 'missing', 'detail' => $test ? 'The group has no active members.' : 'Choose women, youth or persons with disabilities.', 'sources' => $sources];
        }

        $answers = $members->map(fn (VicobaMember $member) => $test($member->client));
        $unknown = $answers->filter(fn ($answer) => $answer === null)->count();
        $matching = $answers->filter()->count();

        return ['label' => $label, 'sources' => $sources, ...match (true) {
            $unknown > 0 => ['state' => 'missing', 'detail' => "Not recorded for {$unknown} of {$total} members."],
            $matching === $total => ['state' => 'met', 'detail' => "All {$total} members are {$noun}."],
            $category === 'youth' => ['state' => 'not_met', 'detail' => "{$matching} of {$total} members are {$noun}."],
            default => ['state' => 'review', 'detail' => "{$matching} of {$total} members are {$noun}. The council decides on mixed groups."],
        }];
    }

    /**
     * What the group's own books show. The grade limits are FedhaDesk's, not a council rule.
     *
     * @return list<array{label: string, value: string, grade: string, detail: string}>
     */
    private function performance(Group $group): array
    {
        $meetings = $group->meetings;
        $first = $meetings->min('meeting_date');
        $members = $this->activeMembers($group);
        $since = fn (int $days) => $meetings->filter(fn ($meeting) => $meeting->meeting_date->gt(today()->subDays($days)));
        $grade = fn (float $value, float $good, float $fair) => $value >= $good ? 'good' : ($value >= $fair ? 'fair' : 'weak');
        $none = fn (string $label, string $detail) => ['label' => $label, 'value' => '—', 'grade' => 'none', 'detail' => $detail];

        $rows = [];

        if ($first) {
            // A group is measured by its own rule: weekly, every two weeks or monthly.
            [$days, $label, $noun] = ['2weeks' => [14, 'Meets every two weeks', 'expected'], 'month' => [30.4, 'Meets every month', 'expected']][$group->config['meeting_every']] ?? [7, 'Meets every week', 'weeks'];
            $span = $days > 20 ? 182 : 84;
            $expected = max(1, (int) floor(min($span, $first->diffInDays(today()) + $days) / $days));
            $held = $since($span)->unique(fn ($meeting) => $meeting->meeting_date->toDateString())->count();
            $rate = min(100, $held / $expected * 100);
            $rows[] = ['label' => $label, 'value' => round($rate).'%', 'grade' => $grade($rate, 80, 50), 'detail' => "{$held} meetings held of {$expected} {$noun}."];
        } else {
            $rows[] = $none('Meets as agreed', 'No meeting recorded yet.');
        }

        $savers = $since(90)->flatMap->items->where('shares', '>', 0)->pluck('member_id')->unique()->intersect($members->pluck('id'))->count();
        $rows[] = $first && $members->isNotEmpty()
            ? ['label' => 'Members who save', 'value' => round($rate = $savers / $members->count() * 100).'%', 'grade' => $grade($rate, 80, 50), 'detail' => "{$savers} of {$members->count()} members bought shares in the last 90 days."]
            : $none('Members who save', 'No meeting recorded yet.');

        $recent = (float) $since(90)->sum('shares_collected');
        $before = (float) $since(180)->sum('shares_collected') - $recent;
        $rows[] = $first?->lte(today()->subDays(180)) && $before > 0
            ? ['label' => 'Savings keep up', 'value' => ($change = round(($recent / $before - 1) * 100)) > 0 ? "+{$change}%" : "{$change}%", 'grade' => $grade($recent / $before, 1, .75), 'detail' => 'Shares bought in the last 90 days against the 90 before.']
            : $none('Savings keep up', 'Needs six months of meetings.');

        $loans = $group->vicobaLoans;
        $due = (float) $loans->sum(fn (VicobaLoan $loan) => (float) $loan->expected_paid);
        $paid = (float) $loans->sum(fn (VicobaLoan $loan) => min((float) $loan->paid, (float) $loan->expected_paid));
        $rows[] = $due > 0
            ? ['label' => 'Members repay the group', 'value' => round($rate = $paid / $due * 100).'%', 'grade' => $grade($rate, 95, 80), 'detail' => 'TZS '.number_format($paid).' paid of TZS '.number_format($due).' due so far on '.$loans->count().' internal loans.']
            : $none('Members repay the group', 'No internal loan has fallen due yet.');

        $leaders = array_intersect(self::LEADERS, $members->pluck('role')->all());
        $absent = array_diff(self::LEADERS, $leaders);
        $rows[] = ['label' => 'Leaders in place', 'value' => count($leaders).' of 3', 'grade' => $grade(count($leaders), 3, 2), 'detail' => $absent ? 'Without a '.strtolower(implode(' or ', $absent)).'.' : 'Chairperson, secretary and treasurer.'];

        return $rows;
    }

    /**
     * What the group saves in a month now, and so what it could pay back within a year.
     *
     * @return array{monthly: float, yearly: float, requested: ?float, months: ?int}
     */
    private function savingsPace(Group $group): array
    {
        $recent = $group->meetings->filter(fn ($meeting) => $meeting->meeting_date->gt(today()->subDays(180)));
        $first = $group->meetings->min('meeting_date');
        $months = $first ? max(1, min(180, $first->diffInDays(today())) / 30) : 1;
        $monthly = round((float) $recent->sum('shares_collected') / $months, 2);
        $requested = filled($group->council_profile['amount_requested'] ?? null) ? (float) $group->council_profile['amount_requested'] : null;

        return [
            'monthly' => $monthly,
            'yearly' => $monthly * 12,
            'requested' => $requested,
            'months' => $requested && $monthly > 0 ? (int) ceil($requested / $monthly) : null,
        ];
    }
}
