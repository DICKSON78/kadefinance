<option value="">Choose the network</option>
@foreach(\App\Support\MoneyPlaces::networks() as $code => $network)<option value="{{ $code }}">{{ $network }}</option>@endforeach
