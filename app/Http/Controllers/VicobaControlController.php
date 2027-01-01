<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Group;
use App\Models\InstitutionSetting;
use App\Models\VicobaControlReport;
use App\Models\VicobaFine;
use App\Models\VicobaMeeting;
use App\Models\VicobaShareOut;
use App\Services\PdfPaper;
use App\Services\VicobaControl;
use App\Services\VicobaNotices;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Internal control of a group, the papers members sign, and what members are told by SMS. */
class VicobaControlController extends Controller
{
    public const EDUCATION = ['Form four certificate', 'Form six certificate', 'Certificate or diploma', 'Degree'];

    public function index(Request $request, VicobaControl $control): View
    {
        $groups = Group::where('is_vicoba', true)->orderBy('name')->get();
        $group = $groups->firstWhere('id', $request->integer('group')) ?? $groups->first();
        $last = $group?->controlReports()->latest('to_day')->first();
        $from = $last ? $last->to_day->toImmutable()->addDay() : ($group?->cycle_started_at ?? today())->toImmutable();
        $from = $from->min(CarbonImmutable::today());

        return view('vicoba.control', [
            'groups' => $groups, 'group' => $group, 'person' => $group ? $control->person($group) : null, 'from' => $from, 'to' => CarbonImmutable::today(),
            'figures' => $group ? $control->figures($group, $from, CarbonImmutable::today()) : [],
            'reports' => $group ? $group->controlReports()->latest('id')->get() : collect(),
            'members' => $group ? $group->vicobaMembers()->with('client')->where('is_active', true)->get()->sortBy('name')->values() : collect(),
        ]);
    }

    /** Somebody from outside the group, or the schooling of the member who was chosen on the page of the leaders. */
    public function person(Request $request, Group $group, VicobaControl $control): RedirectResponse
    {
        abort_unless($group->is_vicoba, 404);
        $member = $control->person($group)['member'] ?? null;
        $data = $request->validate(['name' => [Rule::requiredIf(! $member), 'nullable', 'string', 'max:160'], 'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,16}$/'], 'education' => ['required', Rule::in(self::EDUCATION)]]);
        $group->update(['controller' => $member ? ['education' => $data['education']] : $data]);
        AuditLog::record('UPDATE', $group, $group->code, ($member?->name ?? $data['name']).' checks the books of '.$group->name);

