@props(['title', 'items'])

<section class="card terms-card">
    <h2>{{ $title }}</h2>
    <dl>
        @foreach($items as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
</section>
