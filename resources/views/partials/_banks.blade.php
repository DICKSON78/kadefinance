<option value="">Choose the bank</option>
@foreach(\App\Support\MoneyPlaces::banks() as $kind => $banks)<optgroup label="{{ $kind }}">@foreach($banks as $code => $bank)<option value="{{ $code }}">{{ $bank }}</option>@endforeach</optgroup>@endforeach
