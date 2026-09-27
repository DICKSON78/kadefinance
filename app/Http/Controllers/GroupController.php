<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Center;
use App\Models\Client;
use App\Models\Group;
use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GroupController extends Controller
{
    public function index(Request $request)
    {
        $query = Group::with(['members', 'center']);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('code', 'like', "%{$request->search}%");
            });
        }

        $groups = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('clients.groups.index', compact('groups'));
    }

    public function create()
    {
        return view('clients.groups.create', ['group' => new Group]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'center_id' => ['nullable', 'exists:centers,id'],
            'description' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['exists:clients,id'],
        ]);

        $institution = \App\Support\Tenant::institution();

        $group = Group::create([
            'name' => $request->name,
            'code' => $request->code ?? 'GRP-' . str_pad((Group::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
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
            'summary' => 'Created group ' . $group->name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('clients.groups.show', $group)
            ->with('success', 'Group ' . $group->name . ' created successfully.');
    }

    public function show(Group $group)
    {
        $group->load(['members', 'center', 'loans']);

        $memberIds = $group->members->pluck('id');
        $availableClients = Client::where('is_active', true)
            ->whereNotIn('id', $memberIds)
            ->orderBy('first_name')->get();

        return view('clients.groups.show', compact('group', 'availableClients'));
    }

    public function edit(Group $group)
    {
        $group->load('members');
        return view('clients.groups.edit', compact('group'));
    }

    public function update(Request $request, Group $group)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'center_id' => ['nullable', 'exists:centers,id'],
            'description' => ['nullable', 'string'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['exists:clients,id'],
        ]);

        $group->update([
            'name' => $request->name,
            'code' => $request->code,
            'description' => $request->description,
            'branch_id' => $request->branch_id,
            'center_id' => $request->center_id,
            'is_active' => $request->boolean('is_active', true),
        ]);

        if ($request->has('member_ids') && $request->member_ids) {
            $group->members()->sync($request->member_ids);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'UPDATE',
            'entity_type' => 'Group',
            'entity_id' => $group->id,
            'entity_code' => $group->code,
            'summary' => 'Updated group ' . $group->name,
            'institution_id' => $group->institution_id,
        ]);

        return redirect()->route('clients.groups.show', $group)
            ->with('success', 'Group updated successfully.');
    }

    public function destroy(Group $group)
    {
        $group->members()->detach();
        $group->delete();

        return redirect()->route('clients.groups')
            ->with('success', 'Group deleted successfully.');
    }

    public function addMember(Request $request, Group $group)
    {
        $request->validate(['client_id' => ['required', 'exists:clients,id']]);
        $group->members()->syncWithoutDetaching([$request->client_id => ['institution_id' => $group->institution_id]]);

        return back()->with('success', 'Client added to group.');
    }

    public function removeMember(Group $group, Client $client)
    {
        $group->members()->detach($client->id);
        return back()->with('success', 'Client removed from group.');
    }
}