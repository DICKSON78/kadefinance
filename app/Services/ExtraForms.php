<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ExtraField;
use App\Models\ExtraForm;
use App\Models\ExtraRow;
use App\Models\Loan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Forms that an institution adds to its own records, and the steps that wait for them. */
class ExtraForms
{
    /** Kind of record => who may fill in its forms. */
    public const ABILITIES = ['client' => 'clients.manage', 'loan' => 'loans.apply', 'savings' => 'savings.transact', 'group' => 'clients.manage', 'center' => 'clients.manage', 'branch' => 'branches.manage'];

    /** @return Collection<int, ExtraForm> The forms of a record, each with what is filled in for it. */
    public function of(string $kind, Model $record): Collection
    {
        return ExtraForm::where('kind', $kind)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('loan_product_id')->when($kind === 'loan', fn ($query) => $query->orWhere('loan_product_id', $record->getAttribute('product_id'))))
            ->with(['fields', 'rows' => fn ($rows) => $rows->where('record_id', $record->getKey())->latest('id')])->orderBy('name')->get()->filter(fn (ExtraForm $form) => $form->fields->isNotEmpty())->values();
    }

    /** The record behind an address, only if the signed-in user may see it. */
    public function record(string $kind, int $id): Model
    {
        return ExtraForm::KINDS[$kind][1]::query()->findOrFail($id);
    }

    /** @return array<string, mixed> Validation rules for the answers of a form. */
    public function rules(ExtraForm $form): array
    {
        return $form->fields->mapWithKeys(fn (ExtraField $field) => ['data.'.$field->key() => [
            $field->is_required && $field->type !== 'yes' ? 'required' : 'nullable',
            ...match ($field->type) {
                'number' => ['numeric'], 'date' => ['date_format:Y-m-d'], 'choice' => [Rule::in($field->choices ?? [])], 'yes' => ['boolean'], 'long' => ['string', 'max:2000'], default => ['string', 'max:255'],
            },
        ]])->all();
    }

    /** @return array<string, string> */
    public function names(ExtraForm $form): array
    {
        return $form->fields->mapWithKeys(fn (ExtraField $field) => ['data.'.$field->key() => $field->label])->all();
    }

    /** @param  array<string, mixed>  $answers */
    public function save(ExtraForm $form, Model $record, array $answers, ?ExtraRow $row, int $userId): ExtraRow
    {
        // A form with one answer is written over, whoever opened it first.
        $row ??= $form->many ? null : ExtraRow::where('extra_form_id', $form->id)->where('record_id', $record->getKey())->first();
        $row ??= new ExtraRow(['institution_id' => $form->institution_id, 'extra_form_id' => $form->id, 'record_id' => $record->getKey(), 'created_by' => $userId]);
        // Answers to questions that were taken away since are kept.
        $row->data = [...($row->data ?? []), ...$form->fields->mapWithKeys(fn (ExtraField $field) => [$field->key() => $field->type === 'yes' ? (bool) ($answers[$field->key()] ?? false) : ($answers[$field->key()] ?? null)])->all()];
        $row->save();

        return $row;
    }

    /** Stops a step until the forms it needs are filled in. */
    public function ensure(string $step, Client $client, ?Loan $loan = null, ?int $productId = null): void
    {
        $missing = ExtraForm::where('needed_at', $step)->where('is_active', true)->whereHas('fields')
            ->where(fn ($query) => $query->whereNull('loan_product_id')->orWhere('loan_product_id', $loan?->product_id ?? $productId))->get()
            ->filter(function (ExtraForm $form) use ($client, $loan): bool {
                $record = match ($form->kind) {
                    'client' => $client->id, 'loan' => $loan?->id, default => null
                };

                return $record !== null && ! ExtraRow::where('extra_form_id', $form->id)->where('record_id', $record)->exists();
            });
        if ($missing->isNotEmpty()) {
            throw new \DomainException('Fill in first: '.$missing->map(fn (ExtraForm $form) => $form->name.($form->kind === 'client' ? ' (on the client)' : ' (on the loan)'))->implode(', ').'.');
        }
    }
}
