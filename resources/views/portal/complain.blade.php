@extends('portal.layout')
@section('title', __('Complaints'))
@section('content')
@php $sw = app()->getLocale() === 'sw'; @endphp
<h1 class="text-2xl font-semibold mb-1">{{ __('Complaints') }}</h1><p class="text-gray-600 mb-5">{{ __('It is free. You get a number at once, and a written answer.') }}</p>
<section class="card p-5 mb-6"><form method="POST" action="{{ route('portal.complain.send', $institution->code) }}" class="space-y-4">@csrf
    <x-field :label="__('About')" name="category" required><x-form.select id="category" name="category" required>@foreach(\App\Models\Complaint::LENDER_TIMES as $about => $hours)<option value="{{ $about }}" @selected(old('category') === $about)>{{ __($about) }}</option>@endforeach</x-form.select></x-field>
    <x-field :label="__('Amount (TZS), if it is about money')" name="amount" :error="$errors->first('amount')"><x-form.input type="number" inputmode="numeric" min="0" id="amount" name="amount" value="{{ old('amount') }}" /></x-field>
    <x-field :label="__('What happened')" name="description" required :error="$errors->first('description')"><x-form.textarea id="description" name="description" rows="5" maxlength="3000" required>{{ old('description') }}</x-form.textarea></x-field>
    <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3">{{ __('Send') }}</button></form></section>
@if($complaints->isNotEmpty())<h2 class="font-semibold mb-3">{{ __('Those you sent') }}</h2><div class="space-y-3">@foreach($complaints as $one)<div class="card p-4"><div class="flex justify-between items-start gap-3"><div><p class="font-semibold">{{ $one->number }}</p><p class="text-sm text-gray-600">{{ __($one->category ?: 'Other') }}, {{ $one->received_at->format('d/m/Y') }}</p></div><span class="badge badge-{{ $one->isOpen() ? 'amber' : 'green' }} shrink-0">{{ $one->isOpen() ? __('We are looking into it') : __('Answered') }}</span></div>
    <p class="text-sm mt-2 whitespace-pre-line">{{ $one->description }}</p>@if($one->isOpen())<p class="text-sm text-gray-600 mt-2">{{ __('The answer comes by :date', ['date' => $one->answerBy()->format('d/m/Y, H:i')]) }}</p>@else<p class="text-sm mt-2 whitespace-pre-line"><b>{{ __('Answer') }}:</b> {{ $one->response }}</p><p class="text-sm text-gray-600 mt-2">{{ __('Not satisfied? Go to the Bank of Tanzania: the SEMA NA BOT app or complaints@bot.go.tz') }}</p>@endif</div>@endforeach</div>@endif
@endsection
