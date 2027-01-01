<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SendsSheets;
use App\Models\Client;
use App\Models\Complaint;
use App\Models\User;
use App\Services\ComplaintDesk;
use App\Services\PdfPaper;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ComplaintController extends Controller
{
    use SendsSheets;

    public function __construct(private readonly ComplaintDesk $desk) {}

    public function index(Request $request): View|Response
    {
        $all = Complaint::with(['client', 'resolver', 'assignee'])->latest('received_at')->latest('id');

        if ($request->query('view') === 'csv') {
            return $this->register($all->get());
        }

        $every = Complaint::get(['id', 'status', 'category', 'received_at', 'answer_by', 'resolved_at', 'extended_at']);
        $open = $every->filter(fn (Complaint $one): bool => $one->isOpen());
        $show = in_array($request->query('show'), ['open', 'late', 'answered'], true) ? $request->query('show') : 'all';
        $shown = match ($show) {
            'open' => $all->whereNotIn('status', ['Resolved', 'Closed']),
            'late' => $all->whereKey($open->filter(fn (Complaint $one): bool => $one->isLate())->modelKeys()),
            'answered' => $all->whereIn('status', ['Resolved', 'Closed']),
            default => $all,
        };

        return view('compliance.complaints', [
            'complaints' => $shown->listing(), 'show' => $show, 'total' => $every->count(), 'open' => $open->count(), 'late' => $open->filter(fn (Complaint $one): bool => $one->isLate())->count(),
            'daysToAnswer' => $every->whereNotNull('resolved_at')->avg(fn (Complaint $one): float => max(0, $one->received_at->diffInDays($one->resolved_at))),
            'clients' => Client::orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']), 'staff' => $this->staff(), 'insurer' => $this->isInsurer(), 'categories' => array_keys($this->times()),
            'reportMonth' => $month = now()->startOfMonth()->subMonth(), 'reportWaits' => $this->desk->reportWaiting() !== null, 'reportDue' => $month->copy()->addMonth()->day(ComplaintDesk::REPORT_DAY),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', Tenant::exists('clients')],
            'complainant_name' => ['required', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:120'],
            'channel' => ['nullable', Rule::in(Complaint::CHANNELS)],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:5000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'about_user_id' => ['nullable', Tenant::exists('users')],
            'priority' => ['nullable', 'string', 'max:20'],
            'received_at' => ['required', 'date', 'before_or_equal:now'],
        ]);
        $complaint = $this->desk->receive($data + ['institution_id' => Tenant::require(), 'created_by' => Auth::id()]);

        return redirect()->route('compliance.complaints.show', $complaint)->with('success', 'The number is '.$complaint->number.'. Give it to them. Answer by '.$complaint->answerBy()->format('d M Y, H:i').'.');
    }

    public function show(Complaint $complaint): View
    {
        return view('compliance.complaint', ['complaint' => $complaint->load(['client', 'resolver', 'assignee', 'aboutUser']), 'staff' => $this->staff()->where('id', '!==', $complaint->about_user_id), 'insurer' => $this->isInsurer()]);
    }

    public function assign(Request $request, Complaint $complaint): RedirectResponse
    {
        $this->desk->assign($complaint, (int) $request->validate(['assigned_to' => ['required', Tenant::exists('users')]])['assigned_to']);

        return back()->with('success', $complaint->assignee()->value('name').' looks into it.');
    }

    public function extend(Request $request, Complaint $complaint): RedirectResponse
    {
        $this->desk->extend($complaint, $request->validate(['extension_reason' => ['required', 'string', 'max:300']], [], ['extension_reason' => 'reason'])['extension_reason']);

        return back()->with('success', 'Answer by '.$complaint->answerBy()->format('d M Y, H:i').'. '.($complaint->phone() ? 'They are told by message.' : 'They left no phone, so tell them yourself.'));
    }

    public function resolve(Request $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validate([
            // The complainant is owed an answer, not only a changed status.
            'response' => ['required', 'string', 'max:5000'], 'outcome' => ['required', Rule::in(array_keys(Complaint::OUTCOMES))], 'given_back' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
        ], [], ['response' => 'answer']);
        $this->desk->answer($complaint, $data);

        return redirect()->route('compliance.complaints.show', $complaint)->with('success', 'Answered. Print the letter and give it to them.');
    }

    public function bank(Request $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validate(['what' => ['required', Rule::in(['asked', 'answered'])], 'day' => ['required', 'date', 'before_or_equal:today']]);
        $data['what'] === 'asked' ? $this->desk->bankAsked($complaint, $data['day']) : $this->desk->bankAnswered($complaint, $data['day']);

        return back()->with('success', $data['what'] === 'asked' ? 'Answer the Bank by '.$complaint->answerBankBy()->format('d M Y').'.' : 'The answer to the Bank is written down.');
    }

    public function letter(Request $request, Complaint $complaint): Response
    {
        abort_if($complaint->isOpen(), 404);

        return PdfPaper::show('compliance.partials.complaint_letter', ['complaint' => $complaint->load('resolver'), 'institution' => Tenant::institution(), 'sw' => $request->query('lang') !== 'en'], 'Answer_'.$complaint->number.'.pdf');
    }

    /** Form number 1, what the Bank asks about one complaint. */
    public function bankForm(Complaint $complaint): Response
    {
        return PdfPaper::show('compliance.partials.complaint_form1', ['complaint' => $complaint, 'institution' => Tenant::institution()], 'Form1_'.$complaint->number.'.pdf');
    }

    public function report(Request $request): Response
    {
        $month = $this->month($request);
        $rows = $this->desk->month($month);
        if ($request->query('view') === 'csv') {
            return $this->csvExport(['Service', 'Complaints', 'Amount (TZS)', 'Resolved', 'Not resolved', 'Withdrawn'], $rows->map(fn (array $row): array => array_values($row))->all(), 'Complaints_'.$month->format('Y_m').'.csv');
        }

        return PdfPaper::show('compliance.partials.complaint_form2', ['rows' => $rows, 'month' => $month, 'institution' => Tenant::institution(), 'filing' => $this->desk->reportOf($month)], 'Form2_'.$month->format('Y_m').'.pdf');
    }

    public function reportSent(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        $data = $request->validate(['sent_on' => ['required', 'date', 'before_or_equal:today', 'after:'.$month->copy()->endOfMonth()->toDateString()], 'reference' => ['nullable', 'string', 'max:120']], ['sent_on.after' => 'A month is sent after it has ended.']);
        $this->desk->reportSent($month, $data['sent_on'], $data['reference'] ?? null);

        return back()->with('success', $month->format('F Y').' is marked as sent to the Bank.');
    }

    /** Hangs in the office: how to complain, how long it takes, and where to go next. */
    public function poster(Request $request): Response
    {
        $isSwahili = $request->query('lang') !== 'en';

        return PdfPaper::show('compliance.partials.complaint_poster', ['institution' => Tenant::institution(), 'sw' => $isSwahili, 'insurer' => $this->isInsurer(), 'times' => $this->times()], 'Complaints_poster_'.($isSwahili ? 'Kiswahili' : 'English').'.pdf');
    }

    /** The first schedule of the guidelines. @param  Collection<int, Complaint>  $rows */
    private function register(Collection $rows): Response
    {
        return $this->csvExport(['Number', 'Customer', 'Gender', 'Employment', 'Phone', 'Place', 'Category', 'Nature', 'Value (TZS)', 'How it came', 'Submitted', 'Answer by', 'Status', 'Resolved', 'Outcome', 'Given back (TZS)', 'Answer', 'More time because'], $rows->map(fn (Complaint $one): array => [
            $one->number, $one->complainant_name, $one->client?->gender ?? '', $one->client?->occupation ?? '', $one->contact ?? $one->client?->phone ?? '', $one->client?->address ?? '', $one->category ?? '', $one->description, $one->amount ?? '', $one->channel ?? '',
            $one->received_at->format('d/m/Y H:i'), $one->answerBy()->format('d/m/Y H:i'), str_replace('_', ' ', $one->status), $one->resolved_at?->format('d/m/Y') ?? '', $one->outcome ?? '', $one->given_back ?? '', $one->response ?? '', $one->extension_reason ?? '',
        ])->all(), 'Consumer_Complaints.csv');
    }

    private function month(Request $request): Carbon
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;

        return $month ? Carbon::createFromFormat('!Y-m', $month) : now()->startOfMonth()->subMonth();
    }

    private function isInsurer(): bool
    {
        return (bool) Tenant::institution()?->isInsurer();
    }

    /** @return array<string, int> */
    private function times(): array
    {
        return $this->isInsurer() ? Complaint::INSURER_TIMES : Complaint::LENDER_TIMES;
    }

    /** @return Collection<int, User> */
    private function staff(): Collection
    {
        return User::where('institution_id', Tenant::require())->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }
}
