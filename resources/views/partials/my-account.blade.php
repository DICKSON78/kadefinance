{{-- Windows to change my own picture and details; opened from the banner of the person who is signed in. --}}
@php $me = auth()->user(); $isBack = old('_modal') === 'myDetails'; @endphp
<x-modal id="myPhoto" icon="ph-camera" title="Your picture" subtitle="Colleagues see it beside your name">
    <form method="POST" action="{{ route('users.photo.store') }}" enctype="multipart/form-data">@csrf
        <input type="hidden" name="_modal" value="myPhoto">
        <x-photo-field name="photo" label="Picture" :url="$me->photoUrl()" class="pb-5" />
        <div class="form-bar">
            @if($me->photoUrl())<button type="submit" form="myPhotoGone" class="kade-btn kade-btn-danger"><i class="ph ph-trash"></i> Take it away</button>@else<span></span>@endif
            <div class="flex gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('myPhoto')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save picture</button></div>
        </div>
    </form>
    @if($me->photoUrl())<form id="myPhotoGone" method="POST" action="{{ route('users.photo.destroy') }}" data-confirm="Remove your picture?">@csrf @method('DELETE')</form>@endif
</x-modal>
<x-modal id="myDetails" icon="ph-user-gear" title="Your details" subtitle="Your role and branch are set by the office" size="lg">
    <form method="POST" action="{{ route('users.details') }}" x-data="{ email: @js($isBack ? old('email') : $me->email) }">@csrf @method('PUT')
        <input type="hidden" name="_modal" value="myDetails">
        <div class="grid sm:grid-cols-2 gap-4 pb-5">
            <div class="sm:col-span-2"><x-field label="Full name" name="my_name" required :error="$isBack ? $errors->first('name') : null"><x-form.input icon="ph-user" type="text" id="my_name" name="name" :value="$isBack ? old('name') : $me->name" required maxlength="255" autocomplete="name" /></x-field></div>
            <x-field label="Phone" name="my_phone" :error="$isBack ? $errors->first('phone') : null"><x-form.input icon="ph-phone" type="tel" id="my_phone" name="phone" :value="$isBack ? old('phone') : $me->phone" maxlength="20" autocomplete="tel" /></x-field>
            <x-field label="Email" name="my_email" required :error="$isBack ? $errors->first('email') : null"><x-form.input icon="ph-envelope-simple" type="email" id="my_email" name="email" x-model="email" required autocomplete="email" /></x-field>
            <div class="sm:col-span-2" x-show="email !== @js($me->email)" x-cloak><x-field label="Your password" name="my_password" :error="$isBack ? $errors->first('current_password') : null"><x-form.input icon="ph-lock" type="password" id="my_password" name="current_password" autocomplete="current-password" ::required="email !== {{ Js::from($me->email) }}" /></x-field><p class="form-help">You sign in with your email, so changing it asks for your password.</p></div>
        </div>
        <div class="form-bar"><span></span><div class="flex gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('myDetails')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save details</button></div></div>
    </form>
</x-modal>
@if($errors->any() && in_array(old('_modal'), ['myPhoto', 'myDetails'], true))<script>document.getElementById({{ Js::from(old('_modal')) }})?.classList.remove('hidden');</script>@endif
