@extends('layouts.app')

@section('title', 'Add Payroll Employee - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="ph ph-user-plus"></i></div>
        <div>
            <h1>Add Payroll Employee</h1>
            <p class="subtitle"></p>
        </div>
    </div>
</div>

<form method="POST" action="{{ route('payroll.employees.store') }}" class="card max-w-3xl">
    @csrf
    <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Employee Details</h3></div>
    <div class="card-body grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="form-label">Employee No *</label>
            <x-form.input type="text" name="emp_no" value="{{ old('emp_no') }}" required placeholder="e.g. EMP-001"/>
        </div>
        <div>
            <label class="form-label">Linked User (optional)</label>
            <x-form.select name="user_id">
                <option value="">— None —</option>
                @foreach($users as $user)
                <option value="{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div>
            <label class="form-label">First Name *</label>
            <x-form.input type="text" name="first_name" value="{{ old('first_name') }}" required/>
        </div>
        <div>
            <label class="form-label">Last Name</label>
            <x-form.input type="text" name="last_name" value="{{ old('last_name') }}"/>
        </div>
        <div>
            <label class="form-label">Gender</label>
            <x-form.select name="gender">
                <option value="">— Select —</option>
                <option value="Male" @selected(old('gender')==='Male')>Male</option>
                <option value="Female" @selected(old('gender')==='Female')>Female</option>
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Date of Birth</label>
            <x-form.input type="date" name="dob" value="{{ old('dob') }}"/>
        </div>
        <div>
            <label class="form-label">Phone</label>
            <x-form.input type="text" name="phone" value="{{ old('phone') }}"/>
        </div>
        <div>
            <label class="form-label">Email</label>
            <x-form.input type="email" name="email" value="{{ old('email') }}"/>
        </div>
        <div class="md:col-span-2">
            <label class="form-label">Address</label>
            <x-form.input type="text" name="address" value="{{ old('address') }}"/>
        </div>
        <div>
            <label class="form-label">Designation</label>
            <x-form.input type="text" name="designation" value="{{ old('designation') }}" placeholder="e.g. Loan Officer"/>
        </div>
        <div>
            <label class="form-label">Department</label>
            <x-form.input type="text" name="department" value="{{ old('department') }}"/>
        </div>
        <div>
            <label class="form-label">Employment Type</label>
            <x-form.select name="employment_type">
                <option value="Permanent">Permanent</option>
                <option value="Contract">Contract</option>
                <option value="Probation">Probation</option>
                <option value="Intern">Intern</option>
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Branch</label>
            <x-form.select name="branch_id">
                <option value="">— None —</option>
                @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Joining Date</label>
            <x-form.input type="date" name="joining_date" value="{{ old('joining_date') }}"/>
        </div>
        <div>
            <label class="form-label">Exit Date</label>
            <x-form.input type="date" name="exit_date" value="{{ old('exit_date') }}"/>
        </div>
        <div>
            <label class="form-label">Bank Name</label>
            <x-form.input type="text" name="bank_name" value="{{ old('bank_name') }}"/>
        </div>
        <div>
            <label class="form-label">Bank Account No</label>
            <x-form.input type="text" name="bank_account_no" value="{{ old('bank_account_no') }}"/>
        </div>
        <div>
            <label class="form-label">Basic Salary (TZS) *</label>
            <x-form.input type="number" step="0.01" min="0" name="basic_salary" value="{{ old('basic_salary') }}" required/>
        </div>
    </div>
    <div class="card-footer flex items-center justify-end gap-2">
        <a href="{{ route('payroll.employees') }}" class="kade-btn kade-btn-outline">Cancel</a>
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Employee</button>
    </div>
</form>
@endsection