        return back()->with('success', 'Saved.');
    }

    public function store(Request $request, Group $group, VicobaControl $control): RedirectResponse
    {
        abort_unless($group->is_vicoba, 404);
        $person = $control->person($group);
        if (! $person || ! $person['education']) {
            return back()->withErrors(['general' => 'Write first who checks the books of this group, and their schooling.']);
        }
        $data = $request->validate([
            'from_day' => ['required', 'date', 'before_or_equal:to_day'], 'to_day' => ['required', 'date', 'before_or_equal:today'],
            'checks' => ['required', 'array'], 'checks.*' => ['required', Rule::in(['good', 'bad'])],
            'findings' => [Rule::requiredIf(in_array('bad', (array) $request->input('checks'), true)), 'nullable', 'string', 'max:5000'], 'advice' => ['nullable', 'string', 'max:5000'],
            'presented_on' => ['nullable', 'date', 'after_or_equal:to_day', 'before_or_equal:today'],
        ], ['findings.required' => 'Something was marked as not in order. Write what was found.']);
        if (array_diff(array_keys(VicobaControl::CHECKS), array_keys($data['checks'])) !== []) {
            return back()->withErrors(['general' => 'Answer every part of the check.'])->withInput();
        }

        $report = DB::transaction(function () use ($group, $data, $person, $control): VicobaControlReport {
            Group::whereKey($group->id)->lockForUpdate()->first();

            return $group->controlReports()->create([
                ...$data, 'checks' => array_intersect_key($data['checks'], VicobaControl::CHECKS), 'institution_id' => $group->institution_id, 'controller_name' => $person['name'], 'created_by' => Auth::id(),
                'report_no' => 'IC-'.$group->code.'-'.str_pad((string) ($group->controlReports()->count() + 1), 3, '0', STR_PAD_LEFT),
                'figures' => $control->figures($group, CarbonImmutable::parse($data['from_day']), CarbonImmutable::parse($data['to_day'])),
            ]);
        });
        AuditLog::record('CREATE', $report, $report->report_no, 'Internal control report of '.$group->name);

        return redirect()->route('vicoba.control', ['group' => $group->id])->with('success', 'Report '.$report->report_no.' saved. Print it and read it to the members.');
    }

    /** The day it was read to the members, or the day what it found was put right. */
    public function mark(Request $request, VicobaControlReport $report): RedirectResponse
    {
        $data = $request->validate(['what' => ['required', Rule::in(['presented_on', 'settled_on'])], 'day' => ['required', 'date', 'after_or_equal:'.$report->to_day->toDateString(), 'before_or_equal:today']]);
        if ($data['what'] === 'settled_on' && ! $report->presented_on) {
            return back()->withErrors(['general' => 'The report is read to the members first.']);
        }
        $report->update([$data['what'] => $data['day']]);
        AuditLog::record('UPDATE', $report, $report->report_no, $report->report_no.($data['what'] === 'presented_on' ? ' was read to the members' : ' was settled'));

        return back()->with('success', 'Saved.');
    }

    public function paper(VicobaControlReport $report): Response
    {
        $report->load('group.institution');

        return PdfPaper::show('vicoba.control_pdf', ['report' => $report, 'group' => $report->group], $report->report_no.'.pdf');
    }

    public function shareOutPaper(VicobaShareOut $shareOut): Response
    {
        $shareOut->load(['group.institution', 'lines.member.client']);

        return PdfPaper::show('vicoba.shareout_pdf', ['shareOut' => $shareOut, 'group' => $shareOut->group, 'leaders' => $this->leaders($shareOut->group)], $shareOut->share_out_no.'.pdf');
    }

    public function meetingPaper(VicobaMeeting $meeting): Response
    {
        $meeting->load(['group.institution', 'items.member.client', 'attendance.member.client']);

        return PdfPaper::show('vicoba.meeting_pdf', ['meeting' => $meeting, 'fines' => VicobaFine::where('meeting_id', $meeting->id)->with('member.client')->get(), 'group' => $meeting->group, 'leaders' => $this->leaders($meeting->group)], $meeting->meeting_no.'.pdf');
    }

    /** Each message costs, so the institution switches them on by itself. */
    public function notices(Request $request): RedirectResponse
    {
        if (! $institutionId = Tenant::currentId()) {
            return back()->with('error', 'Choose an institution first.');
        }
        foreach ([VicobaNotices::RECEIPTS, VicobaNotices::REMINDERS] as $setting) {
            InstitutionSetting::setValue($institutionId, $setting, $request->boolean($setting) ? 'on' : 'off');
        }
        AuditLog::record('UPDATE', Tenant::institution(), null, 'Messages to members of groups: after a meeting '.($request->boolean(VicobaNotices::RECEIPTS) ? 'on' : 'off').', before a meeting '.($request->boolean(VicobaNotices::REMINDERS) ? 'on' : 'off'));

        return back()->with('success', 'Saved.');
    }

    public function quarterSent(Request $request, Group $group): RedirectResponse
    {
        abort_unless($group->is_vicoba, 404);
        $data = $request->validate(['quarter' => ['required', 'regex:/^20\d{2}-[1-4]$/']]);
        [$year, $quarter] = array_map('intval', explode('-', $data['quarter']));
        if (CarbonImmutable::create($year, $quarter * 3, 1)->endOfMonth()->isFuture()) {
            return back()->withErrors(['general' => 'This quarter has not ended yet.']);
        }
        if ($data['quarter'] > (string) $group->quarter_sent) {
            $group->update(['quarter_sent' => $data['quarter']]);
            AuditLog::record('UPDATE', $group, $group->code, 'The report of quarter '.$data['quarter'].' of '.$group->name.' was sent');
        }

        return back()->with('success', 'Marked as sent.');
    }

    /** The members who signed that what they owe may be shown to lenders and credit bureaus: regulation 27(3). */
    public function consent(Request $request, Group $group): RedirectResponse
    {
        abort_unless($group->is_vicoba, 404);
        $data = $request->validate(['clients' => ['nullable', 'array', 'max:60'], 'clients.*' => ['integer'], 'day' => ['required', 'date', 'before_or_equal:today']]);
        $clients = Client::whereIn('id', $group->vicobaMembers()->select('client_id'))->whereIn('id', $data['clients'] ?? [])->where(fn ($query) => $query->whereNull('consent_shared')->orWhere('consent_shared', false))->get();
        $clients->each(fn (Client $client) => $client->update(['consent_shared' => true, 'consent_date' => $data['day']]));
        AuditLog::record('UPDATE', $group, $group->code, $clients->count().' members of '.$group->name.' signed the credit consent');

        return back()->with('success', $clients->count().' members are written as having signed.');
    }

    /** @return array<string, string> Post => name. */
    private function leaders(Group $group): array
    {
        $held = $group->vicobaMembers()->with('client')->where('is_active', true)->whereIn('role', ['Chairperson', 'Secretary', 'Treasurer'])->get()->keyBy('role');

        return collect(['Chairperson', 'Secretary', 'Treasurer'])->mapWithKeys(fn (string $post) => [$post => $held->get($post)?->name ?? ''])->all();
    }
}
