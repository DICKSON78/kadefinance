@foreach([400 => 'Regular', 500 => 'Medium', 600 => 'SemiBold', 700 => 'Bold'] as $weight => $file)
@@font-face{font-family:Poppins;font-weight:{{ $weight }};src:url("{{ resource_path('fonts/poppins/Poppins-'.$file.'.ttf') }}") format("truetype")}
@endforeach
@foreach([400 => 'Italic', 700 => 'BoldItalic'] as $weight => $file)
@@font-face{font-family:Poppins;font-style:italic;font-weight:{{ $weight }};src:url("{{ resource_path('fonts/poppins/Poppins-'.$file.'.ttf') }}") format("truetype")}
@endforeach
