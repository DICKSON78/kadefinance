<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Institution;
use App\Models\Lead;
use App\Models\LoanProduct;
use App\Models\Originator;
use App\Services\Alerts;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Anybody may ask for a loan. What they write becomes a lead that the staff follow. */
class ApplyController extends Controller
{
    public function form(Request $request): View
    {
        return view('portal.apply', ['products' => LoanProduct::where('is_active', true)->orderBy('name')->get(), 'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function send(Request $request, string $code): RedirectResponse
    {
        /** @var Institution $institution */
        $institution = $request->attributes->get('institution');
        $thanks = redirect()->route('apply', $code)->with('sent', true);
        // A field no person sees. Whoever fills it in is a machine, and is not told so.
        if (filled($request->input('website'))) {
            return $thanks;
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'], 'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{9,20}$/'],
            'product_id' => ['nullable', Tenant::exists('loan_products')->where('is_active', true)], 'amount' => ['required', 'numeric', 'min:1000', 'max:100000000000'], 'tenor' => ['nullable', 'integer', 'min:1', 'max:600'],
            'purpose' => ['nullable', 'string', 'max:255'], 'branch_id' => ['nullable', Tenant::exists('branches')->where('is_active', true)], 'agreed' => ['accepted'],
        ], ['phone.regex' => __('Write a phone number, such as 0712 345 678.'), 'agreed.accepted' => __('Agree that we may keep these details and call you.')]);
        unset($data['agreed']);

        $digits = substr((string) preg_replace('/\D/', '', $data['phone']), -9);
        $earlier = Lead::open()->where('source', 'Web')->where('created_at', '>', now()->subDays(7))->get()->first(fn (Lead $lead) => str_ends_with((string) preg_replace('/\D/', '', $lead->phone), $digits));
        if ($earlier) {
            $earlier->notes()->create(['note' => 'Asked again on the web form: TZS '.number_format((float) $data['amount']).(filled($data['purpose'] ?? null) ? ', '.$data['purpose'] : '')]);

            return $thanks;
        }
        $lead = Lead::create($data + ['institution_id' => $institution->id, 'source' => 'Web', 'status' => 'New', 'originator_id' => Originator::where('is_active', true)->find($request->integer('by'))?->id]);
        app(Alerts::class)->leadCame($lead);

        return $thanks;
    }
}
