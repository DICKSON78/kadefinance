<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Guarantor;
use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GuarantorController extends Controller
{
    public function index(Request $request)
    {
        $query = Guarantor::query();

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")
                    ->orWhere('phone', 'like', "%{$request->search}%")
                    ->orWhere('id_number', 'like', "%{$request->search}%");
            });
        }

        $guarantors = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('clients.guarantors.index', compact('guarantors'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'id_type' => ['nullable', 'string', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $institution = \App\Support\Tenant::institution();
        $data['institution_id'] = $institution?->id;
        $data['is_active'] = $request->boolean('is_active', true);

        $guarantor = Guarantor::create($data);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Guarantor',
            'entity_id' => $guarantor->id,
            'summary' => 'Created guarantor ' . $guarantor->full_name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('clients.guarantors')
            ->with('success', 'Guarantor ' . $guarantor->full_name . ' added successfully.');
    }

    public function update(Request $request, Guarantor $guarantor)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'id_type' => ['nullable', 'string', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $guarantor->update($data);

        return redirect()->route('clients.guarantors')
            ->with('success', 'Guarantor information updated successfully.');
    }

    public function destroy(Guarantor $guarantor)
    {
        $guarantor->delete();
        return redirect()->route('clients.guarantors')
            ->with('success', 'Guarantor deleted successfully.');
    }
}