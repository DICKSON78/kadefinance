<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Institution;
use App\Services\SubscriptionService;
use App\Services\SupportDesk;
use App\Support\Locations;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BranchController extends Controller
{
    public function index()
    {
        return view('admin.branches', [
            'branches' => Branch::with(['institution', 'region', 'district'])->latest('id')->get(),
            'room' => Tenant::institution()?->limit('branches_limit') ?? PHP_INT_MAX,
            'asked' => ($institution = Tenant::institution()) ? app(SupportDesk::class)->branchesAsked($institution) : null,
            'institutions' => Institution::orderBy('name')
                ->whereKey(Auth::user()->institution_id)
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['institution_id' => $request->user()->institution_id]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            ...Locations::rules($request),
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:120'],
            'institution_id' => ['required', 'exists:institutions,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isNew = empty($request->input('id'));
        if ($isNew) {
            app(SubscriptionService::class)->ensureCapacity(Institution::find($data['institution_id']), 'branches_limit');
        }

        $branch = $isNew
            ? Branch::create(array_merge($data, ['is_active' => ($data['is_active'] ?? 1)]))
            : tap(Branch::findOrFail($request->input('id')))->update(array_merge($data, ['is_active' => $data['is_active'] ?? 1]));

        AuditLog::create([
            'user_id' => $request->user()->id,
            'username' => $request->user()->name,
            'action' => $isNew ? 'CREATE' : 'UPDATE',
            'entity_type' => 'Branch',
            'entity_id' => $branch->id,
            'entity_code' => $branch->code,
            'summary' => $isNew ? 'Created branch '.$branch->name : 'Updated branch '.$branch->name,
            'old_values' => $isNew ? [] : $branch->getOriginal(),
            'new_values' => $branch->getAttributes(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $branch->institution_id,
        ]);

        return redirect()->route('admin.branches')->with('success', 'Branch "'.$branch->name.'" '.($isNew ? 'created.' : 'updated.'));
    }

    public function toggle(Request $request, Branch $branch)
    {
        $branch->update(['is_active' => ! $branch->is_active]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'username' => $request->user()->name,
            'action' => 'UPDATE',
            'entity_type' => 'Branch',
            'entity_id' => $branch->id,
            'entity_code' => $branch->code,
            'summary' => ($branch->is_active ? 'Activated' : 'Deactivated').' branch '.$branch->name,
            'old_values' => ['is_active' => ! $branch->is_active],
            'new_values' => ['is_active' => $branch->is_active],
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $branch->institution_id,
        ]);

        return redirect()->route('admin.branches')->with('success', 'Branch "'.$branch->name.'" '.($branch->is_active ? 'activated.' : 'deactivated.'));
    }

    public function show(Branch $branch)
    {
        return response()->json($branch->load('institution'));
    }
}
