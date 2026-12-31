@extends('layouts.app')
@section('title', $letter->letter_no.' - FedhaDesk')
@section('content')
@php use App\Models\Letter; $user = auth()->user(); $isMine = $user->can('letters.write') && ($letter->created_by === $user->id || $user->can('letters.sign')); @endphp
<style>@include('letters._sheet_css')</style>
<div class="ltr is-three">@include('letters._side')
<div class="ltr-paper"><article class="sheet">@include('letters._sheet')</article></div>
<aside class="ltr-rail">
    <section class="card p-5"><div class="flex items-center justify-between gap-2"><h1 class="font-semibold">{{ $letter->letter_no }}</h1><span class="badge badge-{{ Letter::TONES[$letter->status] }}">{{ $letter->status === Letter::WAITING ? 'To be signed' : $letter->status }}</span></div>
        @if($letter->note)<p class="notice notice-warning mt-3">{{ $letter->note }}</p>@endif
        <div class="ltr-doings">
        @if($letter->isOpen())
            @can('letters.sign')<form method="POST" action="{{ route('letters.sign', $letter) }}">@csrf<input type="hidden" name="seen" value="{{ $letter->fingerprint() }}"><button type="{{ $user->signature_path ? 'submit' : 'button' }}" class="kade-btn kade-btn-primary w-full" @unless($user->signature_path) onclick="openModal('mySignature')" @endunless><i class="ph ph-signature"></i> Sign and stamp</button></form>
                @if($letter->status === Letter::WAITING)<button type="button" class="kade-btn kade-btn-outline w-full" onclick="openModal('sendBack')"><i class="ph ph-arrow-u-up-left"></i> Send back</button>@endif @endcan
            @if($isMine)<a href="{{ route('letters.edit', $letter) }}" class="kade-btn kade-btn-outline w-full"><i class="ph ph-pencil-simple"></i> Edit</a>@endif
        @endif
        @if($letter->isSigned())<button type="button" class="kade-btn kade-btn-primary w-full" onclick="window.print()"><i class="ph ph-printer"></i> Print</button>
            @can('letters.write')@if($letter->email())<form method="POST" action="{{ route('letters.email', $letter) }}" data-confirm="Send this letter to {{ $letter->email() }}?">@csrf<button type="submit" class="kade-btn kade-btn-outline w-full"><i class="ph ph-paper-plane-tilt"></i> Send by email</button></form>@endif @endcan
        @endif
            <button type="button" class="kade-btn kade-btn-outline w-full" data-look="pdf" data-look-url="{{ route('letters.show', $letter) }}" data-look-name="{{ $letter->letter_no }}, {{ $letter->subject }}"><i class="ph ph-eye"></i> Preview</button>
            <a href="{{ route('letters.show', [$letter, 'download' => 1]) }}" data-look="pdf" data-look-url="{{ route('letters.show', $letter) }}" data-look-name="{{ $letter->letter_no }}, {{ $letter->subject }}" class="kade-btn kade-btn-outline w-full"><i class="ph ph-file-pdf"></i> PDF</a>
        @if($letter->isSigned())@can('letters.sign')<button type="button" class="kade-btn kade-btn-outline w-full" onclick="openModal('cancelLetter')"><i class="ph ph-prohibit"></i> Cancel letter</button>@endcan
        @elseif($letter->isOpen() && $isMine)<form method="POST" action="{{ route('letters.destroy', $letter) }}" data-confirm="Delete this draft?">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-outline w-full"><i class="ph ph-trash"></i> Delete draft</button></form>@endif</div></section>
    <section class="card p-5 text-sm"><h2 class="font-semibold mb-3">Details</h2><dl class="ltr-facts">
        <dt>To</dt><dd>@if($letter->client)<a class="hover:underline" href="{{ route('clients.show', $letter->client) }}">{{ $letter->receiver() }}</a>@else{{ $letter->receiver() }}@endif</dd>
        @if($letter->loan)<dt>Loan</dt><dd><a class="hover:underline" href="{{ route('loans.show', $letter->loan) }}">{{ $letter->loan->loan_no }}</a></dd>@endif
        @if($letter->email())<dt>Email</dt><dd class="break-all">{{ $letter->email() }}</dd>@endif
        <dt>Written by</dt><dd>{{ $letter->author?->name ?? '–' }}</dd><dt>{{ $letter->signed_at ? 'Signed by' : 'To sign' }}</dt><dd>{{ $letter->signer_name ?: $letter->signer?->name ?? '–' }}</dd>
        @if($letter->signed_at)<dt>Signed</dt><dd>{{ $letter->signed_at->format('d M Y H:i') }}</dd>@endif
        @if($letter->emailed_at)<dt>Sent</dt><dd>{{ $letter->emailed_at->format('d M Y H:i') }}</dd>@endif
        @if($letter->check_code)<dt>Code</dt><dd><a class="hover:underline" target="_blank" rel="noopener" href="{{ route('letters.check', ['code' => $letter->check_code]) }}">{{ implode('-', str_split($letter->check_code, 4)) }}</a></dd>@endif</dl></section>
    @if($history->isNotEmpty())<section class="card p-5 text-sm"><h2 class="font-semibold mb-3">History</h2><ul class="space-y-3">@foreach($history as $row)<li>{{ $row->summary }}<p class="text-xs text-gray-600">{{ $row->username }}, {{ $row->created_at->format('d M Y H:i') }}</p></li>@endforeach</ul></section>@endif
</aside></div>
@can('letters.sign')
@foreach(['sendBack' => ['letters.back', 'ph-arrow-u-up-left', 'Send back', 'What must change'], 'cancelLetter' => ['letters.cancel', 'ph-prohibit', 'Cancel letter', 'Why']] as $id => [$route, $icon, $label, $ask])
<x-modal :id="$id" :icon="$icon" :title="$label"><form method="POST" action="{{ route($route, $letter) }}" class="space-y-4">@csrf<x-field :label="$ask" :name="'note_'.$id" required><x-form.textarea :id="'note_'.$id" name="note" rows="3" maxlength="500" required></x-form.textarea></x-field>@include('insurer._buttons', ['modal' => $id, 'label' => $label])</form></x-modal>
@endforeach
@endcan
@endsection
