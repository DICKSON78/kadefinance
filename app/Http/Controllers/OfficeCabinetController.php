<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficeFolder;
use App\Models\Role;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Makes, names and opens the cabinets themselves. */
class OfficeCabinetController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $cabinet = OfficeCabinet::create($this->values($request) + ['institution_id' => Tenant::require(), 'place' => (int) OfficeCabinet::max('place') + 1]);
        AuditLog::record('CREATE', $cabinet, $cabinet->name, 'New cabinet '.$cabinet->name);

        return redirect()->route('files.cabinet', $cabinet)->with('success', $cabinet->name.' is ready.');
    }

    public function update(Request $request, OfficeCabinet $cabinet): RedirectResponse
    {
        $cabinet->update($this->values($request, $cabinet));
        AuditLog::record('UPDATE', $cabinet, $cabinet->name, 'Changed the cabinet '.$cabinet->name.'; it opens for '.($cabinet->roles ? implode(', ', [...$cabinet->roles, ...Department::whereKey($cabinet->departments ?? [])->pluck('name')]) : 'everybody'));

        return back()->with('success', 'The cabinet is changed.');
    }

    public function destroy(OfficeCabinet $cabinet): RedirectResponse
    {
        if (OfficeFile::withTrashed()->where('office_cabinet_id', $cabinet->id)->exists()) {
            throw new \DomainException('There are still files in this cabinet, or in the bin from it. Move them first.');
        }
        $cabinet->delete();
        AuditLog::record('DELETE', $cabinet, $cabinet->name, 'Removed the empty cabinet '.$cabinet->name);

        return redirect()->route('files.index')->with('success', $cabinet->name.' is removed.');
    }

    public function storeFolder(Request $request, OfficeCabinet $cabinet): RedirectResponse
    {
        abort_unless($cabinet->opensFor($request->user()), 404);
        abort_if($cabinet->isClosedNow(), 423, 'Write the code number of this cabinet first.');
        $name = $this->folderName($request, $cabinet);
        $folder = $cabinet->folders()->create(['institution_id' => $cabinet->institution_id, 'name' => $name]);

        return redirect()->route('files.cabinet', [$cabinet, 'folder' => $folder->id])->with('success', 'The folder is ready.');
    }

    public function updateFolder(Request $request, OfficeFolder $folder): RedirectResponse
    {
        $folder->update(['name' => $this->folderName($request, $folder->cabinet, $folder)]);

        return back()->with('success', 'The folder has a new name.');
    }

    /** Its files stay in the cabinet, without a folder. */
    public function destroyFolder(OfficeFolder $folder): RedirectResponse
    {
        $folder->delete();
        AuditLog::record('DELETE', $folder, $folder->name, "Removed the folder {$folder->name}; its files stay in the cabinet");

        return redirect()->route('files.cabinet', $folder->office_cabinet_id)->with('success', 'The folder is removed. Its files stay in the cabinet.');
    }

    /** @return array<string, mixed> */
    private function values(Request $request, ?OfficeCabinet $of = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Tenant::unique('office_cabinets', 'name')->ignore($of?->id)], 'about' => ['nullable', 'string', 'max:200'],
            'icon' => ['required', Rule::in(OfficeCabinet::ICONS)], 'open' => ['required', Rule::in(['all', 'some'])], 'roles' => ['nullable', 'array'],
            'departments' => ['nullable', 'array'], 'departments.*' => ['integer', Tenant::exists('departments')],
            'roles.*' => ['string', Rule::in(Role::visibleTo(Tenant::currentId())->pluck('code')->all())],
        ], ['name.unique' => 'There is a cabinet with this name already.']);

        // A director always opens it, so a cabinet for nobody else says just that.
        $isForAll = $data['open'] === 'all';

        return [
            'name' => $data['name'], 'about' => $data['about'] ?? null, 'icon' => $data['icon'], 'roles' => $isForAll ? null : array_values(array_unique(['director', ...($data['roles'] ?? [])])),
            'departments' => $isForAll || empty($data['departments']) ? null : array_values(array_unique(array_map('intval', $data['departments']))),
        ];
    }

    private function folderName(Request $request, OfficeCabinet $cabinet, ?OfficeFolder $of = null): string
    {
        return $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('office_folders', 'name')->where('office_cabinet_id', $cabinet->id)->ignore($of?->id)]], ['name.unique' => 'There is a folder with this name already.'])['name'];
    }
}
