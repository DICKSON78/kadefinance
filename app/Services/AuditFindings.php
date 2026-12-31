<?php

namespace App\Services;

use App\Models\AuditFinding;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What the audit found: written down, answered by management, and closed by somebody who did not answer it. */
class AuditFindings
{
    /** @param  array{title: string, detail: string, risk: string, advice?: ?string, amount?: float|string|null, answer_by?: ?string, check_key?: ?string}  $data */
    public function raise(int $institutionId, array $data, User $by): AuditFinding
    {
        return DB::transaction(function () use ($institutionId, $data, $by): AuditFinding {
            Institution::whereKey($institutionId)->lockForUpdate()->first();
            $last = (int) substr((string) AuditFinding::where('institution_id', $institutionId)->orderByDesc('id')->value('finding_no'), 3);
            $finding = AuditFinding::create([...$data, 'institution_id' => $institutionId, 'finding_no' => 'AF-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT), 'status' => 'Open', 'created_by' => $by->id]);
            AuditLog::record('CREATE', $finding, $finding->finding_no, 'Finding: '.$finding->title);

            return $finding;
        });
    }

    public function answer(AuditFinding $finding, string $answer, User $by): void
    {
        $this->change($finding, 'Open', 'It was already answered or closed.', function (AuditFinding $finding) use ($answer, $by): void {
            if ($by->isAuditor()) {
                throw new \DomainException('Management answers a finding, not the auditor.');
            }
            $finding->update(['status' => 'Answered', 'answer' => $answer, 'answered_by' => $by->id, 'answered_at' => now()]);
            AuditLog::record('UPDATE', $finding, $finding->finding_no, 'Answered: '.$answer);
        });
    }

    public function close(AuditFinding $finding, string $note, User $by): void
    {
        $this->change($finding, 'Answered', 'Only an answered finding can be closed.', function (AuditFinding $finding) use ($note, $by): void {
            $this->ensureMayJudge($finding, $by);
            $finding->update(['status' => 'Closed', 'closing_note' => $note, 'closed_by' => $by->id, 'closed_at' => now()]);
            AuditLog::record('APPROVE', $finding, $finding->finding_no, 'Closed: '.$note);
        });
    }

    /** The answer was not enough. The old answer stays in the audit trail. */
    public function reopen(AuditFinding $finding, string $note, User $by): void
    {
        $this->change($finding, 'Answered', 'Only an answered finding can be sent back.', function (AuditFinding $finding) use ($note, $by): void {
            $this->ensureMayJudge($finding, $by);
            $finding->update(['status' => 'Open', 'closing_note' => $note, 'answer_by' => max($finding->answer_by, today()->addWeek())]);
            AuditLog::record('UPDATE', $finding, $finding->finding_no, 'Sent back: '.$note);
        });
    }

    private function ensureMayJudge(AuditFinding $finding, User $by): void
    {
        if ($finding->answered_by === $by->id) {
            throw new \DomainException('You answered this yourself. Somebody else decides whether the answer is enough.');
        }
        if ($finding->creator?->isAuditor() && ! $by->isAuditor()) {
            throw new \DomainException('An auditor wrote this finding, so an auditor decides whether the answer is enough.');
        }
    }

    /** @param  callable(AuditFinding): void  $work */
    private function change(AuditFinding $finding, string $status, string $otherwise, callable $work): void
    {
        DB::transaction(function () use ($finding, $status, $otherwise, $work): void {
            $finding = AuditFinding::whereKey($finding->id)->lockForUpdate()->firstOrFail();
            if ($finding->status !== $status) {
                throw new \DomainException($otherwise);
            }
            $work($finding);
        });
    }
}
