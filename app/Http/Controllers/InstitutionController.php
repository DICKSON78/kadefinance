<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Services\NewInstitution;
use App\Support\Locations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** The institutions on the platform, as its owner opens, corrects and stops them. */
class InstitutionController extends Controller
{
    public function store(Request $request, NewInstitution $new): RedirectResponse
    {
        if ($request->filled('id')) {
            return $this->update($request, Institution::findOrFail($request->integer('id')));
        }
        $data = $request->validate([
            'institution_name' => ['required', 'string', 'max:255'],
            'institution_type' => ['required', 'string', Rule::exists('institution_types', 'name')->where('is_active', true)],
            'institution_phone' => ['nullable', 'string', 'max:40'],
            'institution_email' => ['nullable', 'email', 'max:255'],
            ...Locations::rules($request),
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', Password::defaults()],
        ], [], ['name' => 'name of the director', 'email' => 'email of the director']);
        $institution = $new->open($data)['institution'];
        AuditLog::record('CREATE', $institution, $institution->code, 'Opened institution '.$institution->name);

        return redirect()->route('saas.institutions.show', $institution)->with('success', $institution->name.' is open. Give the director the password you wrote; they change it after signing in.');
    }

    private function update(Request $request, Institution $institution): RedirectResponse
    {
        $institution->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:60', Rule::unique('institutions')->ignore($institution->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:120'],
            ...Locations::rules($request),
        ]));
        AuditLog::record('UPDATE', $institution, $institution->code, 'Details of '.$institution->name.' changed by the platform');

        return back()->with('success', $institution->name.' is saved.');
    }

    public function toggle(Institution $institution): RedirectResponse
    {
        $institution->update(['is_active' => ! $institution->is_active]);
        $done = $institution->is_active ? 'switched on' : 'switched off';
        AuditLog::record('UPDATE', $institution, $institution->code, 'Institution '.$institution->name.' '.$done);

        return back()->with('success', $institution->name.' is '.$done.'.');
    }
}
