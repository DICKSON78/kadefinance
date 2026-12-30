<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\Loan;
use App\Models\LoanOfficerChange;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use App\Services\Alerts;
use App\Services\ClientMoves;
use App\Services\ListCards;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Clients who change branch, and loans that change officer. */
class ClientMoveController extends Controller
{
    public function __construct(private readonly ClientMoves $moves) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $from = $request->integer('from') ?: null;
        // A limited user sees moves out of, and into, their own branch.
        $limit = BranchScope::branchId();
        $moves = ClientMove::with(['client', 'fromBranch', 'toBranch', 'officer', 'asker', 'decider'])
            ->when($limit, fn ($query) => $query->where(fn ($any) => $any->where('from_branch_id', $limit)->orWhere('to_branch_id', $limit)))->latest('id');

        return view('clients.moves', ['cards' => app(ListCards::class)->moves(),
            'waiting' => (clone $moves)->where('status', ClientMove::WAITING)->get()->each(fn (ClientMove $move) => $move->mayAnswer = $this->moves->mayAnswer($move, $user)),
            'done' => (clone $moves)->where('status', '!=', ClientMove::WAITING)->listing(),
            // Where a client can go is not limited to the user's own branch.
            'branches' => Branch::withoutGlobalScope(BranchScope::class)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'client' => $request->filled('client') ? Client::find($request->integer('client')) : null,
            'officers' => $this->officers(),
            'from' => $from,
            'loans' => $from && $user->can('loans.reassign') ? Loan::with('client')->where('loan_officer_id', $from)->whereIn('status', ClientMoves::OPEN_LOANS)->orderBy('loan_no')->get() : collect(),
            'changes' => $user->can('loans.reassign') ? LoanOfficerChange::with(['loan.client', 'from', 'to'])->latest('id')->limit(15)->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_no' => ['required', 'string'],
            'to_branch_id' => ['required', Tenant::exists('branches')],
            'to_officer_id' => ['nullable', Tenant::exists('users')],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $client = Client::where('client_no', trim(strtok($data['client_no'], ' ')))->first();
        if (! $client) {
            return back()->withErrors(['client_no' => 'No client has this number.'])->withInput();
        }

        return $this->attempt(function () use ($client, $data, $request): string {
            $move = $this->moves->ask($client, Branch::withoutGlobalScope(BranchScope::class)->findOrFail($data['to_branch_id']), User::find($data['to_officer_id'] ?? null), $data['reason'] ?? null, $request->user());
            if ($request->user()->isAdministrator()) {
                $this->moves->accept($move, $request->user());
                app(Alerts::class)->clientMoveAnswered($move);

                return $client->full_name.' is now at '.$move->toBranch->name.'.';
            }
            app(Alerts::class)->clientMoveAsked($move);

            return 'Asked. '.$move->toBranch->name.' has to agree.';
        });
    }

    public function accept(Request $request, ClientMove $move): RedirectResponse
    {
        abort_unless($this->moves->mayAnswer($move, $request->user()), 403, 'The branch that takes the client has to answer.');

        return $this->attempt(function () use ($move, $request): string {
            $this->moves->accept($move, $request->user());
            app(Alerts::class)->clientMoveAnswered($move);

            return $move->client->full_name.' is now at '.$move->toBranch->name.'.';
        });
    }

    public function refuse(Request $request, ClientMove $move): RedirectResponse
    {
        abort_unless($move->asked_by === $request->user()->id || $this->moves->mayAnswer($move, $request->user()), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        return $this->attempt(function () use ($move, $request, $data): string {
            $this->moves->refuse($move, $request->user(), $data['note'] ?? null);
            app(Alerts::class)->clientMoveAnswered($move);

            return $move->client->full_name.' stays where they are.';
        });
    }

    public function reassign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to_id' => ['required', Rule::in($this->officers()->pluck('id'))],
            'loans' => ['required', 'array', 'min:1'],
            'loans.*' => ['integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['loans.required' => 'Choose at least one loan.', 'to_id.in' => 'This person cannot look after loans.']);
        $loans = Loan::whereKey($data['loans'])->whereIn('status', ClientMoves::OPEN_LOANS)->get();
        $to = User::findOrFail($data['to_id']);
        $count = $this->moves->giveLoans($loans, $to, $data['reason'] ?? null, $request->user()->id);

        return redirect()->route('clients.moves')->with('success', $count.' loan(s) now belong to '.$to->name.'.');
    }

    /** @return Collection<int, User> Staff who can look after loans. */
    private function officers(): Collection
    {
        return User::where('institution_id', Tenant::currentId())->where('is_active', true)->with('roles')->orderBy('name')->get()->filter(fn (User $user) => $user->can('loans.apply'))->values()->toBase();
    }

    private function attempt(callable $work): RedirectResponse
    {
        try {
            return back()->with('success', $work());
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()])->withInput();
        }
    }
}
