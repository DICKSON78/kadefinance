<?php

namespace App\Services;

use App\Models\BureauReport;
use App\Models\Client;
use App\Models\ClientCheck;
use App\Models\Collection as FollowUp;
use App\Models\CollectionCase;
use App\Models\Complaint;
use App\Models\CrmContact;
use App\Models\CrmTask;
use App\Models\Document;
use App\Models\Lead;
use App\Models\Letter;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\NotificationLog;
use App\Models\OutgoingMessage;
use App\Models\RepaymentSchedule;
use App\Models\SavingsTransaction;
use App\Models\SkipRequest;
use App\Models\SurveyReply;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything that happened with one client, the latest first: talks, messages, money, papers and complaints.
 * Nothing is kept twice; each row is read from where it was written.
 */
class ClientTimeline
{
    public const KINDS = ['talk' => 'Talks', 'message' => 'Messages', 'loan' => 'Loans', 'payment' => 'Payments', 'savings' => 'Savings', 'paper' => 'Papers and checks', 'complaint' => 'Complaints and surveys'];

    private const PAGE = 40;

    /**
     * @param  string|null  $kind  One of KINDS, or everything.
     * @param  Carbon|null  $before  Only what came before this moment, for the next page.
     * @return array{rows: Collection<int, array{at: Carbon, kind: string, icon: string, title: string, text: string|null, by: string|null, url: string|null}>, next: string|null}
     */
    public function of(Client $client, User $viewer, ?string $kind = null, ?Carbon $before = null): array
    {
        $sources = ['talk' => $this->talks(...), 'message' => $this->messages(...), 'loan' => $this->loans(...), 'payment' => $this->payments(...), 'savings' => $this->savings(...), 'paper' => $this->papers(...), 'complaint' => $this->complaints(...)];
        if (! $viewer->can('savings.view')) {
            unset($sources['savings']);
        }
        $rows = collect($sources)->when($kind, fn (Collection $all) => $all->only($kind))
            ->flatMap(fn (callable $read, string $name) => $read($client, $before)->map(fn (array $row) => ['kind' => $name] + $row + ['text' => null, 'by' => null, 'url' => null]))
            ->when($before, fn (Collection $all) => $all->filter(fn (array $row) => $row['at']->lt($before)))
            ->sortByDesc(fn (array $row) => $row['at']->getTimestamp())->values();
        if ($rows->count() <= self::PAGE) {
            return ['rows' => $rows, 'next' => null];
        }
        // Rows of the same second stay together, or the next page would miss some of them.
        $last = $rows[self::PAGE - 1]['at'];
        $page = $rows->filter(fn (array $row) => $row['at']->gte($last))->values();

        return ['rows' => $page, 'next' => $page->count() < $rows->count() ? $last->toIso8601String() : null];
    }

    /** The newest rows of a table, a little more than one page of them. */
    private function newest(mixed $query, string $column, ?Carbon $before): Collection
    {
        return $query->whereNotNull($column)->when($before, fn ($rows) => $rows->where($column, '<', $before))->orderByDesc($column)->limit(self::PAGE + 1)->get();
    }

    private function talks(Client $client, ?Carbon $before): Collection
    {
        return $this->newest(CrmContact::with('author')->where('client_id', $client->id), 'happened_at', $before)->toBase()
            ->map(fn (CrmContact $row) => ['at' => $row->happened_at, 'icon' => CrmTask::KINDS[$row->kind] ?? 'ph-chat-text', 'title' => $row->kind, 'text' => $row->note, 'by' => $row->author?->name])
            ->concat($this->newest(FollowUp::with(['officer', 'loan'])->where('client_id', $client->id), 'last_action_date', $before)
                ->map(fn (FollowUp $row) => ['at' => $row->last_action_date, 'icon' => 'ph-phone-call', 'title' => $row->strategy.' about '.$row->loan?->loan_no.($row->outcome ? ': '.$row->outcome : ''), 'text' => implode(' ', array_filter([$row->last_action_note, $row->promise_date ? 'Promised TZS '.number_format((float) $row->promise_amount).' on '.$row->promise_date->format('d M Y').'.' : null])), 'by' => $row->officer?->name, 'url' => route('loans.show', $row->loan_id).'#follow']))
            ->concat(Lead::with(['notes.author'])->where('client_id', $client->id)->get()->flatMap(fn (Lead $lead) => $lead->notes->map(fn ($note) => ['at' => $note->created_at, 'icon' => 'ph-user-focus', 'title' => 'As a lead', 'text' => $note->note, 'by' => $note->author?->name, 'url' => route('leads.show', $lead)])
                ->prepend(['at' => $lead->created_at, 'icon' => 'ph-user-focus', 'title' => 'Asked about a loan', 'text' => implode(', ', array_filter([Lead::SOURCES[$lead->source], $lead->amount ? 'TZS '.number_format($lead->amount) : null, $lead->purpose])), 'by' => null, 'url' => route('leads.show', $lead)])));
    }

