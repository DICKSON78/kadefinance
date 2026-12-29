<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Security;
use App\Services\Securities;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Shares, bonds and fund units that borrowers put up, and their prices. */
class SecurityController extends Controller
{
    public function __construct(private readonly Securities $securities) {}

    public function index(): View
    {
        $held = fn ($query) => $query->where('status', 'Active');

        return view('loans.securities', ['securities' => Security::with('latestPrice')->withSum(['collaterals as held_units' => $held], 'quantity')->withSum(['collaterals as held_value' => $held], 'value')->orderByDesc('is_active')->orderBy('code')->get()]);
    }

    public function show(Security $security): View
    {
        return view('loans.security', [
            'security' => $security->load('latestPrice'), 'prices' => $security->prices()->orderByDesc('priced_on')->paginate(20),
            'items' => $security->collaterals()->with(['loan.client', 'otherLoans'])->orderByRaw("status = 'Active' desc")->latest('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['price' => ['required', 'numeric', 'gt:0']]);
        $price = (float) $data['price'];
        unset($data['price']);
        $security = Security::create($data + ['institution_id' => Tenant::idForCreate(), 'is_active' => true]);
        $this->securities->setPrices([$security->id => $price], today(), $request->user()->id);
        AuditLog::record('CREATE', $security, $security->code, $security->name.' may be put up for loans');

        return redirect()->route('loans.securities')->with('success', $security->name.' is added.');
    }

    public function update(Request $request, Security $security): RedirectResponse
    {
        $security->update($request->validate($this->rules($security)) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $security, $security->code, "{$security->lent_share}% of the price is lent against");

        return back()->with('success', 'Saved.');
    }

    /** Prices of a day, typed in or read from a file with the columns code and price. */
    public function prices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'priced_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'prices' => ['nullable', 'array'], 'prices.*' => ['nullable', 'numeric', 'gt:0', 'max:1000000000000'],
            'file' => ['nullable', 'file', 'max:1024', 'mimes:csv,txt'],
        ]);
        $prices = array_map('floatval', array_filter($data['prices'] ?? [], fn ($price) => filled($price)));
        try {
            if ($request->hasFile('file')) {
                $prices = $this->fromFile($request->file('file')->getRealPath()) + $prices;
            }
        } catch (\DomainException $problem) {
            return back()->withErrors(['file' => $problem->getMessage()]);
        }
        if ($prices === []) {
            return back()->withErrors(['prices' => 'Write at least one price.']);
        }
        $valued = $this->securities->setPrices($prices, Carbon::parse($data['priced_on']), $request->user()->id);

        return back()->with('success', count($prices).' prices are saved'.($valued ? " and {$valued} items valued again." : '.'));
    }

    /** @return array<int, float> */
    private function fromFile(string $path): array
    {
        $known = Security::pluck('id', 'code')->mapWithKeys(fn (int $id, string $code) => [mb_strtoupper($code) => $id]);
        $prices = [];
        foreach (Csv::read($path, ['code' => true, 'price' => true], 2000) as $line => $row) {
            $id = $known[mb_strtoupper((string) $row['code'])] ?? throw new \DomainException("Line {$line}: {$row['code']} is not on the list.");
            $price = str_replace([',', ' '], '', (string) $row['price']);
            if (! is_numeric($price) || $price <= 0) {
                throw new \DomainException("Line {$line}: the price of {$row['code']} must be a number above zero.");
            }
            $prices[$id] = (float) $price;
        }

        return $prices;
    }

    /** @return array<string, list<mixed>> */
    private function rules(?Security $security = null): array
    {
        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('securities')->where('institution_id', Tenant::idForCreate())->ignore($security)], 'name' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::in(array_keys(Security::KINDS))],
            'lent_share' => ['required', 'numeric', 'min:1', 'max:100'], 'price_days' => ['required', 'integer', 'min:0', 'max:3650'],
        ];
    }
}
