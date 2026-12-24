<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\RecordKeeper;
use App\Support\Records;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Edits and deletes every kind of record listed in App\Support\Records. */
class RecordController extends Controller
{
    public function __construct(private readonly RecordKeeper $keeper) {}

    public function edit(Request $request, string $kind, int $id): View|RedirectResponse
    {
        $record = $this->find($request, $kind, $id);
        $rule = Records::get($kind);
        abort_unless(isset($rule['fields']), 404);

        if ($why = $this->keeper->lockedBecause($kind, $record)) {
            return $this->back($rule, $record)->with('error', $why);
        }

        return view('records.edit', ['kind' => $kind, 'record' => $record, 'rule' => $rule, 'fields' => $rule['fields']($record), 'back' => $rule['back']($record)]);
    }

    public function update(Request $request, string $kind, int $id): RedirectResponse
    {
        $record = $this->find($request, $kind, $id);
        $rule = Records::get($kind);
        abort_unless(isset($rule['fields']), 404);

        $this->keeper->update($kind, $record, $this->input($request, $rule['fields']($record)));

        return $this->back($rule, $record)->with('success', ucfirst($rule['name']).' saved.');
    }

    public function destroy(Request $request, string $kind, int $id): RedirectResponse
    {
        $record = $this->find($request, $kind, $id);
        $rule = Records::get($kind);
        abort_unless(isset($rule['used']), 404);

        $this->keeper->delete($kind, $record);
        $record->exists = false;

        return $this->back($rule, $record)->with('success', ucfirst($rule['name']).' deleted.');
    }

    /** Lists every institution chooses from: business sectors and kinds of collateral. */
    public function lists(): View
    {
        return view('saas.lists', ['lists' => collect(['sector', 'collateral-type'])->mapWithKeys(fn (string $kind) => [$kind => [
            'rule' => Records::get($kind),
            'fields' => Records::get($kind)['fields'](new (Records::get($kind)['model'])),
            'rows' => Records::get($kind)['model']::orderBy('name')->get(),
        ]])]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, ['sector', 'collateral-type'], true), 404);
        $rule = Records::get($kind);
        Gate::authorize($rule['ability']);

        $record = $rule['model']::create($this->input($request, $rule['fields'](new $rule['model'])));
        AuditLog::record('CREATE', $record, $record->code, ucfirst($rule['name']).' added: '.$record->name);

        return redirect()->route('saas.lists')->with('success', $record->name.' added.');
    }

    /** The record, when it is this person's to touch. */
    private function find(Request $request, string $kind, int $id): Model
    {
        abort_unless(Records::exists($kind), 404);
        $rule = Records::get($kind);
        $record = $rule['model']::findOrFail($id);

        if (! ($rule['platform'] ?? false)) {
            $institution = Tenant::institution();
            // Without a chosen institution the platform owner could change the wrong one.
            abort_unless($institution !== null, 403, 'Choose an institution at the top of the page first.');
            abort_unless((int) $record->institution_id === $institution->id, 404);
            abort_if(isset($rule['app']) && ! $institution->appInstalled($rule['app']), 403, 'This app is not installed for your institution.');
        }
        abort_unless($this->keeper->mayTouch($request->user(), $kind, $record), 403);

        return $record;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function input(Request $request, array $fields): array
    {
        $rules = [];
        foreach ($fields as $name => $field) {
            if (($field['type'] ?? null) === 'checkbox') {
                $request->merge([$name => $request->boolean($name)]);
            }
            $rules[$name] = [...$field['rules'], ...(isset($field['options']) ? [Rule::in(array_keys($field['options']))] : [])];
        }

        return $request->validate($rules, [], array_map(fn (array $field) => strtolower($field['label']), $fields));
    }

    /** @param  array<string, mixed>  $rule */
    private function back(array $rule, Model $record): RedirectResponse
    {
        return isset($rule['back']) ? redirect()->to($rule['back']($record)) : back();
    }
}
