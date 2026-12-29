<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use App\Services\Alerts;
use App\Services\BranchCash;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Cash that goes from one branch to another. */
class BranchCashController extends Controller
{
    public function __construct(private readonly BranchCash $cash) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $own = $this->ownBranch($user);
        $rows = BranchTransfer::with(['fromBranch', 'toBranch', 'sender', 'receiver'])->when($own, fn ($query) => $query->where(fn ($any) => $any->where('from_branch_id', $own)->orWhere('to_branch_id', $own)))->latest('id');

        return view('accounting.branch_cash', [
            'coming' => (clone $rows)->where('status', BranchTransfer::ON_THE_WAY)->get(),
            'transfers' => (clone $rows)->where('status', '!=', BranchTransfer::ON_THE_WAY)->paginate(20),
            'branches' => Branch::withoutGlobalScope(BranchScope::class)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'holdings' => $this->cash->holdings(),
            'own' => $own,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_branch_id' => ['required', Tenant::exists('branches')],
            'to_branch_id' => ['required', 'different:from_branch_id', Tenant::exists('branches')],
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', Rule::in(array_keys(BranchTransfer::PLACES))],
            'sent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['to_branch_id.different' => 'Choose another branch.']);
        $own = $this->ownBranch($request->user());
        abort_if($own && $own !== (int) $data['from_branch_id'], 403, 'You can send only what your own branch has.');
        $branch = fn (string $field): Branch => Branch::withoutGlobalScope(BranchScope::class)->findOrFail($data[$field]);

        $transfer = $this->cash->send($branch('from_branch_id'), $branch('to_branch_id'), (float) $data['amount'], $data['payment_method'], Carbon::parse($data['sent_on']), $data['note'] ?? null, $request->user());
        app(Alerts::class)->branchCashSent($transfer);

        return back()->with('success', $transfer->transfer_no.' is on the way to '.$transfer->toBranch->name.'.');
    }

    public function receive(Request $request, BranchTransfer $transfer): RedirectResponse
    {
        $data = $request->validate(['payment_method' => ['required', Rule::in(array_keys(BranchTransfer::PLACES))]]);
        $own = $this->ownBranch($request->user());
        abort_if($own && $own !== $transfer->to_branch_id, 403, 'The branch that gets the money has to count it.');

        return $this->attempt(fn () => $this->cash->receive($transfer, $data['payment_method'], $request->user()), 'TZS '.number_format($transfer->amount).' was counted.');
    }

    public function takeBack(Request $request, BranchTransfer $transfer): RedirectResponse
    {
        $user = $request->user();
        abort_unless($transfer->sent_by === $user->id || $user->can('till.review'), 403, 'Only whoever sent the money can take it back.');

        return $this->attempt(fn () => $this->cash->takeBack($transfer, $user), 'The money is back at '.$transfer->fromBranch->name.'.');
    }

    /** A cashier works for one branch; whoever reviews tills works for all of them. */
    private function ownBranch(User $user): ?int
    {
        return $user->can('till.review') ? BranchScope::branchId() : ($user->branch_id ? (int) $user->branch_id : null);
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();

            return back()->with('success', $done);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }
    }
}
