<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\SupportMessage;
use App\Models\SupportRequest;
use App\Services\SupportDesk;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** An institution writes to the platform. What the platform sees of it is in PlatformSupportController. */
class SupportController extends Controller
{
    public const FILE = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];

    public function __construct(private readonly SupportDesk $desk) {}

    public function index(Request $request): View
    {
        $tenant = Institution::findOrFail(Tenant::require());
        $mine = fn () => SupportRequest::where('institution_id', Tenant::currentId())->seenBy($request->user());

        return view('support.index', [
            'requests' => $mine()->with('author')->orderByRaw("status = 'Closed'")->latest('updated_at')->listing(),
            'answered' => $mine()->where('status', SupportRequest::ANSWERED)->count(), 'waiting' => $mine()->where('status', SupportRequest::WAITING)->count(), 'closed' => $mine()->where('status', SupportRequest::CLOSED)->count(),
            'branches' => $tenant->branches()->count(), 'room' => $tenant->limit('branches_limit'),
            'from' => $this->pageBefore(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(SupportRequest::KINDS))],
            'subject' => ['required_unless:kind,branches', 'nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
            'page' => ['nullable', 'string', 'max:255'],
            'branches' => ['required_if:kind,branches', 'nullable', 'integer', 'between:1,500'],
            'file' => self::FILE,
        ], [], ['body' => 'message', 'branches' => 'number of branches']);
        if ($data['kind'] === SupportRequest::BRANCHES) {
            Gate::authorize('branches.manage');
            $data['subject'] = 'Room for '.$data['branches'].' more '.str('branch')->plural((int) $data['branches']);
        }
        $asked = $this->desk->ask(Institution::findOrFail(Tenant::require()), $request->user(), $data, $request->file('file'));

        return redirect()->route('support.show', $asked)->with('success', $asked->number.' is with FedhaDesk. The answer comes here, and the support icon at the top tells you.');
    }

    public function show(Request $request, int $supportRequest): View
    {
        $asked = $this->find($request, $supportRequest);
        $this->desk->read($asked, $request->user());

        return view('support.show', ['request' => $asked->load(['messages.user', 'invoice', 'author', 'institution']), 'isPlatform' => false]);
    }

    public function answer(Request $request, int $supportRequest): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'file' => self::FILE], [], ['body' => 'message']);
        $this->desk->answer($this->find($request, $supportRequest), $request->user(), $data['body'], false, $request->file('file'));

        return back()->with('success', 'Sent to FedhaDesk.');
    }

    public function close(Request $request, int $supportRequest): RedirectResponse
    {
        $asked = $this->find($request, $supportRequest);
        $this->desk->close($asked);

        return back()->with('success', $asked->number.' is closed. Write in it if it comes back.');
    }

    public function file(Request $request, int $supportMessage): StreamedResponse
    {
        $message = SupportMessage::with('request')->findOrFail($supportMessage);
        if (! $request->user()->isSuperAdmin()) {
            $this->find($request, $message->support_request_id);
        }
        abort_unless($message->file_path && Storage::disk('local')->exists($message->file_path), 404);

        return Storage::disk('local')->response($message->file_path, $message->file_name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function find(Request $request, int $id): SupportRequest
    {
        return SupportRequest::where('institution_id', Tenant::require())->seenBy($request->user())->findOrFail($id);
    }

    /** The page they came from is most often the one that failed. */
    private function pageBefore(): ?string
    {
        $before = parse_url((string) request()->header('referer'));
        $path = ($before['host'] ?? '') === request()->getHost() ? ($before['path'] ?? null) : null;

        return $path && ! str_starts_with($path, '/support') && ! in_array($path, ['/', '/home', '/login'], true) ? $path : null;
    }
}
