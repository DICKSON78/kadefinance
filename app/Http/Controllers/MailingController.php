<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LoanProduct;
use App\Models\Mailing;
use App\Models\SavedReport;
use App\Services\Mailings;
use App\Support\MessageText;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Reports to the staff and statements to the clients that go out by themselves. */
class MailingController extends Controller
{
    public function index(): View
    {
        return view('campaigns.mailings', ['mailings' => Mailing::with('report', 'product')->latest('id')->get(), 'reports' => SavedReport::orderBy('name')->get(['id', 'name']), 'products' => LoanProduct::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $mailing = Mailing::create([...$this->data($request), 'institution_id' => Tenant::currentId(), 'is_active' => true, 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $mailing, $mailing->name, 'Mailing added');

        return back()->with('success', 'Saved. It goes out on '.$mailing->next_on->format('d M Y').' in the morning.');
    }

    public function update(Request $request, Mailing $mailing): RedirectResponse
    {
        $mailing->update([...$this->data($request), 'is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $mailing, $mailing->name, 'Mailing changed');

        return back()->with('success', 'Saved.');
    }

    public function destroy(Mailing $mailing): RedirectResponse
    {
        $mailing->delete();
        AuditLog::record('DELETE', $mailing, $mailing->name, 'Mailing removed');

        return back()->with('success', 'Removed.');
    }

    /** A report can be tried at once. Statements go to clients, so they keep to their day. */
    public function send(Mailing $mailing, Mailings $mailings): RedirectResponse
    {
        abort_unless($mailing->kind === 'report', 403, 'Statements go out on their day.');
        $count = $mailings->send($mailing);

        return $count ? back()->with('success', "Sent to {$count} address(es).") : back()->withErrors(['general' => $mailing->last_problem]);
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', 'in:report,statements'],
            'saved_report_id' => ['nullable', 'required_if:kind,report', Tenant::exists('saved_reports')],
            'emails' => ['nullable', 'required_if:kind,report', 'string', 'max:1000', function (string $field, mixed $value, Closure $fail): void {
                foreach ($this->addresses((string) $value) as $address) {
                    if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                        $fail($address.' is not an email address.');
                    }
                }
            }],
            'loan_product_id' => ['nullable', Tenant::exists('loan_products')],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:1000', function (string $field, mixed $value, Closure $fail): void {
                MessageText::unknown((string) $value) && $fail('We do not know {'.implode('}, {', MessageText::unknown((string) $value)).'}.');
            }],
            'repeats' => ['required', Rule::in(array_keys(Mailing::REPEATS))],
            'next_on' => ['required', 'date_format:Y-m-d', 'after:today'],
        ], ['saved_report_id.required_if' => 'Choose a report.', 'emails.required_if' => 'Write who gets it.', 'next_on.after' => 'The first day is tomorrow at the earliest.']);
        $isReport = $data['kind'] === 'report';

        return [...$data, 'saved_report_id' => $isReport ? $data['saved_report_id'] : null, 'emails' => $isReport ? $this->addresses($data['emails']) : null, 'loan_product_id' => $isReport ? null : ($data['loan_product_id'] ?? null)];
    }

    /** @return list<string> */
    private function addresses(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $text) ?: []))));
    }
}
