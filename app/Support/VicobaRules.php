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

    /**
     * Where a new group begins; it changes what it wants. One to five shares at a meeting, a loan of up to three times
     * the shares and at most twelve weeks are the usual rules of village savings groups (CARE VSLA training manual).
     */
    public const START = [
        'share_value' => 2000, 'min_shares' => 1, 'max_shares' => 5, 'social_fund_amount' => 1000, 'fine_amount' => 500, 'late_fine' => 200, 'fines_to' => 'loan_fund',
        'max_loan_multiple' => 3, 'interest_rate' => 10, 'interest_per' => 'loan', 'cycle_weeks' => 12, 'loans_need_request' => false, 'guarantors_needed' => 0,
        'cycle_months' => 12, 'meeting_day' => 'Saturday', 'meeting_every' => 'week', 'leader_months' => 12,
    ];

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

    public static function join(Group $group, Client $client): VicobaMember
    {
        $last = $group->vicobaMembers()->pluck('member_no')->map(fn (?string $no) => (int) Str::afterLast((string) $no, '-'))->max();
        $group->members()->attach($client->id, [
            'role' => 'Member', 'member_no' => 'MB-'.$group->code.'-'.str_pad((string) ($last + 1), 2, '0', STR_PAD_LEFT), 'share_capital' => 0, 'social_fund' => 0,
            'joined_at' => today(), 'institution_id' => $group->institution_id,
        ]);

        return $group->vicobaMembers()->where('client_id', $client->id)->latest('id')->firstOrFail();
    }
}
