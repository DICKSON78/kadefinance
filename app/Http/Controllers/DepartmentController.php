<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The departments of the office: who works in which, and who heads it. */
class DepartmentController extends Controller
{
    public function index(): View
    {
        $people = User::where('institution_id', Tenant::require())->where('is_active', true)->orderBy('name')->get();
        $placed = Department::with('people')->get()->flatMap(fn (Department $one) => [$one->head_id, ...$one->people->pluck('id')])->filter()->unique();

        return view('files.departments', [
            'departments' => Department::query()->with(['head', 'people'])->orderBy('name')->get(), 'people' => $people,
            'asked' => OfficePaper::query()->whereNotNull('to_department_id')->where('status', OfficePaper::APPROVED)->selectRaw('to_department_id, count(*) as many')->groupBy('to_department_id')->pluck('many', 'to_department_id'),
            'cards' => [
                ['ph-tree-structure', 'Departments', number_format(Department::count()), 'Parts of the office'],
                ['ph-user-circle-gear', 'Without a head', number_format(Department::whereNull('head_id')->count()), 'Nothing can be asked of them yet'],
                ['ph-users-three', 'People placed', number_format($placed->intersect($people->pluck('id'))->count()), 'Of '.number_format($people->count()).' who can sign in'],
                ['ph-lock-simple', 'Files of one department', number_format(OfficeFile::query()->whereNotNull('department_id')->count()), 'Others do not see them'],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$values, $people] = $this->values($request);
        $department = Department::create($values + ['institution_id' => Tenant::require()]);
        $department->people()->sync($people);
        AuditLog::record('CREATE', $department, $department->name, "New department {$department->name}, ".$this->said($department));

        return back()->with('success', $department->name.' is ready.');
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        [$values, $people] = $this->values($request, $department);
        $department->update($values);
        $department->people()->sync($people);
        AuditLog::record('UPDATE', $department, $department->name, "Changed the department {$department->name}, ".$this->said($department->refresh()));

        return back()->with('success', $department->name.' is changed.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        $isUsed = OfficeFile::withTrashed()->where('department_id', $department->id)->exists() || OfficePaper::query()->where(fn ($any) => $any->where('from_department_id', $department->id)->orWhere('to_department_id', $department->id))->exists()
            || OfficeCabinet::query()->whereJsonContains('departments', $department->id)->exists();
        if ($isUsed) {
            throw new \DomainException('Files, cabinets or requests belong to this department, so it stays. Give it another name instead.');
        }
        $department->delete();
        AuditLog::record('DELETE', $department, $department->name, 'Removed the department '.$department->name);

        return back()->with('success', $department->name.' is removed.');
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} */
    private function values(Request $request, ?Department $of = null): array
    {
        $staff = Rule::exists('users', 'id')->where('institution_id', Tenant::require());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Tenant::unique('departments', 'name')->ignore($of?->id)], 'about' => ['nullable', 'string', 'max:200'],
            'head_id' => ['nullable', 'integer', $staff], 'people' => ['nullable', 'array'], 'people.*' => ['integer', $staff],
        ], ['name.unique' => 'There is a department with this name already.']);
        $people = array_map('intval', $data['people'] ?? []);
        if ($data['head_id'] ?? null) {
            $people[] = (int) $data['head_id'];
        }

        return [['name' => $data['name'], 'about' => $data['about'] ?? null, 'head_id' => $data['head_id'] ?? null], array_values(array_unique($people))];
    }

    private function said(Department $department): string
    {
        return 'headed by '.($department->head?->name ?? 'nobody yet').'; people: '.($department->people->pluck('name')->implode(', ') ?: 'nobody');
    }
}
