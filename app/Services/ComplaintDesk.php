<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\ComplianceFiling;
use App\Support\Tenant;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** A complaint from the day it comes to the answer. Bank of Tanzania Guidelines on handling complaints, 2025. */
class ComplaintDesk
{
    /** The Bank wants the month before by this day. */
    public const REPORT_DAY = 15;

    public function __construct(private readonly SmsService $sms, private readonly Alerts $alerts) {}

    /** The number and the time are given at once. @param  array<string, mixed>  $data */
    public function receive(array $data): Complaint
    {
        $complaint = DB::transaction(fn (): Complaint => Complaint::create(['status' => 'Open'] + $data));
        $this->tell($complaint, "Tumepokea lalamiko lako namba {$complaint->number}. Utajibiwa kabla ya {$this->day($complaint)}.");
        $this->alerts->complaintCame($complaint);

        return $complaint;
    }

    /** Whoever the complaint is about may not look into it. */
    public function assign(Complaint $complaint, int $userId): void
    {
        $this->mustBeOpen($complaint);
        if ($complaint->about_user_id === $userId) {
            throw new DomainException('The complaint is about this person. Somebody who is not part of it has to look into it.');
        }
        $complaint->update(['assigned_to' => $userId, 'status' => 'In_Progress']);
        $this->alerts->complaintGiven($complaint);
    }

    /** More time is taken once, before the first one ends, and the client is told why. */
    public function extend(Complaint $complaint, string $reason): void
    {
        $this->mustBeOpen($complaint);
        if ($complaint->extended_at) {
            throw new DomainException('More time was already taken once. The law gives no second one.');
        }
        if ($complaint->isLate()) {
            throw new DomainException('The time has already ended. More time has to be asked for before that.');
        }
        $complaint->update(['extended_at' => now(), 'extension_reason' => $reason, 'answer_by' => $complaint->limit(true)]);
        $this->tell($complaint, "Lalamiko lako namba {$complaint->number} linahitaji muda zaidi: {$reason}. Utajibiwa kabla ya {$this->day($complaint)}.");
    }

    /** @param  array{response: string, outcome: string, given_back?: ?float}  $data */
    public function answer(Complaint $complaint, array $data): void
    {
        $this->mustBeOpen($complaint);
        if ($complaint->about_user_id && $complaint->about_user_id === Auth::id()) {
            throw new DomainException('This complaint is about you, so somebody else has to answer it.');
        }
        $complaint->update($data + ['status' => 'Resolved', 'resolved_by' => Auth::id(), 'resolved_at' => today()]);
        $this->tell($complaint, "Lalamiko lako namba {$complaint->number} limejibiwa. Chukua barua ya majibu ofisini. Usiporidhika, unaweza kwenda Benki Kuu ya Tanzania.");
    }

    public function bankAsked(Complaint $complaint, string $day): void
    {
        $complaint->update(['bank_asked_on' => $day, 'bank_answered_on' => null]);
    }

    public function bankAnswered(Complaint $complaint, string $day): void
    {
        if (! $complaint->bankWaits()) {
            throw new DomainException('The Bank is not waiting for an answer about this complaint.');
        }
        if ($complaint->bank_asked_on->gt($day)) {
            throw new DomainException('The answer cannot be older than the question.');
        }
        $complaint->update(['bank_answered_on' => $day]);
    }

    /**
     * Form number 2: what came in during the month, by service and nature, and how it ended.
     *
     * @return Collection<int, array{service: string, count: int, amount: float, resolved: int, not_resolved: int, withdrawn: int}>
     */
    public function month(Carbon $month): Collection
    {
        return Complaint::whereBetween('received_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->get()->groupBy(fn (Complaint $one): string => $one->category ?: 'Other')->sortKeys()
            ->map(function (Collection $rows, string $service): array {
                $ended = $rows->countBy(fn (Complaint $one): string => $one->isOpen() ? 'Not resolved' : (Complaint::OUTCOMES[$one->outcome] ?? 'Resolved'));

                return ['service' => $service, 'count' => $rows->count(), 'amount' => (float) $rows->sum('amount'), 'resolved' => $ended['Resolved'] ?? 0, 'not_resolved' => $ended['Not resolved'] ?? 0, 'withdrawn' => $ended['Withdrawn'] ?? 0];
            })->values();
    }

    public function reportOf(Carbon $month): ?ComplianceFiling
    {
        return ComplianceFiling::where('kind', ComplianceFiling::COMPLAINTS)->where('about', $month->format('Y-m'))->first();
    }

    /** The month before, while it still has to be sent. Insurers report to another authority. */
    public function reportWaiting(): ?Carbon
    {
        $month = now()->startOfMonth()->subMonth();
        $institution = Tenant::institution();

        // Whoever joined after that month has nothing to say about it.
        return ! $institution || $institution->isInsurer() || $institution->created_at?->gt($month->copy()->endOfMonth()) || $this->reportOf($month) ? null : $month;
    }

    public function reportSent(Carbon $month, string $day, ?string $reference): void
    {
        ComplianceFiling::updateOrCreate(['institution_id' => Tenant::require(), 'kind' => ComplianceFiling::COMPLAINTS, 'about' => $month->format('Y-m')], ['sent_on' => $day, 'reference' => $reference, 'created_by' => Auth::id()]);
        AuditLog::record('SEND', Tenant::institution(), null, 'Complaints of '.$month->format('F Y').' marked as sent to the Bank of Tanzania');
    }

    private function mustBeOpen(Complaint $complaint): void
    {
        if (! $complaint->isOpen()) {
            throw new DomainException('This complaint was already answered.');
        }
    }

    private function day(Complaint $complaint): string
    {
        return $complaint->answerBy()->format(Complaint::hours($complaint->category) > 24 ? 'd/m/Y' : 'd/m/Y H:i');
    }

    /** A gateway that fails never stops the complaint. */
    private function tell(Complaint $complaint, string $text): void
    {
        if ($phone = $complaint->phone()) {
            defer(fn () => rescue(fn () => $this->sms->send($phone, $text, $complaint->institution_id, $complaint)));
        }
    }
}
