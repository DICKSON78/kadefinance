{{-- The form to put a file in, in a modal. It opens by itself when something in it was wrong. --}}
<x-modal id="newFile" size="lg" icon="ph-file-plus" title="Put a file in" :subtitle="isset($cabinet) && $cabinet ? $cabinet->name : 'Into one of the cabinets'"><form method="POST" action="{{ route('files.store') }}" enctype="multipart/form-data" class="space-y-4">@csrf
    @include('files._form', ['inCabinet' => $cabinet ?? null, 'inFolder' => $folder ?? null, 'kindNow' => $kindNow ?? null])
    @include('vicoba._foot', ['id' => 'newFile', 'label' => 'Put it in'])</form></x-modal>
@if($errors->any() && old('cabinet_id') && old('title') !== null)<script>document.addEventListener('DOMContentLoaded', () => openModal('newFile'));</script>@endif
