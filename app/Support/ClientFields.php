<?php

namespace App\Support;

use App\Models\InstitutionSetting;

/** Which questions about a client an institution asks, and which it must have an answer to. */
class ClientFields
{
    public const SETTING = 'client_fields';

    public const CHOICES = ['optional' => 'May be left empty', 'required' => 'Must be filled in', 'hidden' => 'Not asked'];

    /** Questions that can be changed. A name, a gender and a phone are always asked. */
    public const FIELDS = [
        'middle_name' => 'Middle name', 'date_of_birth' => 'Date of birth', 'occupation' => 'Occupation', 'employer' => 'Employer', 'sector_id' => 'Sector', 'address' => 'Address', 'phone2' => 'Second phone', 'email' => 'Email',
        'id_type' => 'Kind of ID', 'id_number' => 'ID number', 'branch_id' => 'Branch', 'marital_status' => 'Marital status', 'dependents' => 'Dependents', 'monthly_income' => 'Monthly income', 'monthly_expenses' => 'Monthly expenses',
        'estimated_assets' => 'Estimated assets', 'other_loan_details' => 'Other loans', 'check_no' => 'Check number', 'vote_code' => 'Vote code', 'department_code' => 'Department code', 'work_station' => 'Work station',
        'bank_name' => 'Bank', 'bank_account_no' => 'Bank account', 'next_of_kin_name' => 'Next of kin', 'next_of_kin_relationship' => 'Relationship of next of kin', 'next_of_kin_phone' => 'Phone of next of kin',
    ];

    /** @return array<string, string> Field => required or hidden; what is not here may be left empty. */
    public static function rules(): array
    {
        $id = Tenant::currentId();
        $saved = $id ? json_decode((string) InstitutionSetting::getValue($id, self::SETTING, '{}'), true) : [];

        return array_intersect_key(is_array($saved) ? $saved : [], self::FIELDS);
    }

    /**
     * @param  array<string, mixed>  $rules  Validation rules of the client form.
     * @return array<string, mixed>
     */
    public static function apply(array $rules): array
    {
        foreach (self::rules() as $field => $choice) {
            if ($choice === 'required' && isset($rules[$field])) {
                $rules[$field] = ['required', ...array_values(array_diff($rules[$field], ['nullable']))];
            }
        }

        return $rules;
    }
}
