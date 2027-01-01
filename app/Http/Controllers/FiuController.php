<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SendsSheets;
use App\Models\Client;
use App\Models\ComplianceFiling;
use App\Models\StrLog;
use App\Services\Currencies;
use App\Services\FiuReports;
use App\Services\Insurance\Numbers;
use App\Services\ListCards;
use App\Services\RateSource;
use App\Support\Lists;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Large cash, large transfers and suspicions: what the Financial Intelligence Unit has to be told, and when. */
class FiuController extends Controller
{
    use SendsSheets;

    public const REASONS = [
        'Multiple cash deposits below CTR threshold' => 'Cash in pieces, each under the limit', 'Unexplained large cash payment' => 'Large cash that nobody can explain',
        'Early repayment with unclear source' => 'Loan paid early, source of the money unclear', 'Account activity inconsistent with profile' => 'Does not fit what we know of the client',
        'Foreign currency / cross-border' => 'Foreign currency or money across the border', 'Rapid funds pass-through' => 'Money that comes in and leaves at once',
    ];

    public const CHANNELS = ['Cash' => 'Cash', 'Bank' => 'Bank transfer', 'Mobile_Money' => 'Mobile money'];

    public function __construct(private readonly FiuReports $reports) {}

    public function large(Request $request): View|Response
    {
        [$from, $to] = $this->days($request);
        $all = $this->reports->rows($from, $to);
        // Without a choice it opens where there is something to send.
        $kind = in_array($request->query('kind'), [ComplianceFiling::CASH, ComplianceFiling::TRANSFER], true) ? $request->query('kind') : ($all->whereNull('filing')->pluck('kind')->sort()->first() ?? ComplianceFiling::CASH);
        $rows = $all->where('kind', $kind)->values();

        if ($request->query('view') === 'csv') {
            return $this->csvExport(['Date', 'Client', 'Client number', 'ID number', 'What', 'How', 'Amount (TZS)', 'References', 'Send by', 'Sent on', 'FIU reference'], $rows->map(fn (array $row): array => [
                $row['date']->format('d/m/Y'), $row['client']?->full_name ?? '', $row['client']?->client_no ?? '', $row['client']?->id_number ?? '', $row['type'], $row['method'], number_format($row['amount'], 2, '.', ''),
                $row['reference'], $row['due']->format('d/m/Y'), $row['filing']?->sent_on->format('d/m/Y') ?? '', $row['filing']?->reference ?? '',
            ])->all(), 'Large_'.$kind.'_'.$from.'_'.$to.'.csv');
        }

        $waiting = $all->whereNull('filing');

        return view('compliance.ctr', [
            'from' => $from, 'to' => $to, 'kind' => $kind, 'rows' => Lists::rowsOf($rows->sortBy(fn (array $row): string => ($row['filing'] ? '1' : '0').$row['due']->toDateString())->values()), 'limits' => $this->reports->limits(),
            'counts' => [ComplianceFiling::CASH => $all->where('kind', ComplianceFiling::CASH)->count(), ComplianceFiling::TRANSFER => $all->where('kind', ComplianceFiling::TRANSFER)->count()],
            'waiting' => $waiting->count(), 'late' => $waiting->filter(fn (array $row): bool => $row['due']->lt(today()))->count(), 'sent' => $all->count() - $waiting->count(), 'value' => (float) $all->sum('amount'),
            'signs' => $this->reports->signs(), 'canFetchRate' => Auth::user()->can('accounting.manage'),
        ]);
    }

    public function sent(Request $request): RedirectResponse
    {
        [$from, $to] = $this->days($request);
        $data = $request->validate([
            'keys' => ['required', 'array', 'max:500'], 'keys.*' => ['string', 'max:150'],
            'sent_on' => ['required', 'date', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:120'],
        ], ['keys.required' => 'Tick at least one row first.']);
        $count = $this->reports->markSent($data['keys'], $from, $to, $data['sent_on'], $data['reference'] ?? null);

        return back()->with('success', $count.' '.str('row')->plural($count).' marked as sent to the FIU.');
    }

    public function clear(Request $request): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:110'], 'why' => ['required', 'string', 'max:120']], [], ['why' => 'reason']);
        $this->reports->clear($data['key'], $data['why']);

        return back()->with('success', 'Written down. It does not come back.');
    }

