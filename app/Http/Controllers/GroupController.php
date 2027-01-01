<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Group;
use App\Services\ListCards;
use App\Services\RecordKeeper;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GroupController extends Controller
{
    public function index(Request $request)
    {
        $query = Group::with(['members', 'center']);

        $query->searched($request->query('search'));

        $groups = $query->orderByDesc('id')->listing(search: false);

        return view('clients.groups.index', compact('groups') + ['cards' => app(ListCards::class)->groups()]);
    }

    public function create()
    {
        return view('clients.groups.create', ['group' => new Group]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Tenant::unique('groups')],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'center_id' => ['nullable', Tenant::exists('centers')],
            'description' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => [Tenant::exists('clients')],
        ]);

        $institution = Tenant::institution();

        $group = Group::create([
            'name' => $request->name,
            'code' => $request->code ?? 'GRP-'.str_pad((Group::withoutGlobalScopes()->max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
            'description' => $request->description,
            'branch_id' => $request->branch_id,
            'center_id' => $request->center_id,
            'institution_id' => $institution?->id,
            'is_active' => true,
        ]);

        if ($request->filled('member_ids')) {
            $group->members()->sync($request->member_ids);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Group',
            'entity_id' => $group->id,
            'entity_code' => $group->code,
            'summary' => 'Created group '.$group->name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('clients.groups.show', $group)
            ->with('success', 'Group '.$group->name.' created successfully.');
    }

    public function show(Group $group)
    {
        $group->load(['members', 'center', 'loans.schedules']);

        $memberIds = $group->members->pluck('id');
        $availableClients = Client::where('is_active', true)
            ->whereNotIn('id', $memberIds)
            ->orderBy('first_name')->get();

        return view('clients.groups.show', compact('group', 'availableClients'));
    }

    public function edit(Group $group)
    {
        if ($group->is_vicoba) {
            return $this->onItsOwnPage($group);
        }
        $group->load('members');

        return view('clients.groups.edit', compact('group'));
    }

    public function update(Request $request, Group $group)
    {
        if ($group->is_vicoba) {
            return $this->onItsOwnPage($group);
        }
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Tenant::unique('groups')->ignore($group)],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'center_id' => ['nullable', Tenant::exists('centers')],
            'description' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => [Tenant::exists('clients')],
        ]);

        DB::transaction(function () use ($request, $group): void {
            $group->update([
                'name' => $request->name,
                'code' => $request->code,
                'description' => $request->description,
                'branch_id' => $request->branch_id,
                'center_id' => $request->center_id,
                'is_active' => $request->boolean('is_active', $group->is_active),
            ]);

            if ($request->has('member_ids') && $request->member_ids) {
                // Clients who are switched off are not on the form, so leaving them out does not remove them.
                $left = $group->members->where('is_active', true)->whereNotIn('id', $request->member_ids);
                $left->each(fn (Client $client) => $this->ensureMayLeave($client));
                $group->members()->detach($left->pluck('id'));
                $group->members()->syncWithoutDetaching(collect($request->member_ids)->mapWithKeys(fn ($id) => [$id => ['institution_id' => $group->institution_id]])->all());
            }
        });

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'UPDATE',
            'entity_type' => 'Group',
            'entity_id' => $group->id,
            'entity_code' => $group->code,
            'summary' => 'Updated group '.$group->name,
            'institution_id' => $group->institution_id,
        ]);

        return redirect()->route('clients.groups.show', $group)
            ->with('success', 'Group updated successfully.');
    }

    public function destroy(Group $group, RecordKeeper $keeper): RedirectResponse
    {
        $keeper->delete('group', $group);

        return redirect()->route('clients.groups')->with('success', 'Group deleted.');
    }

    public function addMember(Request $request, Group $group)
    {
        if ($group->is_vicoba) {
            return $this->onItsOwnPage($group);
        }
        $request->validate(['client_id' => ['required', Tenant::exists('clients')]]);
        $group->members()->syncWithoutDetaching([$request->client_id => ['institution_id' => $group->institution_id]]);

        return back()->with('success', 'Client added to group.');
    }

    public function removeMember(Group $group, Client $client)
    {
        if ($group->is_vicoba) {
            return $this->onItsOwnPage($group);
        }
        $member = $group->members()->findOrFail($client->id);
        $this->ensureMayLeave($member);
        $group->members()->detach($member->id);

        return back()->with('success', 'Client removed from group.');
    }

    /** A savings group has rules of its own about who is in it and what it is called, so it changes only there. */
    private function onItsOwnPage(Group $group): RedirectResponse
    {
        return redirect()->route('clients.groups.show', $group)->withErrors(['general' => $group->name.' is a VICOBA group. Its members, its name and its branch are changed in the VICOBA app, under its own rules.']);
    }

    private function ensureMayLeave(Client $member): void
    {
        if ($member->pivot->hasHistory()) {
            throw ValidationException::withMessages(['general' => $member->full_name.' has savings, loans or meetings in this group, so they are kept in it. Make them inactive on the group’s VICOBA page.']);
        }
    }
}
