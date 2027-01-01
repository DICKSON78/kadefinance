<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\JobApplicant;
use Illuminate\Validation\Rule;

/** What is asked about a vacancy and about somebody who wants it, in the form that App\Support\Records reads. */
class HiringRules
{
    /** @return array<string, array<string, mixed>> */
    public static function opening(): array
    {
        return [
            'title' => ['label' => 'Position', 'rules' => ['required', 'string', 'max:120']],
            'department' => ['label' => 'Department', 'rules' => ['nullable', 'string', 'max:120']],
            'branch_id' => ['label' => 'Branch', 'options' => Branch::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['nullable']],
            'places' => ['label' => 'People needed', 'type' => 'number', 'rules' => ['required', 'integer', 'between:1,500']],
            'closes_on' => ['label' => 'Last day to apply', 'type' => 'date', 'rules' => ['nullable', 'date']],
            'description' => ['label' => 'Work and what is asked for', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:5000']],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function applicant(): array
    {
        return [
            'first_name' => ['label' => 'First name', 'rules' => ['required', 'string', 'max:120']],
            'last_name' => ['label' => 'Last name', 'rules' => ['required', 'string', 'max:120']],
            'gender' => ['label' => 'Gender', 'options' => ['Male' => 'Male', 'Female' => 'Female'], 'rules' => ['nullable']],
            'phone' => ['label' => 'Phone', 'rules' => ['nullable', 'string', 'max:60']],
            'email' => ['label' => 'Email', 'rules' => ['nullable', 'email', 'max:120']],
        ];
    }

    /** @return list<string> Stages a person can be put in by hand; hired comes from the staff file. */
    public static function stages(): array
    {
        return array_values(array_diff(array_keys(JobApplicant::STAGES), ['Hired']));
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, list<mixed>>
     */
    public static function rules(array $fields): array
    {
        return array_map(fn (array $field) => [...$field['rules'], ...(isset($field['options']) ? [Rule::in(array_keys($field['options']))] : [])], $fields);
    }
}
