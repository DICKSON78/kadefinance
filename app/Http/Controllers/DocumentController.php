<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Collateral;
use App\Models\ComplianceDutyRecord;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Guarantor;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Customer;
use App\Models\Insurance\Policy;
use App\Models\InsuranceClaim;
use App\Models\JobApplicant;
use App\Models\Loan;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Models\OnlineMeeting;
use App\Models\PayrollEmployee;
use App\Models\SavingsAccount;
use App\Models\StaffClaim;
use App\Models\SupplierBill;
use App\Models\Vendor;
use App\Services\OfficeFiles;
use App\Support\Pictures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function store(Request $request, string $kind, int $id): RedirectResponse
    {
        $owner = match ($kind) {
            'loan' => Loan::findOrFail($id),
            'client' => Client::findOrFail($id),
            'savings' => SavingsAccount::findOrFail($id),
            'guarantor' => Guarantor::findOrFail($id),
            'collateral' => Collateral::findOrFail($id),
            'staff' => PayrollEmployee::findOrFail($id),
            'insured' => Customer::findOrFail($id),
            'policy' => Policy::findOrFail($id),
            'claim' => Claim::findOrFail($id),
            'loan-claim' => InsuranceClaim::findOrFail($id),
            'expense' => Expense::findOrFail($id),
            'bill' => SupplierBill::findOrFail($id),
            'supplier' => Vendor::findOrFail($id),
            'staff-claim' => StaffClaim::findOrFail($id),
            'applicant' => JobApplicant::findOrFail($id),
        };
        Gate::authorize($this->ability($owner));

        $data = $request->validate([
            'type' => ['required', 'string', 'max:80'],
            'file' => ['required_without:files', ...Document::fileRules()],
            'files' => ['required_without:file', 'array', 'max:10'],
            'files.*' => Document::fileRules(),
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ]);
        $files = $data['files'] ?? [$data['file']];
        foreach ($files as $file) {
            $document = Document::attach($owner, $file, $data['type']);
            if ($data['expires_on'] ?? null) {
                $document->update(['expires_on' => $data['expires_on']]);
            }
            AuditLog::record('DOCUMENT_ADD', $document, null, "{$document->type} added: {$document->name}");
        }

        return back()->with('success', count($files) > 1 ? count($files).' documents saved.' : 'Document saved.');
    }

    public function show(Request $request, Document $document): StreamedResponse
    {
        $this->ensureMayOpen($request, $document);
        $this->noteOpened($request, $document);

        return Storage::disk('local')->response($document->path, $document->name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'], $request->boolean('download') ? 'attachment' : 'inline');
    }

    /** A small picture for lists. Too small to read a number from, so it is not written down as opened. */
    public function thumb(Request $request, Document $document): StreamedResponse|Response
    {
        $this->ensureMayOpen($request, $document);
        abort_unless($document->look() === 'image', 404);
        $disk = Storage::disk('local');
        if (! $disk->exists($document->thumbPath())) {
            $small = Pictures::thumb((string) $disk->get($document->path));
            abort_if($small === null, 404);
            $disk->put($document->thumbPath(), $small);
        }

        return $disk->response($document->thumbPath(), null, ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** Somebody looked at the paper itself and says whether it is good. */
    public function check(Request $request, Document $document): RedirectResponse
    {
        $owner = $document->documentable ?? abort(404);
        abort_if($owner instanceof OfficeFile || $owner instanceof OfficePaper || $owner instanceof OnlineMeeting, 404);
        Gate::authorize($this->ability($owner));
        $data = $request->validate([
            'verdict' => ['required', 'in:'.Document::ACCEPTED.','.Document::REFUSED],
            'refusal_reason' => ['nullable', 'required_if:verdict,'.Document::REFUSED, 'string', 'max:255'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
        ], ['refusal_reason.required_if' => 'Write why it is refused.']);
        $isGood = $data['verdict'] === Document::ACCEPTED;
        if ($isGood && ($data['expires_on'] ?? null) && $data['expires_on'] < today()->toDateString()) {
            return back()->withErrors(['expires_on' => 'This paper has already expired, so it cannot be accepted.']);
        }

        $document->update([
            'verdict' => $data['verdict'], 'refusal_reason' => $isGood ? null : $data['refusal_reason'], 'expires_on' => $data['expires_on'] ?? $document->expires_on?->toDateString(),
            'checked_by' => $request->user()->id, 'checked_at' => now(),
        ]);
        AuditLog::record('DOCUMENT_CHECK', $document, null, "{$document->type} ".strtolower($document->verdict).($isGood ? '' : ': '.$document->refusal_reason).": {$document->name}");

        return back()->with('success', $document->type.' '.strtolower($document->verdict).'.');
    }

    private function ensureMayOpen(Request $request, Document $document): void
    {
        $owner = $document->documentable ?? abort(404);

        // Staff files are private; client and loan files follow the pages that list them, open to every role.
        if ($owner instanceof PayrollEmployee && $owner->user_id !== $request->user()->id) {
            Gate::authorize('hr.manage');
        }
        if ($owner instanceof SavingsAccount) {
            Gate::authorize('savings.view');
        }
        if ($owner instanceof Customer || $owner instanceof Policy || $owner instanceof Claim) {
            Gate::authorize('ins.view');
        }
        if ($owner instanceof Expense || $owner instanceof SupplierBill || $owner instanceof Vendor) {
            Gate::authorize('accounting.manage');
        }
        if ($owner instanceof InsuranceClaim) {
            Gate::authorize('insurance.view');
        }
        if ($owner instanceof ComplianceDutyRecord) {
            Gate::authorize('compliance.manage');
        }
        if (($owner instanceof StaffClaim && $owner->employee?->user_id !== $request->user()->id) || $owner instanceof JobApplicant) {
            Gate::authorize('hr.manage');
        }
        // Whoever may not open these is not told that they are there.
        abort_if($owner instanceof OfficeFile && ! $owner->opensFor($request->user()), 404);
        abort_if($owner instanceof OfficePaper && ! $owner->opensFor($request->user()), 404);
        abort_if(($owner instanceof OfficeFile || $owner instanceof OfficePaper) && $owner->isClosedNow(), 423, 'Write the code number first.');
        abort_if($owner instanceof OnlineMeeting && ! $owner->mayRead($request->user()), 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);
    }

    /** Who opened somebody's identity papers, once an hour for each person and paper. */
    private function noteOpened(Request $request, Document $document): void
    {
        if ($document->documentable instanceof OfficeFile) {
            app(OfficeFiles::class)->noteOpened($document->documentable, $request->user());
        }
        if ($document->isPersonal() && Cache::add('paper-opened:'.$document->id.':'.$request->user()->id, true, now()->addHour())) {
            AuditLog::record('DOCUMENT_OPEN', $document, null, "{$document->type} opened: {$document->name}");
        }
    }

    /** Papers a decision was made on stay, even when a better copy comes later. One added by mistake after it can still go. */
    private function ensureNotDecidedOn(Document $document, Loan|Client|Guarantor|Collateral $owner): void
    {
        $loans = match (true) {
            $owner instanceof Loan => Loan::whereKey($owner->id),
            $owner instanceof Client => Loan::where('client_id', $owner->id),
            $owner instanceof Collateral => Loan::whereIn('id', $owner->securedLoans()->pluck('id')),
            default => Loan::where(fn ($query) => $query->where('guarantor1_id', $owner->id)->orWhere('guarantor2_id', $owner->id)),
        };
        $added = $document->created_at->toDateString();
        $loans->withoutGlobalScopes()->where('status', '!=', 'Pending');
        if (! in_array($document->type, [Document::AGREEMENT, 'Guarantor statement'], true)) {
            $loans->where(fn ($query) => $query->whereNull('approval_date')->orWhereDate('approval_date', '>=', $added)->orWhereDate('disbursement_date', '>=', $added));
        }
        abort_if($loans->exists(), 403, 'A loan was decided with these papers, so they are kept. Add the new one beside it.');
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $owner = $document->documentable ?? abort(404);
        // What is attached to a paper is taken off while it is written, on its own page.
        abort_if($owner instanceof OfficePaper, 404);
        abort_if($owner instanceof ComplianceDutyRecord, 403, 'This paper proves that a duty was done, so it stays.');
        if ($owner instanceof OfficeFile || $owner instanceof OnlineMeeting) {
            return $this->destroyOfOffice($request, $document, $owner);
        }
        Gate::authorize($this->ability($owner));
        if ($owner instanceof Loan || $owner instanceof Client || $owner instanceof Guarantor || $owner instanceof Collateral) {
            $this->ensureNotDecidedOn($document, $owner);
        }

        // Whoever takes money in may not make the signed form disappear.
        $owner instanceof SavingsAccount && Gate::authorize('savings.hold');
        abort_if($owner instanceof InsuranceClaim && ($owner->sent_on || $owner->status !== 'Submitted'), 403, 'This paper already went with the claim, so it stays.');
        abort_if($owner instanceof Claim && ! $owner->isOpen(), 403, 'The papers of a decided claim are kept.');

        $document->delete();
        AuditLog::record('DOCUMENT_DELETE', $document, null, "{$document->type} deleted: {$document->name}");

        return back()->with('success', 'Document deleted.');
    }

    /** Scanned papers of the office go only through those who look after the cabinets; those of a meeting through its host. */
    private function destroyOfOffice(Request $request, Document $document, OfficeFile|OnlineMeeting $owner): RedirectResponse
    {
        if ($owner instanceof OfficeFile) {
            Gate::authorize('files.manage');
            abort_if($owner->isClosedNow(), 423, 'Write the code number first.');
            abort_if($owner->keep_until?->gte(today()) ?? false, 403, 'This file has to be kept until '.$owner->keep_until?->format('d M Y').', so its papers stay.');
        } else {
            abort_unless($owner->mayRead($request->user()), 404);
            abort_unless($owner->host_id === $request->user()->id, 403, 'Only the host of the meeting does this.');
        }
        $document->delete();
        AuditLog::record('DOCUMENT_DELETE', $owner, $owner->number, "{$document->type} deleted".($owner instanceof OfficeFile && $owner->isLocked() ? '' : ": {$document->name}"));

        return back()->with('success', 'Document deleted.');
    }

    private function ability(Loan|Client|SavingsAccount|Guarantor|Collateral|PayrollEmployee|Customer|Policy|Claim|Expense|SupplierBill|Vendor|StaffClaim|JobApplicant|InsuranceClaim $owner): string
    {
        return match (true) {
            $owner instanceof Loan, $owner instanceof Collateral => 'loans.apply',
            $owner instanceof Client, $owner instanceof Guarantor => 'clients.manage',
            $owner instanceof SavingsAccount => 'savings.transact',
            $owner instanceof Customer, $owner instanceof Policy => 'ins.underwrite',
            $owner instanceof Claim => 'ins.claims',
            $owner instanceof InsuranceClaim => 'insurance.view',
            $owner instanceof Expense, $owner instanceof SupplierBill, $owner instanceof Vendor => 'accounting.manage',
            default => 'hr.manage',
        };
    }
}
