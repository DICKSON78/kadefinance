<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CollectionCase;
use App\Models\DunningRule;
use App\Models\LoanProduct;
use App\Models\User;
use App\Services\CollectionCases;
use App\Support\MessageText;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The case of one late loan, and the reminders that go out by themselves. */
class CollectionCaseController extends Controller
{
    public function __construct(private readonly CollectionCases $cases) {}

    public function show(CollectionCase $case): View
    {
        $case->load(['loan.client', 'loan.product', 'loan.repayments', 'assignee', 'followUps.officer', 'events.user']);
        $rule = $case->closed_on ? null : $this->cases->ruleFor($case, $case->loan);

        return view('loans.case', [
            'case' => $case,
            'loan' => $case->loan,
            'rule' => $rule,
            'staff' => $this->cases->staff($case->institution_id),
            'earlier' => CollectionCase::where('loan_id', $case->loan_id)->whereKeyNot($case->id)->latest('id')->get(),
            // One line of time: what staff did and what happened by itself.
            'timeline' => $case->followUps->map(fn ($row) => ['at' => $row->last_action_date, 'followUp' => $row])
                ->concat($case->events->map(fn ($row) => ['at' => $row->created_at, 'event' => $row]))->sortByDesc('at')->values(),
        ]);
    }

    public function assign(Request $request, CollectionCase $case): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['required', Rule::in($this->cases->staff($case->institution_id)->pluck('id'))]]);
        $this->cases->assign($case, User::findOrFail($data['assigned_to']), $request->user());

        return back()->with('success', 'The case was given to '.$case->fresh()->assignee->name.'.');
    }

    public function hardship(Request $request, CollectionCase $case): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->cases->hardship($case, $data['reason'], $request->user()), 'Marked as hardship. Reminders stop until new terms are decided.');
    }

    public function close(Request $request, CollectionCase $case): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->cases->close($case, $data['reason'], $request->user()), 'The case was closed.');
    }

    public function rules(): View
    {
        return view('loans.dunning', ['rules' => DunningRule::with('product')->orderBy('from_days')->orderBy('to_days')->get(), 'products' => LoanProduct::where('is_active', true)->orderBy('name')->get(['id', 'name']), 'places' => MessageText::PLACES]);
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $rule = DunningRule::create([...$this->ruleData($request), 'institution_id' => Tenant::currentId(), 'is_active' => true]);
        AuditLog::record('CREATE', $rule, $rule->name, 'Reminder rule added');

        return back()->with('success', 'Saved. It is used from the next morning.');
    }

    public function updateRule(Request $request, DunningRule $rule): RedirectResponse
    {
        $rule->update([...$this->ruleData($request), 'is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $rule, $rule->name, 'Reminder rule changed');

        return back()->with('success', 'Saved.');
    }

    public function destroyRule(DunningRule $rule): RedirectResponse
    {
        $rule->delete();
        AuditLog::record('DELETE', $rule, $rule->name, 'Reminder rule removed');

        return back()->with('success', 'Removed.');
    }

    /** @return array<string, mixed> */
    private function ruleData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'loan_product_id' => ['nullable', Tenant::exists('loan_products')],
            'from_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'to_days' => ['required', 'integer', 'gte:from_days', 'max:3650'],
            'every_days' => ['required', 'integer', 'min:1', 'max:365'],
            'channel' => ['required', Rule::in(array_keys(DunningRule::CHANNELS))],
            'message' => ['required', 'string', 'max:600', function (string $field, mixed $value, Closure $fail): void {
                if ($unknown = MessageText::unknown((string) $value)) {
                    $fail('We do not know {'.implode('}, {', $unknown).'}. Choose from the list.');
                }
            }],
        ]);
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
