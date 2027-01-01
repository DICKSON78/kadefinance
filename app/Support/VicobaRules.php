<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Group;
use App\Models\VicobaMember;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The rules a savings group agrees on, and how a new group and a new member begin. */
class VicobaRules
{
    public const DAYS = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

    public const EVERY = ['week' => 'Every week', '2weeks' => 'Every two weeks', 'month' => 'Every month'];

    /** The size of a community microfinance group: regulation 4(2) of GN 678 of 2019. */
    public const MEMBERS = [10, 50];

    public const ADULT = 18;

    /**
     * Where a new group begins; it changes what it wants. One to five shares at a meeting, a loan of up to three times
     * the shares and at most twelve weeks are the usual rules of village savings groups (CARE VSLA training manual).
     */
    public const START = [
        'share_value' => 2000, 'min_shares' => 1, 'max_shares' => 5, 'social_fund_amount' => 1000, 'fine_amount' => 500, 'late_fine' => 200, 'fines_to' => 'loan_fund',
        'max_loan_multiple' => 3, 'interest_rate' => 10, 'interest_per' => 'loan', 'cycle_weeks' => 12, 'loans_need_request' => false, 'guarantors_needed' => 0,
        'cycle_months' => 12, 'meeting_day' => 'Saturday', 'meeting_every' => 'week', 'leader_months' => 12,
        'emergency_max' => 0, 'emergency_weeks' => 12, 'emergency_rate' => 0, 'social_at_end' => 'keep',
    ];

    /** What each rule is called, where a change of it is shown. */
    public const LABELS = [
        'share_value' => 'Value of a share', 'social_fund_amount' => 'Social fund at each meeting', 'min_shares' => 'Fewest shares at a meeting', 'max_shares' => 'Most shares at a meeting', 'fine_amount' => 'Fine for being absent',
        'late_fine' => 'Fine for being late', 'fines_to' => 'Where fines go', 'other_fines' => 'Other fines', 'max_loan_multiple' => 'Largest loan, times the shares', 'interest_rate' => 'Interest (%)', 'interest_per' => 'How interest is asked',
        'loans_need_request' => 'A request before a loan', 'guarantors_needed' => 'Guarantors for a loan', 'cycle_months' => 'Months in a cycle', 'cycle_weeks' => 'Weeks to repay', 'leader_months' => 'Months leaders stay', 'meeting_day' => 'Meeting day',
        'meeting_every' => 'How often it meets', 'meeting_time' => 'Time', 'meeting_place' => 'Place', 'emergency_max' => 'Largest emergency loan', 'emergency_weeks' => 'Weeks of an emergency loan', 'emergency_rate' => 'Interest of an emergency loan (%)', 'social_at_end' => 'Social fund when a cycle ends',
    ];

    /** Rules about money. The others, such as the place of a meeting, can change at any time. */
    public const OF_MONEY = ['share_value', 'social_fund_amount', 'min_shares', 'max_shares', 'fine_amount', 'late_fine', 'fines_to', 'other_fines', 'max_loan_multiple', 'interest_rate', 'interest_per', 'loans_need_request', 'guarantors_needed', 'cycle_months', 'cycle_weeks', 'emergency_max', 'emergency_weeks', 'emergency_rate', 'social_at_end'];

    /** @return array<string, list<mixed>> */
    public static function validation(bool $isNew): array
    {
        $must = $isNew ? ['required'] : ['sometimes', 'required'];

        return [
            'share_value' => [...$must, 'numeric', 'min:100', 'max:100000000'],
            'social_fund_amount' => [...$must, 'numeric', 'min:0', 'max:100000000'],
            'min_shares' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'max_shares' => ['nullable', 'integer', 'min:0', 'max:1000', ...((int) request('max_shares') > 0 ? ['gte:min_shares'] : [])],
            'fine_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'late_fine' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'fines_to' => ['nullable', Rule::in(['loan_fund', 'social_fund'])],
            'other_fines' => ['nullable', 'array', 'max:12'],
            'other_fines.*.name' => ['nullable', 'string', 'max:80', 'required_with:other_fines.*.amount'],
            'other_fines.*.amount' => ['nullable', 'numeric', 'min:1', 'max:100000000', 'required_with:other_fines.*.name'],
            'max_loan_multiple' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'interest_per' => ['nullable', Rule::in(['loan', 'month'])],
            'loans_need_request' => ['nullable', 'boolean'],
            'guarantors_needed' => ['nullable', 'integer', 'min:0', 'max:10'],
            'cycle_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'cycle_weeks' => ['nullable', 'integer', 'min:1', 'max:260'],
            'leader_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'emergency_max' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'emergency_weeks' => ['nullable', 'integer', 'min:1', 'max:104'],
            'emergency_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'social_at_end' => ['nullable', Rule::in(['keep', 'share'])],
            'meeting_day' => ['nullable', Rule::in(self::DAYS)],
            'meeting_every' => ['nullable', Rule::in(array_keys(self::EVERY))],
            'meeting_time' => ['nullable', 'date_format:H:i'],
            'meeting_place' => ['nullable', 'string', 'max:160'],
        ];
    }

