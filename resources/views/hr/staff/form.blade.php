@extends('layouts.app')

@section('title', ($employee->exists ? 'Edit '.$employee->full_name : 'Add employee').' - FedhaDesk')

@section('content')
@php
    // [name, label, type, extra attributes or options]; the same list serves adding and editing.
    $sections = [
        ['ph-user', 'Personal details', [
            ['first_name', 'First name', 'text', ['required' => true]], ['middle_name', 'Middle name'], ['last_name', 'Last name'],
            ['gender', 'Gender', 'select', ['Male', 'Female']], ['dob', 'Date of birth', 'date', ['max' => today()->toDateString()]],
            ['marital_status', 'Marital status', 'select', ['Single', 'Married', 'Divorced', 'Widowed', 'Separated']],
            ['nationality', 'Nationality'], ['id_type', 'ID type', 'select', ['NIDA', 'Voter ID', 'Passport', 'Driving licence']], ['id_number', 'ID number'],
            ['phone', 'Phone', 'tel'], ['email', 'Email', 'email'], ['address', 'Permanent address'],
        ]],
        ['ph-first-aid', 'Emergency contact', [['emergency_name', 'Name'], ['emergency_relationship', 'Relationship'], ['emergency_phone', 'Phone', 'tel']]],
        ['ph-briefcase', 'Employment', [
            ['emp_no', 'Employee number', 'text', ['placeholder' => 'Given automatically when blank']], ['designation', 'Position'], ['department', 'Department', 'text', ['list' => 'departments']],
            ['branch_id', 'Branch', 'select', $branches->pluck('name', 'id')->all()],
            ['employment_type', 'Contract type', 'select', ['Permanent', 'Fixed term', 'Specific task', 'Probation', 'Casual', 'Intern']],
            ['joining_date', 'Start date', 'date'], ['probation_ends_on', 'Probation ends', 'date'], ['contract_ends_on', 'Contract ends', 'date'],
            ['place_of_recruitment', 'Place of recruitment'], ['weekly_hours', 'Hours a week', 'number', ['min' => 1, 'max' => 45, 'step' => '0.5']],
            ['user_id', 'System login', 'select', $users->pluck('name', 'id')->all()],
        ]],
        ['ph-money', 'Pay', [
            ...($employee->exists ? [] : [
                ['basic_salary', 'Basic salary (TZS a month)', 'number', ['min' => 0, 'step' => '0.01']], ['pay_method', 'Salary is paid by', 'select', \App\Support\MoneyPlaces::METHODS],
                ['bank_name', 'Bank', 'select', array_values(\App\Support\MoneyPlaces::of('Bank'))], ['bank_branch', 'Bank branch'], ['bank_account_no', 'Account number'],
                ['phone_network', 'Mobile money network', 'select', \App\Support\MoneyPlaces::networks()], ['phone_money_no', 'Mobile money number', 'tel'],
            ]),
            ['nssf_no', 'NSSF or pension number'], ['tin', 'TIN'],
            ['is_resident', 'Lives in Tanzania', 'select', [1 => 'Yes', 0 => 'No, taxed 15% on all pay']], ['is_secondary', 'This is a second job', 'select', [0 => 'No', 1 => 'Yes, taxed 30% on all pay']],
            ['work_days', 'Working week', 'select', [5 => 'Five days', 6 => 'Six days']],
        ]],
    ];
@endphp
<x-page-head :title="$employee->exists ? 'Edit '.e($employee->full_name) : 'Add employee'" :backUrl="$employee->exists ? route('hr.staff.show', $employee) : route('hr.staff.index')" />

<form method="POST" action="{{ $employee->exists ? route('hr.staff.update', $employee) : route('hr.staff.store') }}" class="space-y-4">
    @csrf
    @if($employee->exists) @method('PUT') @endif
    @if($hired)<input type="hidden" name="applicant" value="{{ $hired->id }}">@endif
    <datalist id="departments">@foreach($departments as $department)<option value="{{ $department }}">@endforeach</datalist>

    <x-steps save="Save employee" :drafts="! $employee->exists" :filled="$employee->exists">
    @foreach($sections as [$icon, $title, $fields])
        <x-section :icon="$icon" :title="$title">
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($fields as $field)
                    @php
                        [$name, $label] = $field;
                        $type = $field[2] ?? 'text';
                        $extra = $field[3] ?? [];
                        $value = old($name, $type === 'date' ? $employee->$name?->toDateString() : (is_bool($employee->$name) ? (int) $employee->$name : $employee->$name));
                    @endphp
                    <x-field :label="$label" :name="$name" :required="$type !== 'select' && ($extra['required'] ?? false)" :error="$errors->first($name)">
                        @if($type === 'select')
                            @php
                                $options = array_is_list($extra) ? array_combine($extra, $extra) : $extra;
                                if (filled($value) && ! isset($options[$value])) { $options[$value] = $value; }
                            @endphp
                            <x-form.select :id="$name" :name="$name"><option value="">Choose</option>@foreach($options as $key => $text)<option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $text }}</option>@endforeach</x-form.select>
                        @else
                            <x-form.input :type="$type" :id="$name" :name="$name" :value="$value" :attributes="new \Illuminate\View\ComponentAttributeBag($extra)" />
                        @endif
                    </x-field>
                @endforeach
                @if($title === 'Employment')
                    <div class="sm:col-span-2 lg:col-span-3"><x-field label="Job description" name="job_description" :error="$errors->first('job_description')"><x-form.textarea id="job_description" name="job_description" rows="3">{{ old('job_description', $employee->job_description) }}</x-form.textarea></x-field></div>
                @endif
            </div>
            @if($title === 'Employment')<p class="form-help mt-3">With a system login the employee can ask for leave, clock in and open payslips without coming to the office.</p>@endif
            @if($title === 'Pay')<p class="form-help mt-3">{{ $employee->exists ? 'The salary and where it is paid are changed on the staff file under Pay, and another person agrees.' : 'Leave the working week empty to follow the one of the institution.' }}</p>@endif
        </x-section>
    @endforeach

    </x-steps>
</form>
@endsection
