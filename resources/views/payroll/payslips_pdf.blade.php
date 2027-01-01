{{-- Payslips of several people in one file. Each is the paper of payslip_pdf; the style and the line at the foot are taken once. --}}
@php
    $inside = fn (string $paper) => Str::before(Str::after($paper, '<body>'), '</body>');
    $foot = Str::betweenFirst($papers[0], '<div class="foot">', '</div>');
@endphp
{!! Str::before($papers[0], '<body>') !!}<body><div class="paper"><img src="{{ $paper }}" alt="" style="width:210mm;height:148mm"></div><div class="foot">{!! $foot !!}</div>
@foreach($papers as $one)<div @unless($loop->last) style="page-break-after:always" @endunless>{!! preg_replace('#<div class="foot">.*?</div>#s', '', $inside($one), 1) !!}</div>
@endforeach
</body></html>
