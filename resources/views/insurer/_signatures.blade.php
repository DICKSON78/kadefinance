<div class="grid sm:grid-cols-2 gap-10 px-5 sm:px-7 pt-12 pb-8 text-sm">
    @foreach($signers as $signer)<div><div class="border-t border-gray-400 pt-2">{{ $signer }}</div><p class="text-gray-600 mt-1">Name, signature and date</p></div>@endforeach
</div>
