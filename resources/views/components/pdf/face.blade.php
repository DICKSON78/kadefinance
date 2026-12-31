@props(['src' => null])
{{-- A photo of passport size, 35 by 45 mm, or the place where one is glued. --}}
<div class="face">@if($src)<img src="{{ $src }}" alt="">@else<p>Passport photo</p>@endif</div>
