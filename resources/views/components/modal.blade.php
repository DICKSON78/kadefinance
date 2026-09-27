@props(['id', 'title', 'icon' => null, 'subtitle' => null, 'size' => 'md', 'footer' => null])

<div id="{{ $id }}" class="modal-overlay hidden" role="dialog" aria-modal="true">
    <div class="modal-content {{ $size === 'lg' ? 'modal-content-lg' : ($size === 'xl' ? 'modal-content-xl' : '') }}">
        <div class="modal-content-header">
            <div class="flex items-center gap-3 min-w-0">
                @if($icon)
                    <div class="section-icon"><i class="fas {{ $icon }}"></i></div>
                @endif
                <div class="min-w-0">
                    <h3 class="truncate">{{ $title }}</h3>
                    @if($subtitle)
                        <p class="truncate">{{ $subtitle }}</p>
                    @endif
                </div>
            </div>
            <button type="button" class="modal-close" onclick="closeModal('{{ $id }}')" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">{{ $slot }}</div>
        @if($footer)
            <div class="modal-footer">{{ $footer }}</div>
        @endif
    </div>
</div>