    /** The limits are in dollars, so the dollar has to be followed. */
    public function rate(RateSource $source): RedirectResponse
    {
        abort_unless(Auth::user()->can('accounting.manage'), 403);
        $institution = Tenant::institution();
        $from = RateSource::of($institution->id);
        $source->choose($institution, $from === RateSource::OFF ? RateSource::OPEN : $from, array_values(array_unique([...RateSource::followed($institution->id), 'USD'])));
        $source->update($institution->id, Auth::id());
        $rate = Currencies::latest($institution->id, 'USD', null)?->rate ?? throw new \DomainException('The rate could not be read now. Try again, or write it under Currencies in Accounting.');

        return back()->with('success', 'One dollar is TZS '.number_format((float) $rate, 2).' today. It now comes in by itself every day.');
    }

    public function suspicious(Request $request): View|Response
    {
        $all = StrLog::with(['client', 'reporter'])->latest('transaction_date')->latest('id');

        if ($request->query('view') === 'csv') {
            return $this->csvExport(['Reference', 'Date', 'Client', 'Account', 'How', 'Amount (TZS)', 'Reason', 'Details', 'Suspected', 'Status', 'Filed', 'FIU reference'], $all->get()->map(fn (StrLog $one): array => [
                $one->reference_no, $one->transaction_date->format('d/m/Y'), $one->client?->full_name ?? $one->complainant_name ?? '—', $one->account_no ?? '—', self::CHANNELS[$one->channel] ?? $one->channel ?? '—',
                number_format((float) $one->amount, 2, '.', ''), $one->reason, $one->description ?? '', $one->suspected_at?->format('d/m/Y H:i') ?? '', str_replace('_', ' ', $one->status), $one->filed_at?->format('d/m/Y H:i') ?? '', $one->filed_reference ?? '',
            ])->all(), 'STR_Log_Export.csv');
        }

        return view('compliance.str', [
            'strs' => $all->clone()->listing(), 'cards' => app(ListCards::class)->suspicious(StrLog::get()), 'clients' => Client::orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']),
            'start' => $this->fromSign((string) $request->query('sign')),
        ]);
    }

    public function suspect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', Tenant::exists('clients')],
            'complainant_name' => ['nullable', 'string', 'max:255'],
            'account_no' => ['nullable', 'string', 'max:60'],
            'transaction_date' => ['required', 'date', 'before_or_equal:today'],
            'suspected_at' => ['nullable', 'date', 'before_or_equal:now'],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000000000'],
            'channel' => ['nullable', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        $one = DB::transaction(fn (): StrLog => StrLog::create(['institution_id' => Tenant::require(), 'reported_by' => Auth::id(), 'status' => 'Logged', 'suspected_at' => $data['suspected_at'] ?? now(),
            'reference_no' => Numbers::next('str_logs', 'reference_no', 'STR', Tenant::require())] + $data));

        return redirect()->route('compliance.str')->with('success', $one->reference_no.' is written down. File it with the FIU by '.$one->fileBy()->format('d M Y, H:i').', and do not tell the client.');
    }

