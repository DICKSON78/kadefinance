<?php

namespace App\Http\Controllers;

use App\Exceptions\ClosedPeriodException;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Group;
use App\Models\InstitutionSetting;
use App\Models\User;
use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Models\VicobaShareMove;
use App\Models\VicobaTerm;
use App\Models\VicobaTransfer;
use App\Services\SmsService;
use App\Services\SubscriptionService;
use App\Services\VicobaFines;
use App\Services\VicobaLeaders;
use App\Services\VicobaLoans;
use App\Services\VicobaMoney;
use App\Services\VicobaPapers;
use App\Support\Tenant;
use App\Support\VicobaRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Everything a group does between its meetings: people, shares, loans, fines, help, money moved and papers. */
class VicobaMoneyController extends Controller
{
    private const AMOUNT = ['required', 'numeric', 'min:1', 'max:100000000000'];

    public function __construct(private VicobaMoney $money) {}

    /** New people are registered as clients too, so the same person can save or borrow elsewhere in the institution. */
    public function members(Request $request, Group $group, SubscriptionService $plans): RedirectResponse
    {
        $this->vicoba($group);
        $data = $request->validate([
            'client_ids' => ['nullable', 'array', 'max:50'],
            'client_ids.*' => ['integer', Tenant::exists('clients')],
            'people' => ['nullable', 'array', 'max:50'],
            'people.*.first_name' => ['nullable', 'string', 'max:100', 'required_with:people.*.last_name,people.*.phone'],
            'people.*.last_name' => ['nullable', 'string', 'max:100', 'required_with:people.*.first_name'],
            'people.*.gender' => ['nullable', Rule::in(['Male', 'Female']), 'required_with:people.*.first_name'],
            'people.*.phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,16}$/', 'required_with:people.*.first_name'],
            'people.*.id_number' => ['nullable', 'string', 'max:60'],
            'people.*.date_of_birth' => ['nullable', 'date', 'before_or_equal:-'.VicobaRules::ADULT.' years', 'after:-120 years'],
            'people.*.consent' => ['nullable', 'boolean'],
        ], messages: ['people.*.date_of_birth.before_or_equal' => 'Members of a group must be at least '.VicobaRules::ADULT.' years old.'], attributes: ['people.*.first_name' => 'first name', 'people.*.last_name' => 'last name', 'people.*.gender' => 'gender', 'people.*.phone' => 'phone', 'people.*.id_number' => 'NIDA number', 'people.*.date_of_birth' => 'date of birth']);
        $people = collect($data['people'] ?? [])->filter(fn (array $person) => filled($person['first_name'] ?? null));
        $known = Client::whereIn('id', $data['client_ids'] ?? [])->whereNotIn('id', $group->vicobaMembers()->select('client_id'))->get();

        if ($people->isEmpty() && $known->isEmpty()) {
            return back()->withErrors(['general' => 'Write at least one member, or choose from those already registered.'])->withInput();
        }

        $institution = Tenant::institution() ?? $group->institution;
        if ($institution && $plans->usage($institution)['clients_limit'] + $people->count() > $institution->limit('clients_limit')) {
            return back()->withErrors(['general' => 'Your plan allows '.number_format($institution->limit('clients_limit')).' people. Upgrade the plan to add more.'])->withInput();
        }

