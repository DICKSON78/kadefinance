<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\District;
use App\Models\Institution;
use App\Models\Region;
use App\Services\SubscriptionService;
use App\Support\AppSetup;
use Illuminate\Http\Request;

class InstitutionController extends Controller
{
    public function index()
    {
        return view('admin.institutions', [
            'institutions' => Institution::withCount('branches')->latest('id')->get(),
            'regions' => Region::orderBy('name')->get(),
            'districts' => District::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:120'],
            'region_id' => ['nullable', 'exists:regions,id'],
            'district_id' => ['nullable', 'exists:districts,id'],
            'logo' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isNew = empty($request->input('id'));

        $inst = $isNew
            ? Institution::create(array_merge($data, ['is_active' => $data['is_active'] ?? 1]))
            : tap(Institution::findOrFail($request->input('id')))->update(array_merge($data, ['is_active' => $data['is_active'] ?? 1]));

        if ($isNew) {
            AppSetup::run($inst);
            app(SubscriptionService::class)->startTrial($inst);
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'username' => $request->user()->name,
            'action' => $isNew ? 'CREATE' : 'UPDATE',
            'entity_type' => 'Institution',
            'entity_id' => $inst->id,
            'entity_code' => $inst->code,
            'summary' => $isNew ? 'Created institution '.$inst->name : 'Updated institution '.$inst->name,
            'old_values' => $isNew ? [] : $inst->getOriginal(),
            'new_values' => $inst->getAttributes(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $inst->id,
        ]);

        return redirect()->route('admin.institutions')->with('success', 'Institution "'.$inst->name.'" '.($isNew ? 'created.' : 'updated.'));
    }

    public function toggle(Request $request, Institution $institution)
    {
        $institution->update(['is_active' => ! $institution->is_active]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'username' => $request->user()->name,
            'action' => 'UPDATE',
            'entity_type' => 'Institution',
            'entity_id' => $institution->id,
            'entity_code' => $institution->code,
            'summary' => ($institution->is_active ? 'Activated' : 'Deactivated').' institution '.$institution->name,
            'old_values' => ['is_active' => ! $institution->is_active],
            'new_values' => ['is_active' => $institution->is_active],
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $institution->id,
        ]);

        return redirect()->route('admin.institutions')->with('success', 'Institution "'.$institution->name.'" '.($institution->is_active ? 'activated.' : 'deactivated.'));
    }

    public function show(Institution $institution)
    {
        return response()->json($institution->load('branches'));
    }
}
