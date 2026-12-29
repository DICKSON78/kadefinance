<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ExtraField;
use App\Models\ExtraForm;
use App\Models\ExtraRow;
use App\Models\InstitutionSetting;
use App\Models\LoanProduct;
use App\Services\ExtraForms;
use App\Support\ClientFields;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Own forms: what they ask, and what was answered. Also which questions the client form asks. */
class ExtraFormController extends Controller
{
    public function __construct(private readonly ExtraForms $forms) {}

    public function index(): View
    {
        return view('admin.fields', [
            'forms' => ExtraForm::with('fields', 'product')->withCount('rows')->orderBy('kind')->orderBy('name')->get(),
            'products' => LoanProduct::orderBy('name')->get(['id', 'name']),
            'rules' => ClientFields::rules(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->data($request);
        $form = DB::transaction(function () use ($data): ExtraForm {
            $form = ExtraForm::create([...collect($data)->except('fields')->all(), 'institution_id' => Tenant::currentId(), 'is_active' => true]);
            $this->writeFields($form, $data['fields']);

            return $form;
        });
        AuditLog::record('CREATE', $form, $form->name, 'Own form added');

        return back()->with('success', 'Saved. The form is now on every '.strtolower(rtrim(ExtraForm::KINDS[$form->kind][0], 's')).'.');
    }

    public function update(Request $request, ExtraForm $form): RedirectResponse
    {
        $data = $this->data($request, $form);
        DB::transaction(function () use ($form, $data, $request): void {
            $form->update([...collect($data)->except(['fields', 'kind'])->all(), 'is_active' => $request->boolean('is_active')]);
            $this->writeFields($form, $data['fields']);
        });
        AuditLog::record('UPDATE', $form, $form->name, 'Own form changed');

        return back()->with('success', 'Saved.');
    }

    public function destroy(ExtraForm $form): RedirectResponse
    {
        if ($form->rows()->exists()) {
            return back()->withErrors(['general' => 'This form was filled in already. Switch it off instead, so the answers are kept.']);
        }
        $form->delete();
        AuditLog::record('DELETE', $form, $form->name, 'Own form removed');

        return back()->with('success', 'Removed.');
    }

    public function clientFields(Request $request): RedirectResponse
    {
        $data = $request->validate(['fields' => ['required', 'array'], 'fields.*' => [Rule::in(array_keys(ClientFields::CHOICES))]]);
        $chosen = array_filter(array_intersect_key($data['fields'], ClientFields::FIELDS), fn (string $choice) => $choice !== 'optional');
        InstitutionSetting::setValue((int) Tenant::currentId(), ClientFields::SETTING, json_encode($chosen, JSON_THROW_ON_ERROR));
        AuditLog::record('UPDATE', Tenant::institution(), Tenant::institution()->code, 'Questions of the client form changed');

        return back()->with('success', 'Saved. The client form follows it.');
    }

    public function fill(Request $request, ExtraForm $form, int $record): RedirectResponse
    {
        $request->user()->can(ExtraForms::ABILITIES[$form->kind]) || abort(403);
        $owner = $this->forms->record($form->kind, $record);
        $data = $request->validate($this->forms->rules($form), attributes: $this->forms->names($form));
        $row = $request->filled('row') ? ExtraRow::where('extra_form_id', $form->id)->where('record_id', $owner->getKey())->findOrFail($request->integer('row')) : null;
        $saved = $this->forms->save($form, $owner, $data['data'] ?? [], $row, $request->user()->id);
        AuditLog::record($row ? 'UPDATE' : 'CREATE', $saved, $form->name, $form->name.' filled in');

        return back()->with('success', $form->name.' saved.');
    }

    public function destroyRow(Request $request, ExtraRow $row): RedirectResponse
    {
        $request->user()->can(ExtraForms::ABILITIES[$row->form->kind]) || abort(403);
        $this->forms->record($row->form->kind, $row->record_id);
        $row->delete();
        AuditLog::record('DELETE', $row, $row->form->name, 'Answers removed: '.json_encode($row->data, JSON_UNESCAPED_UNICODE));

        return back()->with('success', 'Removed.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?ExtraForm $form = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'kind' => [$form ? 'nullable' : 'required', Rule::in(array_keys(ExtraForm::KINDS))],
            'many' => ['nullable', 'boolean'],
            'needed_at' => ['nullable', Rule::in(array_keys(ExtraForm::STEPS))],
            'loan_product_id' => ['nullable', Tenant::exists('loan_products')],
            'fields' => ['required', 'array', 'min:1', 'max:40'],
            'fields.*.id' => ['nullable', 'integer'],
            'fields.*.label' => ['required', 'string', 'max:150'],
            'fields.*.type' => ['required', Rule::in(array_keys(ExtraField::TYPES))],
            'fields.*.choices' => ['nullable', 'required_if:fields.*.type,choice', 'string', 'max:1000'],
            'fields.*.is_required' => ['nullable', 'boolean'],
        ], ['fields.required' => 'Add at least one question.', 'fields.*.choices.required_if' => 'Write the list to choose from.']);
        $kind = $form->kind ?? $data['kind'];
        // Only a loan has steps, and before a loan exists only the client can be asked.
        $step = $data['needed_at'] ?? null;
        if ($step && ! ($kind === 'client' || ($kind === 'loan' && $step !== 'loan.apply'))) {
            $step = null;
        }

        return [...$data, 'many' => (bool) ($data['many'] ?? false), 'needed_at' => $step, 'loan_product_id' => $data['loan_product_id'] ?? null];
    }

    /** @param  list<array<string, mixed>>  $fields */
    private function writeFields(ExtraForm $form, array $fields): void
    {
        $kept = [];
        foreach (array_values($fields) as $position => $field) {
            $values = ['label' => $field['label'], 'type' => $field['type'], 'is_required' => (bool) ($field['is_required'] ?? false), 'position' => $position,
                'choices' => $field['type'] === 'choice' ? array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $field['choices']))))) : null];
            $old = isset($field['id']) ? $form->fields()->find($field['id']) : null;
            $old ? $old->update($values) : $old = $form->fields()->create($values);
            $kept[] = $old->id;
        }
        $form->fields()->whereNotIn('id', $kept)->delete();
    }
}