        $join = fn () => DB::transaction(function () use ($people, $known, $group, $institution): void {
            foreach ($people as $person) {
                $known->push(Client::create([
                    'client_no' => Client::nextNumber($institution), 'first_name' => $person['first_name'], 'last_name' => $person['last_name'], 'gender' => $person['gender'],
                    'phone' => preg_replace('/\s+/', '', $person['phone']), 'id_type' => filled($person['id_number'] ?? null) ? 'NIDA' : null, 'id_number' => $person['id_number'] ?? null, 'date_of_birth' => $person['date_of_birth'] ?? null,
                    'consent_shared' => (bool) ($person['consent'] ?? false), 'consent_date' => ($person['consent'] ?? false) ? today() : null,
                    'institution_id' => $group->institution_id, 'branch_id' => $group->branch_id ?? Auth::user()->branch_id, 'registered_by' => Auth::id(), 'is_active' => true,
                ]));
            }
            $known->each(fn (Client $client) => VicobaRules::join($group, $client));
            AuditLog::record('CREATE', $group, $group->code, 'Added '.$known->count().' members to '.$group->name);
        });
        try {
            $join();
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()])->withInput();
        }

        return redirect()->route('vicoba.members', ['group' => $group->id])->with('success', $known->count().' members were added to '.$group->name.'.');
    }

    public function leave(Request $request, VicobaMember $member): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:160'], ...$this->placeRules(), 'died' => ['nullable', 'boolean'],
            'died_on' => [Rule::requiredIf($request->boolean('died')), 'nullable', 'date', 'before_or_equal:today'], 'certificate' => [Rule::requiredIf($request->boolean('died')), 'nullable', 'string', 'max:60'], 'paid_to' => ['nullable', 'string', 'max:160']]);
        $this->vicoba($member->group);

        return $this->tried(function () use ($member, $data, $request): string {
            $death = $request->boolean('died') ? ['died_on' => $data['died_on'], 'certificate' => $data['certificate'], 'to' => $data['paid_to'] ?? null] : null;
            $paid = $this->money->leave($member->group, $member, $data['reason'], Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null, $death);
            if ($death) {
                return 'The account of '.$member->name.' was closed'.($paid > 0 ? ' and the family was paid TZS '.number_format($paid) : '').'.';
            }

            return $member->name.' left the group'.($paid > 0 ? ' and was paid TZS '.number_format($paid) : '').'.';
        });
    }

    public function appoint(Request $request, VicobaLeaders $leaders): RedirectResponse
    {
        $data = $request->validate(['member_id' => $this->memberRule(), 'role' => ['required', Rule::in(['Member', ...VicobaTerm::ROLES])], 'day' => $this->dayRule()]);
        $member = $this->member((int) $data['member_id']);
        $leaders->appoint($member->group, $member, $data['role'], CarbonImmutable::parse($data['day']));

        return back()->with('success', $data['role'] === 'Member' ? $member->name.' no longer holds a post.' : $member->name.' is now '.$data['role'].'.');
    }

    public function minutes(Request $request, VicobaMeeting $meeting): RedirectResponse
    {
        $this->vicoba($meeting->group);
        $data = $request->validate(['place' => ['nullable', 'string', 'max:255'], 'agenda' => ['nullable', 'string', 'max:2000'], 'minutes' => ['nullable', 'string', 'max:20000'], 'cash_counted' => ['nullable', 'numeric', 'min:0', 'max:100000000000']]);
        if ($meeting->status !== 'Open' && ! $request->user()->can('vicoba.decide')) {
            return back()->withErrors(['general' => 'This meeting is closed. Only a director can still change its count or its minutes.']);
        }
        $old = $meeting->only(array_keys($data));
        $wasClosed = $meeting->status !== 'Open';
        $meeting->update($data);
        if ($meeting->wasChanged()) {
            AuditLog::record('UPDATE', $meeting, $meeting->meeting_no, ($wasClosed ? 'Changed after it was closed: ' : 'Wrote the minutes of ').$meeting->meeting_no.', '.$meeting->group->name.AuditLog::changes($meeting), $old, $meeting->only(array_keys($data)));
        }

        return back()->with('success', 'Minutes saved.');
    }

    /** A message to every active member. {name}, {debt}, {date}, {time} and {place} are filled in for each. */
    public function remind(Request $request, Group $group, SmsService $sms): RedirectResponse
    {
        $this->vicoba($group);
        $data = $request->validate(['message' => ['required', 'string', 'max:400']]);
        if (in_array(InstitutionSetting::group($group->institution_id, 'sms_gateway', [])['sms_gateway'] ?: 'log', ['', 'log'], true)) {
            return back()->with('error', 'SMS is not connected yet, so nothing was sent. Connect it under Settings first.');
        }
        $members = $group->vicobaMembers()->with('client')->where('is_active', true)->get()->filter(fn (VicobaMember $member) => filled($member->client?->phone));
        $owed = VicobaLoan::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id')->map->sum('balance');
        $fines = VicobaFine::where('group_id', $group->id)->where('status', 'Open')->get()->groupBy('member_id')->map(fn ($rows) => $rows->sum(fn (VicobaFine $fine) => $fine->owed()));
        $sent = 0;

        foreach ($members as $member) {
            $text = strtr($data['message'], ['{name}' => $member->client->first_name, '{group}' => $group->name, '{date}' => $group->nextMeeting()->format('d/m/Y'), '{time}' => $group->config['meeting_time'] ?? '', '{place}' => $group->config['meeting_place'] ?? '',
                '{debt}' => 'TZS '.number_format((float) $owed->get($member->id, 0) + (float) $fines->get($member->id, 0))]);
            $sent += $sms->send($member->client->phone, $text, $group->institution_id, $group)->status === 'Sent' ? 1 : 0;
        }
        AuditLog::record('UPDATE', $group, $group->code, 'Sent a message to '.$members->count().' members of '.$group->name);

        return $sent > 0 ? back()->with('success', 'The message went to '.$sent.' of '.$members->count().' members.')
            : back()->with('error', 'No message went out. Look at the reason under Messages sent.');
    }

    public function withdrawShares(Request $request): RedirectResponse
    {
        $data = $request->validate(['member_id' => $this->memberRule(), 'shares' => ['required', 'integer', 'min:1', 'max:1000000'], 'reason' => ['required', 'string', 'min:3', 'max:160'], ...$this->placeRules()]);
        $member = $this->member((int) $data['member_id']);
        $amount = $data['shares'] * (float) $member->group->config['share_value'];

        return $this->tried(function () use ($member, $amount, $data): string {
            $paid = $this->money->withdrawShares($member->group, $member, $amount, $data['reason'], Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null);

            return $member->name.' was paid TZS '.number_format($paid).' for '.$data['shares'].' shares'.($paid < $amount ? ' bought for TZS '.number_format($amount).', after the loss of the group' : '').'.';
        });
    }

    public function giveShares(Request $request): RedirectResponse
    {
        $data = $request->validate(['member_id' => $this->memberRule(), 'to_member_id' => $this->memberRule(), 'shares' => ['required', 'integer', 'min:1', 'max:1000000'], 'reason' => ['required', 'string', 'min:3', 'max:160']]);
        [$from, $to] = [$this->member((int) $data['member_id']), $this->member((int) $data['to_member_id'])];

        return $this->tried(function () use ($from, $to, $data): string {
            if ($from->group_id !== $to->group_id) {
                throw new \DomainException('Both members must be in the same group.');
            }
            $this->money->giveShares($from->group, $from, $to, $data['shares'] * (float) $from->group->config['share_value'], $data['reason'], Auth::id());

            return $from->name.' gave '.$data['shares'].' shares to '.$to->name.'.';
        });
    }

    public function askLoan(Request $request): RedirectResponse
    {
        $data = $request->validate(['member_id' => $this->memberRule(), 'amount' => self::AMOUNT, 'weeks' => ['required', 'integer', 'min:1', 'max:260'], 'purpose' => ['nullable', 'string', 'max:160'], 'guarantors' => ['nullable', 'array', 'max:10'], 'guarantors.*' => $this->memberRule()]);
        $member = $this->member((int) $data['member_id']);

        return $this->tried(function () use ($member, $data): string {
            $guarantors = VicobaMember::whereIn('id', $data['guarantors'] ?? [])->where('group_id', $member->group_id)->where('is_active', true)->whereKeyNot($member->id)->pluck('id');
            if ($guarantors->count() !== count(array_unique($data['guarantors'] ?? []))) {
                throw new \DomainException('Guarantors must be other active members of the same group.');
            }
            $loans = app(VicobaLoans::class);
            $loans->endsInCycle($member->group, CarbonImmutable::today(), (int) $data['weeks']);
            $loans->guarantorsStand($member->group, $guarantors->all());
            VicobaLoanRequest::create(['institution_id' => $member->group->institution_id, 'group_id' => $member->group_id, 'member_id' => $member->id, 'amount' => $data['amount'], 'weeks' => $data['weeks'],
                'purpose' => $data['purpose'] ?? null, 'guarantors' => $guarantors->all(), 'status' => 'Waiting', 'requested_on' => today(), 'created_by' => Auth::id()]);

            return 'The request of '.$member->name.' waits for the group to decide.';
        }, 'requests');
    }

    public function decideLoan(Request $request, VicobaLoanRequest $loanRequest): RedirectResponse
    {
        $this->vicoba($loanRequest->group);
        $data = $request->validate(['decision' => ['required', Rule::in(['Approved', 'Refused', 'Cancelled'])], 'decision_note' => ['nullable', 'required_if:decision,Refused', 'string', 'max:160']]);

        return $this->tried(function () use ($loanRequest, $data): string {
            DB::transaction(function () use ($loanRequest, $data): void {
                $one = VicobaLoanRequest::whereKey($loanRequest->id)->lockForUpdate()->firstOrFail();
                if (! in_array($one->status, $data['decision'] === 'Cancelled' ? ['Waiting', 'Approved'] : ['Waiting'], true)) {
                    throw new \DomainException('This request was already decided.');
                }
                if ($data['decision'] === 'Approved' && $one->created_by === Auth::id() && $this->someoneElseDecides($one->group)) {
                    throw new \DomainException('You wrote this request yourself. Somebody else has to agree to it.');
                }
                $needed = (int) $one->group->config['guarantors_needed'];
                if ($data['decision'] === 'Approved' && count($one->guarantors ?? []) < $needed) {
                    throw new \DomainException('The rules of the group ask for '.$needed.' guarantors. Cancel this request and record it again with them.');
                }
                if ($data['decision'] === 'Approved' && VicobaLoanRequest::where('member_id', $one->member_id)->where('status', 'Approved')->exists()) {
                    throw new \DomainException($one->member->name.' already has a request that was agreed to and not yet given.');
                }
                $one->update(['status' => $data['decision'], 'decision_note' => $data['decision_note'] ?? null, 'decided_by' => Auth::id(), 'decided_at' => now()]);
                AuditLog::record('UPDATE', $one, null, 'Loan request of '.$one->member->name.', TZS '.number_format((float) $one->amount).': '.$data['decision']);
            });

            return $data['decision'] === 'Approved' ? 'Agreed. The loan will be ready in the form of the next meeting.' : 'The request was '.strtolower($data['decision']).'.';
        }, 'requests');
    }

    public function payLoan(Request $request, VicobaLoan $loan): RedirectResponse
    {
        $this->vicoba($loan->group);
        $data = $request->validate(['amount' => self::AMOUNT, 'day' => $this->dayRule(), ...$this->placeRules()]);

        return $this->tried(function () use ($loan, $data): string {
            $this->money->payLoan($loan, round((float) $data['amount'], 2), CarbonImmutable::parse($data['day']), Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null);

            return 'Received TZS '.number_format((float) $data['amount']).' for '.$loan->loan_no.'.';
        });
    }

    /** Money that came after the loan was written off. */
    public function recover(Request $request, VicobaLoan $loan): RedirectResponse
    {
        $this->vicoba($loan->group);
        $data = $request->validate(['amount' => self::AMOUNT, 'day' => $this->dayRule(), ...$this->placeRules()]);

        return $this->tried(function () use ($loan, $data): string {
            $this->money->recover($loan, round((float) $data['amount'], 2), CarbonImmutable::parse($data['day']), Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null);

            return 'TZS '.number_format((float) $data['amount']).' came back of '.$loan->loan_no.'.';
        });
    }

    public function restoreLoan(Request $request, VicobaLoan $loan): RedirectResponse
    {
        $this->vicoba($loan->group);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:160']]);

        return $this->tried(function () use ($loan, $data): string {
            $this->money->undoWriteOff($loan, $data['reason'], Auth::id());

            return $loan->loan_no.' is open again.';
        });
    }

    public function emergency(Request $request): RedirectResponse
    {
        $data = $request->validate(['member_id' => $this->memberRule(), 'amount' => self::AMOUNT, 'weeks' => ['required', 'integer', 'min:1', 'max:104'], 'purpose' => ['required', 'string', 'max:160'], 'day' => $this->dayRule(), ...$this->placeRules(), 'guarantors' => ['nullable', 'array', 'max:10'], 'guarantors.*' => $this->memberRule()]);
        $member = $this->member((int) $data['member_id']);

        return $this->tried(function () use ($member, $data): string {
            $guarantors = VicobaMember::whereIn('id', $data['guarantors'] ?? [])->where('group_id', $member->group_id)->whereKeyNot($member->id)->pluck('id')->all();
            $loan = $this->money->emergencyLoan($member->group, $member, round((float) $data['amount'], 2), (int) $data['weeks'], $data['purpose'], $guarantors, CarbonImmutable::parse($data['day']), Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null);

            return $loan->loan_no.' of TZS '.number_format((float) $loan->principal).' was given to '.$member->name.'.';
        });
    }

    /** Money written down wrongly between meetings. */
    public function undo(Request $request, VicobaFundLedger $entry): RedirectResponse
    {
        $this->vicoba($entry->group);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:160']]);

        return $this->tried(function () use ($entry, $data): string {
            $this->money->undo($entry, $data['reason'], Auth::id());

            return 'TZS '.number_format((float) $entry->amount).' was taken back.';
        });
    }

    public function undoMove(Request $request, VicobaTransfer $transfer): RedirectResponse
    {
        $this->vicoba($transfer->group);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:160']]);

        return $this->tried(function () use ($transfer, $data): string {
            $this->money->undoMove($transfer, $data['reason'], Auth::id());

            return 'The move of TZS '.number_format((float) $transfer->amount).' was taken back.';
        });
    }

    public function undoGift(Request $request, VicobaShareMove $move): RedirectResponse
    {
        $this->vicoba($move->group);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:160']]);

        return $this->tried(function () use ($move, $data): string {
            $this->money->undoGift($move, $data['reason'], Auth::id());

            return 'The shares went back to '.$move->member->name.'.';
        });
    }

    public function moreTime(Request $request, VicobaLoan $loan): RedirectResponse
    {
        $this->vicoba($loan->group);
        $data = $request->validate(['weeks' => ['required', 'integer', 'min:1', 'max:104'], 'with_interest' => ['nullable', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:160']]);

        return $this->tried(function () use ($loan, $data, $request): string {
            $this->money->moreTime($loan, (int) $data['weeks'], $request->boolean('with_interest'), $data['reason']);

            return $loan->loan_no.' got '.$data['weeks'].' more weeks.';
        });
    }

    public function writeOffLoan(Request $request, VicobaLoan $loan): RedirectResponse
    {
        $this->vicoba($loan->group);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:160']]);

        return $this->tried(function () use ($loan, $data): string {
            $this->money->writeOffLoan($loan, $data['reason'], Auth::id());

            return $loan->loan_no.' was written off.';
        });
    }

    public function fine(Request $request, VicobaFines $fines): RedirectResponse
    {
        $data = $request->validate(['member_id' => $this->memberRule(), 'reason' => ['required', 'string', 'max:120'], 'amount' => self::AMOUNT, 'day' => $this->dayRule(), 'note' => ['nullable', 'string', 'max:200']]);
        $member = $this->member((int) $data['member_id']);
        $fines->give($member, $data['reason'], round((float) $data['amount'], 2), CarbonImmutable::parse($data['day']), null, Auth::id(), $data['note'] ?? null);

        return back()->with('success', $member->name.' owes a fine of TZS '.number_format((float) $data['amount']).'.');
    }

    public function payFine(Request $request, VicobaFine $fine): RedirectResponse
    {
        $this->vicoba($fine->group);
        $data = $request->validate(['amount' => self::AMOUNT, 'day' => $this->dayRule(), ...$this->placeRules()]);

        return $this->tried(function () use ($fine, $data): string {
            $this->money->payFine($fine, round((float) $data['amount'], 2), CarbonImmutable::parse($data['day']), Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null);

            return 'Fine of TZS '.number_format((float) $data['amount']).' received.';
        });
    }

    public function waiveFine(Request $request, VicobaFine $fine): RedirectResponse
    {
        $this->vicoba($fine->group);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:160']]);

        return $this->tried(function () use ($fine, $data): string {
            $this->money->waiveFine($fine, $data['reason']);

            return 'The fine was let go.';
        });
    }

    public function help(Request $request): RedirectResponse
    {
        $data = $request->validate(['member_id' => $this->memberRule(), 'amount' => self::AMOUNT, 'reason' => ['required', Rule::in(VicobaMoney::HELP)], 'note' => ['nullable', 'string', 'max:200'], 'day' => $this->dayRule(), ...$this->placeRules()]);
        $member = $this->member((int) $data['member_id']);

        return $this->tried(function () use ($member, $data): string {
            $this->money->help($member->group, $member, round((float) $data['amount'], 2), $data['reason'], $data['note'] ?? null, CarbonImmutable::parse($data['day']), Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null);

            return $member->name.' was helped with TZS '.number_format((float) $data['amount']).'.';
        });
    }

    public function move(Request $request): RedirectResponse
    {
        $places = array_keys(VicobaTransfer::PLACES);
        $data = $request->validate(['group_id' => $this->groupRule(), 'from_place' => ['required', Rule::in($places)], 'to_place' => ['required', Rule::in(VicobaTransfer::OWN), 'different:from_place'], 'amount' => self::AMOUNT, 'day' => $this->dayRule(), 'reference' => ['nullable', 'string', 'max:80'], 'note' => ['nullable', 'string', 'max:200']]);
        $group = $this->vicoba(Group::findOrFail($data['group_id']));

        return $this->tried(function () use ($group, $data): string {
            $this->money->move($group, $data['from_place'], $data['to_place'], round((float) $data['amount'], 2), CarbonImmutable::parse($data['day']), $data['reference'] ?? null, $data['note'] ?? null, Auth::id());

            return 'TZS '.number_format((float) $data['amount']).' moved to the '.strtolower(VicobaTransfer::PLACES[$data['to_place']]).'.';
        });
    }

    public function other(Request $request): RedirectResponse
    {
        $data = $request->validate(['group_id' => $this->groupRule(), 'direction' => ['required', Rule::in(['in', 'out'])], 'fund' => ['required', Rule::in(['loan_fund', 'social_fund'])],
            'category' => ['required', Rule::in($request->input('direction') === 'out' ? VicobaMoney::MONEY_OUT : VicobaMoney::MONEY_IN)], 'amount' => self::AMOUNT, 'note' => ['required', 'string', 'max:200'], 'day' => $this->dayRule(), ...$this->placeRules(), 'collateral' => ['nullable', 'numeric', 'min:0', 'max:100000000000']]);
        abort_if($data['direction'] === 'out' && ! $request->user()->can('vicoba.decide'), 403);
        $group = $this->vicoba(Group::findOrFail($data['group_id']));

        return $this->tried(function () use ($group, $data): string {
            $this->money->other($group, $data['fund'], $data['direction'], round((float) $data['amount'], 2), $data['category'], $data['note'], CarbonImmutable::parse($data['day']), Auth::id(), $data['place'] ?? 'box', $data['reference'] ?? null, isset($data['collateral']) ? (float) $data['collateral'] : null);

            return 'TZS '.number_format((float) $data['amount']).($data['direction'] === 'in' ? ' received.' : ' paid out.');
        });
    }

    public function constitution(Request $request, Group $group): RedirectResponse
    {
        $this->vicoba($group);
        $data = $request->validate(['sections' => ['required', 'array'], 'sections.*' => ['nullable', 'string', 'max:10000']]);
        // An emptied part goes back to the text made from the group's rules.
        $group->update(['constitution' => collect($data['sections'])->only(array_keys(VicobaPapers::SECTIONS))->filter(fn (?string $text) => filled($text))->all()]);
        AuditLog::record('UPDATE', $group, $group->code, 'Changed the constitution of '.$group->name);

        return back()->with('success', 'Constitution saved.');
    }

    public function open(Request $request, Group $group): RedirectResponse
    {
        $this->vicoba($group);
        $data = $request->validate(['day' => $this->dayRule(), 'social' => ['nullable', 'numeric', 'min:0', 'max:100000000000'], 'profit' => ['nullable', 'numeric', 'min:0', 'max:100000000000'], 'members' => ['nullable', 'array'],
            'members.*.shares' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'members.*.social' => ['nullable', 'numeric', 'min:0', 'max:100000000000'], 'members.*.loan' => ['nullable', 'numeric', 'min:0', 'max:100000000000'], 'members.*.weeks' => ['nullable', 'integer', 'min:1', 'max:260']]);

        try {
            $this->money->open($group, $data['members'] ?? [], round((float) ($data['social'] ?? 0), 2), round((float) ($data['profit'] ?? 0), 2), CarbonImmutable::parse($data['day']), Auth::id());
        } catch (ClosedPeriodException $e) {
            throw $e;
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return redirect()->route('vicoba.show', $group)->with('success', 'The starting balances of '.$group->name.' are in. You can record the next meeting.');
    }

    /** @param  callable(): string  $do  Returns what to tell the user. */
    private function tried(callable $do, ?string $show = null): RedirectResponse
    {
        try {
            $message = $do();
        } catch (ClosedPeriodException $e) {
            throw $e;
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }

        return ($show ? redirect()->route('vicoba.loans', array_filter(['show' => $show, 'group' => request('group')])) : back())->with('success', $message);
    }

    /** Whether anybody but the one at work may decide about the loans of this group. */
    private function someoneElseDecides(Group $group): bool
    {
        return User::where('institution_id', $group->institution_id)->where('is_active', true)->whereKeyNot(Auth::id())->with('roles')->get()
            ->contains(fn (User $user) => Gate::forUser($user)->allows('vicoba.decide'));
    }

    /** @return array<string, list<mixed>> Where the money was put or taken from, and the number on the slip or the message. */
    private function placeRules(): array
    {
        return ['place' => ['nullable', Rule::in(VicobaTransfer::OWN)], 'reference' => ['nullable', 'string', 'max:80']];
    }

    private function vicoba(?Group $group): Group
    {
        abort_unless($group?->is_vicoba, 404);

        return $group;
    }

    private function member(int $id): VicobaMember
    {
        $member = VicobaMember::with(['client', 'group'])->where('is_active', true)->findOrFail($id);
        $this->vicoba($member->group);

        return $member;
    }

    /** @return list<mixed> */
    private function memberRule(): array
    {
        return ['required', 'integer', Tenant::exists('group_members')];
    }

    /** @return list<mixed> */
    private function groupRule(): array
    {
        return ['required', 'integer', Tenant::exists('groups')];
    }

    /** @return list<string> */
    private function dayRule(): array
    {
        return ['required', 'date', 'before_or_equal:today'];
    }
}