    public function suspicionStatus(Request $request, StrLog $str): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['Logged', 'Under_Review', 'Filed'])],
            'filed_at' => ['nullable', 'date', 'before_or_equal:now'], 'filed_reference' => ['nullable', 'string', 'max:80'],
        ]);
        if ($str->status === 'Filed') {
            throw new \DomainException('This report was already filed.');
        }
        $isFiled = $data['status'] === 'Filed';
        $str->update(['status' => $data['status'], 'filed_at' => $isFiled ? ($data['filed_at'] ?? now()) : null, 'filed_reference' => $isFiled ? ($data['filed_reference'] ?? null) : null]);

        return back()->with('success', $isFiled ? $str->reference_no.' is filed with the FIU.' : $str->reference_no.' is being looked at.');
    }

    public function summary(Request $request): View
    {
        [$from, $to] = $this->days($request);
        $rows = $this->reports->rows($from, $to);
        $suspicions = StrLog::whereBetween('transaction_date', [$from, $to.' 23:59:59'])->get();

        return view('compliance.fiu', [
            'from' => $from, 'to' => $to, 'limits' => $this->reports->limits(),
            'parts' => [
                [ComplianceFiling::CASH, 'Large cash', 'ph-money-wavy', $rows->where('kind', ComplianceFiling::CASH)], [ComplianceFiling::TRANSFER, 'Large transfers', 'ph-arrows-left-right', $rows->where('kind', ComplianceFiling::TRANSFER)],
            ],
            'suspicions' => $suspicions,
        ]);
    }

    /** One file with the institution, the large money and the suspicions of these days. */
    public function export(Request $request): RedirectResponse|Response
    {
        $institution = Tenant::institution();
        if (! $institution) {
            return back()->with('error', 'FIU submissions are generated per institution. Use the SaaS Console to open a tenant.');
        }
        [$from, $to] = $this->days($request);
        $cells = fn (array $row): string => implode(',', array_map(fn ($cell): string => $this->csvCell((string) $cell), $row));
        $rows = $this->reports->rows($from, $to);
        $lines = array_map($cells, [['FIU_SUBMISSION'], ['Institution', $institution->name], ['TIN', $institution->tin_no], ['BOT_Licence', $institution->bot_license_no], ['MFI_Tier', $institution->mfi_tier], ['Period_From', $from], ['Period_To', $to], ['Generated', now()->format('Y-m-d H:i:s')]]);
        foreach ([ComplianceFiling::CASH => 'CTR', ComplianceFiling::TRANSFER => 'EFT'] as $kind => $section) {
            array_push($lines, '', 'SECTION,'.$section, 'Date,Client,ID_Number,Phone,Type,Method,Amount_TZS,Reference');
            foreach ($rows->where('kind', $kind) as $row) {
                $lines[] = $cells([$row['date']->format('d/m/Y'), $row['client']?->full_name, $row['client']?->id_number, $row['client']?->phone, $row['type'], $row['method'], number_format($row['amount'], 2, '.', ''), $row['reference']]);
            }
        }
        array_push($lines, '', 'SECTION,STR', 'Reference,Date,Client,Account,Channel,Amount_TZS,Reason,Details,Status');
        foreach (StrLog::with('client')->whereBetween('transaction_date', [$from, $to.' 23:59:59'])->orderBy('transaction_date')->get() as $one) {
            $lines[] = $cells([$one->reference_no, $one->transaction_date->format('d/m/Y'), $one->client?->full_name ?? $one->complainant_name, $one->account_no, $one->channel, number_format((float) $one->amount, 2, '.', ''), $one->reason, $one->description, $one->status]);
        }

        return response("\xEF\xBB\xBF".implode("\n", $lines)."\n")->withHeaders(['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="FIU_Submission_'.$from.'_'.$to.'.csv"']);
    }

    /** @return array{0: string, 1: string} */
    private function days(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return [$data['from'] ?? now()->startOfMonth()->toDateString(), $data['to'] ?? today()->toDateString()];
    }

    /** What is known already when somebody reports a sign. @return array<string, mixed> */
    private function fromSign(string $key): array
    {
        $sign = $key === '' ? null : $this->reports->signs()->firstWhere('key', $key);

        return $sign ? ['client_id' => $sign['client']->id, 'transaction_date' => $sign['date']->toDateString(), 'amount' => $sign['amount'], 'reason' => $sign['why'], 'channel' => 'Cash'] : [];
    }
}
