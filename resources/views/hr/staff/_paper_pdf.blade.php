{{-- A paper about one employee: $title, $words above, $rows of label => text or HTML already made safe, and who signs. --}}
<x-pdf.page :title="$title" :number="$employee->emp_no" :institution="$institution" :meta="['Employee' => $employee->full_name, 'Date' => now()->format('d M Y')]">
@if($words ?? null)<p class="txt" style="margin-bottom:4mm">{{ $words }}</p>@endif
<table class="itm"><tbody>@foreach($rows as $label => $value)<tr><th style="width:34%">{{ $label }}</th><td>{!! filled($value) ? $value : '—' !!}</td></tr>@endforeach</tbody></table>
<x-pdf.signs :people="$people" :stamp="\App\Services\Stamp::onPaper($institution)" />
</x-pdf.page>
