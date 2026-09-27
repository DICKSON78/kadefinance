<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Center;
use App\Models\CenterMeeting;
use App\Models\CenterMeetingAttendance;
use App\Models\Client;
use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
            'members' => \App\Support\Tenant::applyScope(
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
            'code' => ['required', 'string', 'max:50', 'unique:centers,code'],
            'name' => ['required', 'string', 'max:255'],
            'meeting_frequency' => ['nullable', 'in:Weekly,Biweekly,Monthly'],
            'meeting_day' => ['nullable', 'integer', 'between:1,7'],
            'meeting_time' => ['nullable'],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $institution = \App\Support\Tenant::institution();
        $data['institution_id'] = $institution?->id;

        $center = Center::create($data);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Center',
            'entity_id' => $center->id,
            'entity_code' => $center->code,
            'summary' => 'Created center ' . $center->name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('centers.index')->with('success', 'Center ' . $center->name . ' created successfully.');
    }

    public function edit(Center $center)
    {
        return view('centers.edit', compact('center'));
    }

    public function update(Request $request, Center $center)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:centers,code,' . $center->id],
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
            'summary' => 'Updated center ' . $center->name,
            'institution_id' => $center->institution_id,
        ]);

        return redirect()->route('centers.index')->with('success', 'Center ' . $center->name . ' updated successfully.');
    }

    public function toggle(Center $center)
    {
        $center->update(['is_active' => !$center->is_active]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'UPDATE',
            'entity_type' => 'Center',
            'entity_id' => $center->id,
            'entity_code' => $center->code,
            'summary' => ($center->is_active ? 'Activated' : 'Deactivated') . ' center ' . $center->name,
            'institution_id' => $center->institution_id,
        ]);

        return back()->with('success', ($center->is_active ? 'Center activated.' : 'Center deactivated.'));
    }

    public function show(Center $center)
    {
        $center->load(['members', 'groups.members']);
        $clients = Client::where('is_active', true)
            ->whereDoesntHave('centers', fn ($q) => $q->where('center_members.center_id', $center->id))
            ->orderBy('first_name')
            ->get();

        $meetings = $center->meetings()
            ->withCount('attendance')
            ->orderByDesc('meeting_date')
            ->get();

        return view('centers.show', compact('center', 'clients', 'meetings'));
    }

    public function addMember(Request $request, Center $center)
    {
        $request->validate(['client_id' => ['required', 'exists:clients,id']]);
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
            ->withCount('attendance')
            ->orderByDesc('meeting_date')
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

        return redirect()->route('centers.meetings', $center)->with('success', 'Meeting created successfully.');
    }

    public function attendance(CenterMeeting $meeting)
    {
        $meeting->load(['center', 'attendance.client']);

        return view('centers.attendance', compact('meeting'));
    }

    public function saveAttendance(Request $request, CenterMeeting $meeting)
    {
        $request->validate([
            'attendance' => ['required', 'array'],
            'attendance.*.present' => ['sometimes', 'boolean'],
            'attendance.*.collected_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        foreach ($request->attendance as $clientId => $row) {
            CenterMeetingAttendance::updateOrCreate(
                ['meeting_id' => $meeting->id, 'client_id' => $clientId],
                [
                    'present' => !empty($row['present']),
                    'status' => !empty($row['present']) ? 'Present' : 'Absent',
                    'collected_amount' => $row['collected_amount'] ?? 0,
                ]
            );
        }

        return redirect()->route('centers.meetings', $meeting->center)
            ->with('success', 'Attendance saved successfully.');
    }
}