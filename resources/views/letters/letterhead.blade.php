@extends('layouts.app')
@section('title', 'Letterhead and stamp - FedhaDesk')
@section('content')
@php $kind = old('kind', ! $head['uses_stamp'] ? 'none' : ($head['stamp'] ? 'own' : 'drawn')); $logo = \App\Support\Pictures::data($head['logo']); @endphp
<style>@include('letters._sheet_css')</style>
<div class="ltr is-three">@include('letters._side')
<div class="ltr-paper"><div class="sheet" aria-label="How a letter looks">@include('letters._sheet', ['letter' => $sample])</div></div>
<aside class="ltr-rail"><form method="POST" action="{{ route('letters.letterhead.save') }}" enctype="multipart/form-data" class="card p-5 space-y-4" x-data="{ kind: @js($kind) }">@csrf<h1 class="font-semibold">Letterhead and stamp</h1>
    <x-field label="Logo" name="logo"><input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="kade-input"></x-field>
    @if($logo)<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="no_logo" value="1"> Take the logo out</label>@endif
    <x-field label="Motto" name="motto"><x-form.input id="motto" name="motto" maxlength="160" :value="old('motto', $head['motto'])" /></x-field>
    <x-field label="Address" name="address"><x-form.textarea id="address" name="address" rows="2" maxlength="300" :placeholder="$institution->address">{{ old('address', $head['address']) }}</x-form.textarea></x-field>
    <x-field label="Phone, email and website" name="contacts"><x-form.textarea id="contacts" name="contacts" rows="3" maxlength="300">{{ old('contacts', $head['contacts']) }}</x-form.textarea></x-field>
    <x-field label="Line at the bottom" name="footer"><x-form.input id="footer" name="footer" maxlength="300" :value="old('footer', $head['footer'])" placeholder="Licence number, TIN" /></x-field>
    <fieldset class="space-y-2 text-sm"><legend class="form-label">Stamp</legend>@foreach(['drawn' => 'Made from your name, on letters only', 'own' => 'A picture of your own stamp', 'none' => 'No stamp'] as $value => $label)<label class="flex items-center gap-3"><input type="radio" name="kind" value="{{ $value }}" x-model="kind"> {{ $label }}</label>@endforeach</fieldset>
    <p class="text-sm text-gray-600" x-show="kind !== 'own'">Loans need the picture of your own stamp. Without it none is approved or paid out.</p>
    <div x-show="kind === 'own'"><x-field label="Picture of the stamp, on white paper" name="stamp"><input id="stamp" type="file" name="stamp" accept="image/png,image/jpeg,image/webp" class="kade-input"></x-field></div>
    <div x-show="kind === 'drawn'"><x-field label="Ink" name="ink"><select id="ink" name="ink" class="kade-input">@foreach(\App\Services\Stamp::INKS as $value => $label)<option value="{{ $value }}" @selected(old('ink', $head['ink']) === $value)>{{ $label }}</option>@endforeach</select></x-field></div>
    <button type="submit" class="kade-btn kade-btn-primary w-full">Save</button></form></aside></div>
@endsection
