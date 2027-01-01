@php $tight = count($sheet->columns) > 4; @endphp
<x-pdf.page :title="$sheet->title" :institution="$institution" :size="$orientation === 'landscape' ? 'A4 landscape' : 'A4'" :meta="['For' => $sheet->period, 'Money in' => 'TZS'] + $sheet->meta">
    <table class="itm {{ $tight ? 'tight' : '' }}">
        <thead><tr>@if($sheet->hasCodes)<th>Code</th>@endif<th>Account</th>@foreach($sheet->columns as $column)<th class="r">{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach($sheet->rows as $row)
                @if($row['kind'] === 'section')
                    <tr class="sub"><td colspan="{{ count($sheet->columns) + ($sheet->hasCodes ? 2 : 1) }}">{{ $row['label'] }}</td></tr>
                @else
                    <tr>
                        @if($sheet->hasCodes)<td>{{ $row['code'] }}</td>@endif
                        <td>@if($row['kind'] === 'line'){{ $row['label'] }}@else<b>{{ $row['label'] }}</b>@endif</td>
                        @foreach($row['values'] as $value)<td class="r">@if($row['kind'] === 'line'){{ \App\Support\Sheet::figure($value) }}@else<b>{{ \App\Support\Sheet::figure($value) }}</b>@endif</td>@endforeach
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
    @if($sheet->note)<p class="quiet">{{ $sheet->note }}</p>@endif
    <x-pdf.signs :people="[['Prepared by', 'Name, signature and date'], ['Chief executive', 'Name, signature and date'], ['Director', 'Name, signature and date']]" />
</x-pdf.page>
