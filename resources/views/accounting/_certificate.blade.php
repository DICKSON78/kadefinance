@php $paper = route('accounting.withheld.certificate', $row); @endphp
<a href="{{ $paper }}" data-look="pdf" data-look-url="{{ $paper }}" data-look-name="Certificate {{ $row->number() }}, {{ $row->payee }}" class="kade-btn kade-btn-outline kade-btn-xs"><i class="ph ph-certificate"></i> Certificate</a>
