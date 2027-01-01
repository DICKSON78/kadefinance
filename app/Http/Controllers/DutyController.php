<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ComplianceDuty;
use App\Models\ComplianceDutyRecord;
use App\Models\Document;
use App\Models\User;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** What the law asks for every year or quarter, and the proof that it was done. */
class DutyController extends Controller
{
    public function index(): View
    {
        $every = ComplianceDuty::with(['user', 'records.documents', 'records.author'])->orderBy('next_on')->get();

        return view('compliance.duties', [
            'duties' => $every, 'late' => $every->filter(fn (ComplianceDuty $one): bool => $one->isLate())->count(), 'soon' => $every->filter(fn (ComplianceDuty $one): bool => ! $one->isLate() && $one->next_on->lte(today()->addDays(30)))->count(),
            'done' => ComplianceDutyRecord::where('done_on', '>=', now()->startOfYear())->count(), 'staff' => User::where('institution_id', Tenant::require())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'isInsurer' => (bool) Tenant::institution()?->isInsurer(),
        ]);
    }

    /** The usual ones of a lender, at once. Those already there stay as they are. */
    public function usual(): RedirectResponse
    {
        $has = ComplianceDuty::pluck('name')->all();
        $added = 0;
        foreach (ComplianceDuty::USUAL as [$name, $law, $months]) {
            if (! in_array($name, $has, true)) {
                ComplianceDuty::create(['institution_id' => Tenant::require(), 'name' => $name, 'law' => $law, 'every_months' => $months, 'next_on' => today()->addDays(30)]);
                $added++;
            }
        }

        return back()->with('success', $added ? $added.' duties added. Each waits for its first time within 30 days.' : 'They are all here already.');
    }

    public function store(Request $request): RedirectResponse
    {
        ComplianceDuty::create($this->data($request) + ['institution_id' => Tenant::require()]);

        return back()->with('success', 'Duty added.');
    }

    public function update(Request $request, ComplianceDuty $duty): RedirectResponse
    {
        $duty->update($this->data($request));

        return back()->with('success', 'Duty changed.');
    }

    /** One with a record is proof, so it stays. */
    public function destroy(ComplianceDuty $duty): RedirectResponse
    {
        if ($duty->records()->exists()) {
            throw new \DomainException('This duty has records, and they are your proof. It cannot be taken away.');
        }
        $duty->delete();

        return back()->with('success', 'Duty taken away.');
    }

    public function done(Request $request, ComplianceDuty $duty): RedirectResponse
    {
        $data = $request->validate([
            'done_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:2000'],
            'people' => ['nullable', 'array'], 'people.*' => ['integer', Tenant::exists('users')], 'file' => ['nullable', ...Document::fileRules()],
        ], [], ['done_on' => 'day']);
        DB::transaction(function () use ($request, $duty, $data): void {
            $record = $duty->records()->create([
                'institution_id' => $duty->institution_id, 'done_on' => $data['done_on'], 'note' => $data['note'] ?? null, 'created_by' => Auth::id(),
                // The names stay as they were, also when somebody leaves.
                'people' => User::whereKey($data['people'] ?? [])->orderBy('name')->pluck('name')->all(),
            ]);
            if ($request->hasFile('file')) {
                Document::attach($record, $request->file('file'), 'Proof');
            }
            $next = Carbon::parse($data['done_on'])->addMonthsNoOverflow($duty->every_months);
            if ($next->gt($duty->next_on) || $duty->isLate()) {
                $duty->update(['next_on' => $next]);
            }
        });
        AuditLog::record('UPDATE', $duty, null, $duty->name.' was done on '.Carbon::parse($data['done_on'])->format('d M Y'));

        return back()->with('success', 'Written down. Next time by '.$duty->next_on->format('d M Y').'.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'], 'law' => ['nullable', 'string', 'max:255'], 'every_months' => ['required', 'integer', 'between:1,60'], 'next_on' => ['required', 'date'],
            'user_id' => ['nullable', Tenant::exists('users')],
        ]);
    }
}
