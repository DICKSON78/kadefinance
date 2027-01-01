<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaFine;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMember;
use App\Services\VicobaLoans;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Recording a meeting of a group where there is no internet (resources/js/meeting). */
class VicobaAwayController extends Controller
{
    /** The page is kept on the device, so nothing of an institution or a person may stand on it. Asked for as data, it says who is there: what is needed to send a meeting, and the groups that can be taken along. */
    public function page(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('vicoba.away');
        }

        $groups = Group::where('is_vicoba', true)->where('cycle_status', 'Active')
            ->withCount(['vicobaMembers as members_count' => fn (Builder $query) => $query->where('is_active', true)])->orderBy('name')->get();

        return response()->json([
            'token' => csrf_token(),
            'groups' => $groups->where('members_count', '>', 0)->map(fn (Group $group): array => [
                'id' => $group->id, 'name' => $group->name, 'members' => $group->members_count, 'next' => $group->nextMeeting()->toDateString(),
            ])->values(),
        ]);
    }

    /** What is needed to record the next meeting of one group: names and figures only, no phone numbers or pictures. */
    public function take(Group $group, VicobaLoans $loans): JsonResponse
    {
        abort_unless($group->is_vicoba, 404);
        if ($group->cycle_status !== 'Active') {
            throw new \DomainException('The cycle has been shared out. Start a new cycle before recording a meeting.');
        }

        $rules = $group->config;
        $last = $group->meetings()->max('meeting_date');
        $begin = CarbonImmutable::parse($group->cycle_started_at ?? '2000-01-01')->startOfDay();
        $owed = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->orderBy('id')->get()->groupBy('member_id');
        $fines = VicobaFine::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id');
        $requests = VicobaLoanRequest::where('group_id', $group->id)->where('status', 'Approved')->orderBy('id')->get()->groupBy('member_id')->map->first();
        $members = $group->vicobaMembers()->with('client')->where('is_active', true)->get()->sortBy(fn (VicobaMember $member) => $member->name)->values();

        AuditLog::record('EXPORT', $group, $group->code, 'Took the members and figures of '.$group->name.' on a device, to record a meeting without internet');

        return response()->json([
            'group' => $group->only(['id', 'name']),
            'institution' => $group->institution_id,
            'box' => $group->box_money,
            'fund' => (float) $group->loan_fund,
            'from' => ($last ? CarbonImmutable::parse($last)->addDay()->max($begin) : $begin)->toDateString(),
            'ends' => $loans->cycleEnd($group)->toDateString(),
            'rules' => [
                'share_value' => (float) $rules['share_value'], 'min_shares' => (int) $rules['min_shares'], 'max_shares' => (int) $rules['max_shares'],
                'social' => (float) $rules['social_fund_amount'], 'absent_fine' => (float) $rules['fine_amount'], 'late_fine' => (float) $rules['late_fine'],
                'multiple' => (float) $rules['max_loan_multiple'], 'fines_to' => $rules['fines_to'], 'needs_request' => (bool) $rules['loans_need_request'], 'place' => $rules['meeting_place'],
            ],
            'members' => $members->map(fn (VicobaMember $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'shares' => (float) $member->share_capital,
                'fine' => round((float) $fines->get($member->id, collect())->sum(fn (VicobaFine $fine) => $fine->owed()), 2),
                'loans' => $owed->get($member->id, collect())->map(fn (VicobaLoan $loan): array => [
                    'balance' => (float) $loan->balance, 'total' => (float) $loan->total_payable, 'weekly' => (float) $loan->weekly_installment, 'paid' => (float) $loan->paid,
                    'from' => $loan->disbursed_at->toDateString(), 'social' => $loan->isEmergency(),
                ])->values(),
                'request' => ($request = $requests->get($member->id)) ? ['amount' => (float) $request->amount, 'weeks' => (int) $request->weeks, 'stands' => $this->stands($loans, $group, $request)] : null,
            ]),
        ]);
    }

    private function stands(VicobaLoans $loans, Group $group, VicobaLoanRequest $request): bool
    {
        try {
            $loans->guarantorsStand($group, $request->guarantors ?? []);

            return true;
        } catch (\DomainException) {
            return false;
        }
    }
}