    /**
     * Only what the form sent. An emptied time or place is forgotten; an emptied number keeps the rule as it was.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fromRequest(Request $request, array $data): array
    {
        $rules = collect($data)->only(array_filter(array_keys(self::validation(true)), fn (string $key) => ! str_contains($key, '.')))
            ->filter(fn (mixed $value, string $key) => $value !== null || in_array($key, ['meeting_time', 'meeting_place'], true));

        if ($request->has('other_fines')) {
            $rules['other_fines'] = collect($data['other_fines'] ?? [])->filter(fn (array $fine) => filled($fine['name'] ?? null))->map(fn (array $fine) => ['name' => $fine['name'], 'amount' => (float) $fine['amount']])->values()->all();
        }
        if ($request->has('loans_need_request')) {
            $rules['loans_need_request'] = $request->boolean('loans_need_request');
        }

        return $rules->all();
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, array{from: mixed, to: mixed}> Only what would be different from today.
     */
    public static function changes(Group $group, array $rules): array
    {
        $now = $group->config;
        $same = fn (mixed $a, mixed $b): bool => is_numeric($a) && is_numeric($b) ? (float) $a === (float) $b : (is_array($a) || is_array($b) ? json_encode($a) === json_encode($b) : (string) $a === (string) $b);

        return collect($rules)->reject(fn (mixed $value, string $key) => $same($now[$key] ?? null, $value) || (is_bool($value) && $value === (bool) ($now[$key] ?? false)))
            ->map(fn (mixed $value, string $key) => ['from' => $now[$key] ?? null, 'to' => $value])->all();
    }

    /** A rule as words. */
    public static function say(string $key, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' || $value === [] => 'none',
            is_bool($value) || $key === 'loans_need_request' => $value ? 'yes' : 'no',
            is_array($value) => collect($value)->map(fn (array $one) => $one['name'].' '.number_format((float) $one['amount']))->implode(', '),
            $key === 'fines_to' => $value === 'loan_fund' ? 'loan fund' : 'social fund',
            $key === 'interest_per' => $value === 'loan' ? 'once for the loan' : 'every four weeks',
            $key === 'meeting_every' => strtolower(self::EVERY[$value] ?? $value),
            $key === 'social_at_end' => $value === 'share' ? 'shared equally' : 'stays with the group',
            is_numeric($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            default => (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, mixed>  $more
     */
    public static function newGroup(?int $institutionId, string $name, array $rules = [], array $more = []): Group
    {
        $last = Group::withoutGlobalScopes()->where('institution_id', $institutionId)->where('is_vicoba', true)->pluck('code')->map(fn (?string $code) => (int) Str::afterLast((string) $code, '-'))->max();

        return Group::create($more + [
            'name' => $name, 'code' => 'VG-'.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT), 'description' => 'VICOBA group', 'institution_id' => $institutionId,
            'is_vicoba' => true, 'is_active' => true, 'loan_fund' => 0, 'social_fund' => 0, 'vicoba_config' => $rules + self::START,
            'cycle_number' => 1, 'cycle_status' => 'Active', 'cycle_started_at' => today(),
        ]);
    }

    /**
     * Who may be in a community microfinance group: 10 to 50 people (regulation 4), grown up, each once.
     *
     * @throws \DomainException
     */
    public static function mayJoin(Group $group, Client $client): void
    {
        $name = $client->full_name;
        if ($client->died_on) {
            throw new \DomainException($name.' is written as dead.');
        }
        if ($client->date_of_birth && $client->date_of_birth->age < self::ADULT) {
            throw new \DomainException($name.' is '.$client->date_of_birth->age.' years old. Members of a group must be at least '.self::ADULT.'.');
        }
        if ($group->vicobaMembers()->where('is_active', true)->where('client_id', '!=', $client->id)->count() >= self::MEMBERS[1]) {
            throw new \DomainException($group->name.' already has '.self::MEMBERS[1].' members, the most the law allows (GN 678 of 2019). Start another group.');
        }
        $twin = filled($client->id_number) ? $group->vicobaMembers()->where('is_active', true)->whereHas('client', fn ($query) => $query->where('id_number', $client->id_number)->whereKeyNot($client->id))->with('client')->first() : null;
        if ($twin) {
            throw new \DomainException($name.' has the same identity number as '.$twin->name.', who is already in the group.');
        }
    }

    public static function join(Group $group, Client $client): VicobaMember
    {
        self::mayJoin($group, $client);
        if ($group->vicobaMembers()->where('client_id', $client->id)->exists()) {
            throw new \DomainException($client->full_name.' is already on the register of '.$group->name.'.');
        }
        $last = $group->vicobaMembers()->pluck('member_no')->map(fn (?string $no) => (int) Str::afterLast((string) $no, '-'))->max();
        $group->members()->attach($client->id, [
            'role' => 'Member', 'member_no' => 'MB-'.$group->code.'-'.str_pad((string) ($last + 1), 2, '0', STR_PAD_LEFT), 'share_capital' => 0, 'social_fund' => 0,
            'joined_at' => today(), 'institution_id' => $group->institution_id,
        ]);

        return $group->vicobaMembers()->where('client_id', $client->id)->latest('id')->firstOrFail();
    }
}
