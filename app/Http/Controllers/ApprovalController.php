<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\InstitutionSetting;
use App\Models\Signing;
use App\Models\User;
use App\Services\Approvals;
use App\Services\ListCards;
use App\Services\Signings;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    /** Those who decide see everything; everybody else sees what they asked for. */
    public function index(Request $request, Signings $signings): View
    {
        $user = $request->user();
        Tenant::require();
        $institution = Tenant::institution();
        $mine = fn ($query) => $query->when(! $user->can('approvals.decide'), fn ($own) => $own->where('made_by', $user->id));

        $waiting = ApprovalRequest::with('maker')->where('status', ApprovalRequest::WAITING)->tap($mine)->oldest('id')->get();

        return view('admin.approvals', [
            'waiting' => $waiting, 'cards' => app(ListCards::class)->approvals($waiting, ApprovalRequest::where('status', '!=', ApprovalRequest::WAITING)->tap($mine)),
            'decided' => ApprovalRequest::with(['maker', 'decider'])->where('status', '!=', ApprovalRequest::WAITING)->tap($mine)->latest('decided_at')->latest('id')->listing(),
            'actions' => Approvals::actionsFor($institution),
            'rules' => Approvals::rules($institution->id), 'toSign' => $signings->waitingFor($user), 'signs' => Signings::rules($institution->id), 'signKinds' => Signings::kindsFor($institution), 'signRoles' => Signings::roles($institution),
            'unsigned' => User::where('institution_id', $institution->id)->where('is_active', true)->whereNull('signature_path')->orderBy('name')->pluck('name'),
            'papers' => Signing::where('kind', 'approval')->where('status', Signing::COMPLETE)->pluck('id', 'signable_id'),
            'deciders' => User::where('institution_id', $institution->id)->where('is_active', true)->with('roles')->get()->filter(fn (User $one) => Gate::forUser($one)->allows('approvals.decide')),
        ]);
    }

    public function agree(Request $request, ApprovalRequest $approval, Approvals $approvals): RedirectResponse
    {
        $approvals->agree($approval, $request->user());

        return redirect()->route('approvals.index')->with('success', $approval->describe().': done.');
    }

    public function refuse(Request $request, ApprovalRequest $approval, Approvals $approvals): RedirectResponse
    {
        $own = $approval->made_by === $request->user()->id;
        abort_unless($own || $request->user()->can('approvals.decide'), 403);
        $data = $request->validate(['note' => [$own ? 'nullable' : 'required', 'string', 'max:255']], ['note.required' => 'Say why, so that it can be put right.']);
        $approvals->refuse($approval, $request->user(), $data['note'] ?? null);

        return redirect()->route('approvals.index')->with('success', $own ? 'Taken back.' : 'Refused.');
    }

    public function rules(Request $request): RedirectResponse
    {
        Tenant::require();
        $institution = Tenant::institution();
        $data = $request->validate(['on' => ['array'], 'from' => ['array'], 'from.*' => ['nullable', 'numeric', 'min:0']]);
        $rules = collect(Approvals::actionsFor($institution))->filter(fn ($action, string $name) => in_array($name, $data['on'] ?? [], true))
            ->map(fn ($action, string $name) => (float) (collect($data['from'] ?? [])->get($name) ?? 0));
        InstitutionSetting::setValue($institution->id, Approvals::SETTING, $rules->toJson(JSON_FORCE_OBJECT));
        AuditLog::record('UPDATE', $institution, null, 'Work that needs a second person: '.($rules->isEmpty() ? 'none' : $rules->keys()->map(fn (string $name) => config('approvals')[$name]['label'])->implode(', ')));

        return redirect()->to(route('approvals.index').'#rules')->with('success', 'Saved.');
    }
}
