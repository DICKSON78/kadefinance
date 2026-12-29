<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Center;
use App\Models\CenterMeeting;
use App\Models\CenterMeetingAttendance;
use App\Models\Client;
use App\Services\CenterCollection;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CenterController extends Controller
{
    public function index(Request $request)
    {
        $query = Center::withCount('members')->with(['branch', 'institution']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%"));
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        $centers = $query->orderBy('name')->paginate(15)->withQueryString();

        $stats = [
            'total' => Center::count(),
            'active' => Center::where('is_active', true)->count(),
            'members' => Tenant::applyScope(
                DB::table('center_members')
                    ->join('centers', 'centers.id', '=', 'center_members.center_id'),
                'centers.institution_id'
            )->count(),
            'meetings' => CenterMeeting::count(),
        ];

        return view('centers.index', compact('centers', 'stats'));
    }

    public function create()
    {
        return view('centers.create', ['center' => new Center]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', Tenant::unique('centers')],
            'name' => ['required', 'string', 'max:255'],
            'meeting_frequency' => ['nullable', 'in:Weekly,Biweekly,Monthly'],
            'meeting_day' => ['nullable', 'integer', 'between:1,7'],
            'meeting_time' => ['nullable'],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $institution = Tenant::institution();
        $data['institution_id'] = $institution?->id;

        $center = Center::create($data);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Center',
            'entity_id' => $center->id,
            'entity_code' => $center->code,
            'summary' => 'Created center '.$center->name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('centers.index')->with('success', 'Center '.$center->name.' created successfully.');
    }

    public function edit(Center $center)
    {
        return view('centers.edit', compact('center'));
    }

    public function update(Request $request, Center $center)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', Tenant::unique('centers')->ignore($center)],
            'name' => ['required', 'string', 'max:255'],
            'meeting_frequency' => ['nullable', 'in:Weekly,Biweekly,Monthly'],
            'meeting_day' => ['nullable', 'integer', 'between:1,7'],
            'meeting_time' => ['nullable'],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $center->update($data);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'UPDATE',
            'entity_type' => 'Center',
            'entity_id' => $center->id,
            'entity_code' => $center->code,
            'summary' => 'Updated center '.$center->name,
            'institution_id' => $center->institution_id,
        ]);

        return redirect()->route('centers.index')->with('success', 'Center '.$center->name.' updated successfully.');
    }

    public function toggle(Center $center)
    {
        $center->update(['is_active' => ! $center->is_active]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'UPDATE',
            'entity_type' => 'Center',
            'entity_id' => $center->id,
            'entity_code' => $center->code,
            'summary' => ($center->is_active ? 'Activated' : 'Deactivated').' center '.$center->name,
            'institution_id' => $center->institution_id,
        ]);

        return back()->with('success', ($center->is_active ? 'Center activated.' : 'Center deactivated.'));
    }

    public function show(Center $center)
    {
        $center->load(['members', 'groups.members'])->loadCount('members');
        $clients = Client::where('is_active', true)
            ->whereDoesntHave('centers', fn ($q) => $q->where('center_members.center_id', $center->id))
            ->orderBy('first_name')
            ->get();

        $meetings = $center->meetings()
            ->withCount(['attendance', 'attendance as present_count' => fn ($query) => $query->where('present', true)])
            ->withSum('attendance as collected', 'collected_amount')
            ->orderByDesc('meeting_date')->orderByDesc('id')
            ->get();

        return view('centers.show', compact('center', 'clients', 'meetings'));
    }

    public function addMember(Request $request, Center $center)
    {
        $request->validate(['client_id' => ['required', Tenant::exists('clients')]]);
        $center->members()->syncWithoutDetaching([$request->client_id => ['institution_id' => $center->institution_id]]);

        return redirect()->route('centers.show', $center)->with('success', 'Member added to center successfully.');
    }

    public function removeMember(Center $center, Client $client)
    {
        $center->members()->detach($client->id);

        return redirect()->route('centers.show', $center)->with('success', 'Member removed from center successfully.');
    }

    public function meetings(Center $center)
    {
        $meetings = $center->meetings()
            ->withCount(['attendance', 'attendance as present_count' => fn ($query) => $query->where('present', true)])
            ->withSum('attendance as collected', 'collected_amount')
            ->orderByDesc('meeting_date')->orderByDesc('id')
            ->paginate(15);

        return view('centers.meetings', compact('center', 'meetings'));
    }

    public function storeMeeting(Request $request, Center $center)
    {
        $data = $request->validate([
            'meeting_date' => ['required', 'date'],
            'meeting_time' => ['nullable'],
            'status' => ['required', 'in:Scheduled,In_Progress,Completed,Cancelled'],
            'notes' => ['nullable', 'string'],
        ]);

        $data['center_id'] = $center->id;
        $data['created_by'] = Auth::id();

        $meeting = CenterMeeting::create($data);

        foreach ($center->members as $member) {
            CenterMeetingAttendance::firstOrCreate(
                ['meeting_id' => $meeting->id, 'client_id' => $member->id],
                ['present' => true, 'status' => 'Present', 'collected_amount' => 0]
            );
        }

        return redirect()->route('centers.attendance', $meeting)->with('success', 'Meeting created successfully.');
    }

    /** The collection sheet: who came, what they should pay and what they paid. */
    public function attendance(CenterMeeting $meeting, CenterCollection $collection): View
    {
        return view('centers.attendance', [
            'meeting' => $meeting->load('center.members'),
            'sheet' => $collection->sheet($meeting),
            'collected' => $collection->collected($meeting),
        ]);
    }

    public function saveAttendance(Request $request, CenterMeeting $meeting, CenterCollection $collection): RedirectResponse
    {
        $data = $request->validate([
            'attendance' => ['required', 'array'],
            'attendance.*.present' => ['sometimes', 'boolean'],
        ]);
        $members = $collection->sheet($meeting)->pluck('client.id');

        foreach ($data['attendance'] as $clientId => $row) {
            if (! $members->contains((int) $clientId)) {
                throw ValidationException::withMessages(['attendance' => 'One of the people is not a member of this center.']);
            }
            CenterMeetingAttendance::updateOrCreate(
                ['meeting_id' => $meeting->id, 'client_id' => $clientId],
                ['present' => ! empty($row['present']), 'status' => ! empty($row['present']) ? 'Present' : 'Absent'],
            );
        }

        return back()->with('success', 'Attendance saved successfully.');
    }

    /** Post what members paid at the meeting onto their loans and savings. */
    public function collect(Request $request, CenterMeeting $meeting, CenterCollection $collection): RedirectResponse
    {
        $data = $request->validate([
            'loans' => ['nullable', 'array'], 'loans.*' => ['nullable', 'numeric', 'min:0'],
            'savings' => ['nullable', 'array'], 'savings.*' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'collected_before' => ['required', 'numeric'],
        ]);

        if (array_filter($data['savings'] ?? [])) {
            Gate::authorize('savings.transact');
        }

        try {
            $total = $collection->collect($meeting, $data['loans'] ?? [], $data['savings'] ?? [], $data['payment_method'], (float) $data['collected_before'], Auth::id());
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['loans' => $e->getMessage()]);
        }

        return back()->with('success', 'TZS '.number_format($total).' was posted to the members’ loans and savings.');
    }
}
