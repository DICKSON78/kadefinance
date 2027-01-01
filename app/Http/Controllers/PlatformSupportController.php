<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Role;
use App\Models\SupportRequest;
use App\Models\SupportVisitor;
use App\Services\SupportDesk;
use App\Support\SupportVisit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The platform answers institutions, and looks inside one to find what is wrong there. */
class PlatformSupportController extends Controller
{
    public function __construct(private readonly SupportDesk $desk) {}

    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), ['answered', 'closed', 'branches'], true) ? $request->query('show') : 'waiting';
        $many = SupportRequest::selectRaw('status, COUNT(*) as many')->groupBy('status')->pluck('many', 'status');

        return view('saas.support', [
            'show' => $show,
            'many' => $many,
            'branches' => SupportRequest::open()->where('kind', SupportRequest::BRANCHES)->count(),
            'requests' => SupportRequest::with(['institution', 'author'])
                ->when($show === 'branches', fn ($query) => $query->open()->where('kind', SupportRequest::BRANCHES), fn ($query) => $query->where('status', ucfirst($show)))
                ->latest('updated_at')->listing(),
        ]);
    }

    public function show(Request $request, SupportRequest $supportRequest): View
    {
        $this->desk->read($supportRequest, $request->user());

        return view('support.show', ['request' => $supportRequest->load(['messages.user', 'invoice', 'author', 'institution']), 'isPlatform' => true]);
    }

    public function answer(Request $request, SupportRequest $supportRequest): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'file' => SupportController::FILE], [], ['body' => 'message']);
        $this->desk->answer($supportRequest, $request->user(), $data['body'], true, $request->file('file'));

        return back()->with('success', 'Sent to '.$supportRequest->institution->name.'.');
    }

    public function close(SupportRequest $supportRequest): RedirectResponse
    {
        $this->desk->close($supportRequest);

        return back()->with('success', $supportRequest->number.' is closed.');
    }

    public function give(Request $request, SupportRequest $supportRequest): RedirectResponse
    {
        $data = $request->validate(['branches' => ['required', 'integer', 'between:1,500'], 'price' => ['nullable', 'numeric', 'between:0,999999999'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->desk->give($supportRequest, $request->user(), (int) $data['branches'], round((float) ($data['price'] ?? 0), 2), $data['note'] ?? null);

        return back()->with('success', $supportRequest->institution->name.($supportRequest->billing_invoice_id ? ' has the invoice. The branches open when it is paid.' : ' can open them now.'));
    }

    public function enter(Request $request, Institution $institution): RedirectResponse
    {
        SupportVisit::begin($request, $institution);
        // Under the name of the platform, so that the office knows who looked; nothing else is written during the visit.
        AuditLog::create([
            'username' => SupportVisitor::NAME, 'action' => 'SUPPORT', 'entity_type' => 'Institution', 'entity_id' => $institution->id, 'entity_code' => $institution->code,
            'summary' => 'FedhaDesk Support opened the system to find a fault. A visit can look and changes nothing.', 'ip_address' => $request->ip(), 'institution_id' => $institution->id,
        ]);
        // From a request it opens on the page where the trouble was.
        $page = (string) $request->input('page');

        return preg_match('#^/(?![/\\\\])#', $page) === 1 ? redirect()->to($page) : redirect()->route('home');
    }

    public function look(Request $request): RedirectResponse
    {
        $institution = SupportVisit::institution($request, $request->user());
        $role = $institution ? SupportVisit::roles($institution)->firstWhere('id', $request->integer('role')) : null;
        if ($role instanceof Role) {
            SupportVisit::look($request, $role);
        }

        // What is open may not be open to this role, so it begins on their first page.
        return redirect()->route('home');
    }

    public function leave(Request $request): RedirectResponse
    {
        $institution = SupportVisit::end($request);

        return $institution ? redirect()->route('saas.institutions.show', $institution) : redirect()->route('home');
    }
}