    private function messages(Client $client, ?Carbon $before): Collection
    {
        $loans = Loan::where('client_id', $client->id)->select('id');
        $logs = NotificationLog::where('institution_id', $client->institution_id)->where(fn ($about) => $about
            ->where(fn ($own) => $own->where('related_type', Client::class)->where('related_id', $client->id))
            ->orWhere(fn ($loan) => $loan->where('related_type', Loan::class)->whereIn('related_id', $loans))
            ->orWhere(fn ($case) => $case->where('related_type', CollectionCase::class)->whereIn('related_id', CollectionCase::whereIn('loan_id', $loans)->select('id')))
            ->orWhere(fn ($due) => $due->where('related_type', RepaymentSchedule::class)->whereIn('related_id', RepaymentSchedule::whereIn('loan_id', $loans)->select('id'))));

        return $this->newest($logs, 'sent_at', $before)->toBase()
            ->map(fn (NotificationLog $row) => ['at' => $row->sent_at, 'icon' => $row->channel === 'sms' ? 'ph-chat-circle-text' : 'ph-envelope-simple', 'title' => strtoupper($row->channel) === 'SMS' ? 'SMS'.($row->status === 'Sent' ? '' : ', '.strtolower($row->status)) : 'Email: '.$row->subject.($row->status === 'Sent' ? '' : ', '.strtolower($row->status)), 'text' => Str::limit((string) $row->content, 300)])
            ->concat($this->newest(OutgoingMessage::with('campaign')->where('client_id', $client->id)->where('status', 'Sent'), 'sent_at', $before)
                ->map(fn (OutgoingMessage $row) => ['at' => $row->sent_at, 'icon' => 'ph-megaphone', 'title' => 'Campaign: '.$row->campaign?->name, 'text' => Str::limit((string) $row->text, 300)]));
    }

    private function loans(Client $client, ?Carbon $before): Collection
    {
        $loans = Loan::with('product')->where('client_id', $client->id)->get();
        $row = fn (Loan $loan, mixed $at, string $icon, string $title, ?string $text = null) => $at ? ['at' => $at->copy(), 'icon' => $icon, 'title' => $title, 'text' => $text, 'url' => route('loans.show', $loan)] : null;

        return $loans->toBase()->flatMap(fn (Loan $loan) => array_filter([
            $row($loan, $loan->created_at, 'ph-tray', "Applied for {$loan->loan_no}", 'TZS '.number_format((float) $loan->applied_amount).', '.$loan->product?->name),
            $row($loan, $loan->approval_date, 'ph-check-circle', "{$loan->loan_no} was approved", 'TZS '.number_format((float) $loan->approved_amount)),
            $loan->status === 'Rejected' ? $row($loan, $loan->updated_at, 'ph-x-circle', "{$loan->loan_no} was refused", Loan::REFUSALS[$loan->refusal_reason] ?? null) : null,
            $row($loan, $loan->disbursement_date, 'ph-hand-deposit', "{$loan->loan_no} was paid out", 'TZS '.number_format((float) $loan->disbursed_amount)),
            $loan->status === 'Paid' ? $row($loan, $loan->closed_date, 'ph-flag-checkered', "{$loan->loan_no} is cleared") : null,
            $row($loan, $loan->written_off_at, 'ph-eraser', "{$loan->loan_no} was written off", $loan->write_off_reason),
        ]))->concat($this->newest(SkipRequest::with('loan')->whereIn('loan_id', $loans->modelKeys()), 'created_at', $before)
            ->map(fn (SkipRequest $skip) => ['at' => $skip->created_at, 'icon' => 'ph-skip-forward', 'title' => 'Asked to skip the installment of '.$skip->due_on->format('d M Y').', '.strtolower($skip->status), 'text' => $skip->reason, 'url' => route('loans.show', $skip->loan_id)]));
    }

