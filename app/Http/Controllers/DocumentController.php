<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Document;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Customer;
use App\Models\Insurance\Policy;
use App\Models\Loan;
use App\Models\PayrollEmployee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'staff' => PayrollEmployee::findOrFail($id),
            'insured' => Customer::findOrFail($id),
            'policy' => Policy::findOrFail($id),
            'claim' => Claim::findOrFail($id),
        };
        Gate::authorize($this->ability($owner));

        $data = $request->validate([
            'type' => ['required', 'string', 'max:80'],
            'file' => ['required', ...Document::fileRules()],
        ]);
        $document = Document::attach($owner, $data['file'], $data['type']);
        AuditLog::record('DOCUMENT_ADD', $document, null, "{$document->type} added: {$document->name}");

        return back()->with('success', 'Document saved.');
    }

    public function show(Request $request, Document $document): StreamedResponse
    {
        $owner = $document->documentable ?? abort(404);

        // Staff files are private; client and loan files follow the pages that list them, open to every role.
        if ($owner instanceof PayrollEmployee && $owner->user_id !== $request->user()->id) {
            Gate::authorize('hr.manage');
        }
        if ($owner instanceof Customer || $owner instanceof Policy || $owner instanceof Claim) {
            Gate::authorize('ins.view');
        }
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Document $document): RedirectResponse
    {
        $owner = $document->documentable ?? abort(404);
        Gate::authorize($this->ability($owner));
        abort_if($owner instanceof Loan && $owner->status !== 'Pending', 403, 'The papers of a decided loan are kept.');

        abort_if($owner instanceof Claim && ! $owner->isOpen(), 403, 'The papers of a decided claim are kept.');

        $document->delete();
        AuditLog::record('DOCUMENT_DELETE', $document, null, "{$document->type} deleted: {$document->name}");

        return back()->with('success', 'Document deleted.');
    }

    private function ability(Loan|Client|PayrollEmployee|Customer|Policy|Claim $owner): string
    {
        return match (true) {
            $owner instanceof Loan => 'loans.apply',
            $owner instanceof Client => 'clients.manage',
            $owner instanceof Customer, $owner instanceof Policy => 'ins.underwrite',
            $owner instanceof Claim => 'ins.claims',
            default => 'hr.manage',
        };
    }
}
