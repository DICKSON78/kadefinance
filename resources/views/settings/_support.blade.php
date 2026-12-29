@if($support)
    <div class="flex flex-wrap items-center gap-2 mt-6 pt-5 border-t border-gray-100 text-sm">
        <span class="text-gray-600 mr-1">Our support</span>
        @if($support['phone'] ?? null)<a class="kade-chip" href="tel:{{ preg_replace('/[^\d+]/', '', $support['phone']) }}"><i class="ph ph-phone"></i> {{ $support['phone'] }}</a>@endif
        @if($support['whatsapp'] ?? null)<a class="kade-chip" href="https://wa.me/{{ preg_replace('/^0/', '255', preg_replace('/\D/', '', $support['whatsapp'])) }}" target="_blank" rel="noopener"><i class="ph ph-whatsapp-logo"></i> WhatsApp</a>@endif
        @if($support['email'] ?? null)<a class="kade-chip" href="mailto:{{ $support['email'] }}"><i class="ph ph-envelope-simple"></i> {{ $support['email'] }}</a>@endif
    </div>
@endif