    private function payments(Client $client, ?Carbon $before): Collection
    {
        return $this->newest(LoanRepayment::with('loan')->whereIn('loan_id', Loan::where('client_id', $client->id)->select('id')), 'created_at', $before)->toBase()
            ->map(fn (LoanRepayment $row) => ['at' => $row->created_at, 'icon' => 'ph-money-wavy', 'title' => 'Paid TZS '.number_format((float) $row->amount).' on '.$row->loan?->loan_no, 'text' => $row->payment_no.', '.str_replace('_', ' ', $row->payment_method), 'url' => route('loans.show', $row->loan_id).'#payments']);
    }

    private function savings(Client $client, ?Carbon $before): Collection
    {
        return $this->newest(SavingsTransaction::whereNull('reversed_at')->whereIn('savings_account_id', $client->savingsAccounts()->select('id')), 'created_at', $before)->toBase()
            ->map(fn (SavingsTransaction $row) => ['at' => $row->created_at, 'icon' => 'ph-piggy-bank', 'title' => str_replace('_', ' ', $row->type).' TZS '.number_format((float) $row->amount), 'text' => 'Balance TZS '.number_format((float) $row->balance_after), 'url' => route('savings.show', $row->savings_account_id)]);
    }

    private function papers(Client $client, ?Carbon $before): Collection
    {
        return $this->newest(Letter::with('author')->where('client_id', $client->id), 'created_at', $before)->toBase()->map(fn (Letter $row) => ['at' => $row->created_at, 'icon' => 'ph-envelope-open', 'title' => 'Letter: '.$row->subject, 'text' => $row->letter_no, 'by' => $row->author?->name, 'url' => route('letters.open', $row)])
            ->concat($this->newest(ClientCheck::with('author')->where('client_id', $client->id), 'created_at', $before)->map(fn (ClientCheck $row) => ['at' => $row->created_at, 'icon' => 'ph-identification-card', 'title' => $row->passed ? 'Identity checked' : 'Identity not proved', 'text' => $row->risk.' risk', 'by' => $row->author?->name]))
            ->concat($this->newest(BureauReport::with('author')->where('client_id', $client->id), 'created_at', $before)->map(fn (BureauReport $row) => ['at' => $row->created_at, 'icon' => 'ph-chart-bar', 'title' => 'Report of '.$row->bureau, 'text' => $row->score !== null ? 'Score '.$row->score : null, 'by' => $row->author?->name]))
            ->concat($this->newest(Document::with('author')->where('documentable_type', Client::class)->where('documentable_id', $client->id), 'created_at', $before)->map(fn (Document $row) => ['at' => $row->created_at, 'icon' => 'ph-file', 'title' => $row->type.' added', 'text' => $row->name, 'by' => $row->author?->name]));
    }

    private function complaints(Client $client, ?Carbon $before): Collection
    {
        return $this->newest(Complaint::where('client_id', $client->id), 'created_at', $before)->toBase()->map(fn (Complaint $row) => ['at' => $row->created_at, 'icon' => 'ph-warning-circle', 'title' => 'Complaint: '.$row->category.($row->resolved_at ? ', answered' : ', open'), 'text' => Str::limit((string) $row->description, 300)])
            ->concat($this->newest(SurveyReply::with(['survey', 'user'])->where('client_id', $client->id), 'created_at', $before)->map(fn (SurveyReply $row) => ['at' => $row->created_at, 'icon' => 'ph-clipboard-text', 'title' => 'Survey: '.$row->survey?->name, 'text' => $row->band, 'by' => $row->user?->name]));
    }
}
