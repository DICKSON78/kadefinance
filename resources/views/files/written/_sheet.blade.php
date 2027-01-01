{{-- The paper itself, as it is read on the screen. --}}
@php [$wide, $high] = \App\Models\OfficePaper::SIZES[$look['size']] ?? [210, 297]; if ($look['orientation'] === 'landscape') { [$wide, $high] = [$high, $wide]; } @endphp
<style>@include('files.written._head_css') @include('files.written._look', ['in' => '.wr-words', 'font' => "'".$look['font']."',sans-serif"])
.wr-paper{--wide:{{ $wide }}mm;--high:{{ $high }}mm;--top:{{ $look['top'] }}mm;--right:{{ $look['right'] }}mm;--bottom:{{ $look['bottom'] }}mm;--left:{{ $look['left'] }}mm}</style>
