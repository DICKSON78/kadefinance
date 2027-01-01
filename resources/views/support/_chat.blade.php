{{-- The corner from which an office speaks with the platform while it works. $from: the page they came from. --}}
@php $isVisit = auth()->user() instanceof \App\Models\SupportVisitor; @endphp
<div class="chat-corner" x-data="supportTalk(@js(['news' => route('support.chat', absolute: false), 'send' => route('support.chat.send', absolute: false), 'after' => 0, 'isCorner' => true, 'here' => $isHere, 'idle' => (int) config('session.lifetime'), 'page' => $from]))" @keydown.escape.window="isOpen = false">
    <section class="chat-box" x-show="isOpen" x-cloak x-transition.scale.origin.bottom.right role="dialog" aria-label="Chat with FedhaDesk">
        <header><span class="chat-mark"><i class="ph-fill ph-bank"></i></span><span class="min-w-0 flex-1"><b>FedhaDesk Support</b><small :class="here && 'is-here'" x-text="here ? 'We are here now' : 'Away now. Write, and we answer here'"></small></span><button type="button" @click="toggle()" aria-label="Close the chat"><i class="ph ph-caret-down"></i></button></header>
        @if($isVisit)<div class="chat-none"><i class="ph-fill ph-chats-circle"></i><b>The office writes to you here</b><p>You are looking inside, so you answer from your own side.</p><a href="{{ route('saas.support', ['show' => 'chats']) }}" class="kade-btn kade-btn-primary kade-btn-sm">Open the chats</a></div>
        @else<div class="chat-list" x-ref="list" role="log">
            <div class="chat-none" x-show="! list.length"><i class="ph-fill ph-chats-circle"></i><b>Hello {{ Str::before(auth()->user()->name, ' ') }}</b><p>What can we help you with?</p>
                <div>@foreach(['Something shows an error' => 'This shows an error: ', 'How do I do this' => 'How do I ', 'Plan and payment' => 'About our plan: '] as $name => $words)<button type="button" @click="begin(@js($words))">{{ $name }}</button>@endforeach</div></div>
            @include('support._said')
            <p class="chat-note" x-show="isClosed">This chat was closed. Write, and it opens again.</p></div>
        <form @submit.prevent="send()"><p class="chat-wrong" x-show="problem" x-text="problem" role="alert"></p>
            <p class="chat-file" x-show="file"><i class="ph ph-paperclip"></i> <span class="truncate" x-text="file"></span><button type="button" @click="$refs.file.value = ''; file = ''" aria-label="Take the file off"><i class="ph ph-x"></i></button></p>
            <div><label title="Picture or PDF"><i class="ph ph-paperclip"></i><input type="file" class="sr-only" x-ref="file" accept="image/*,application/pdf" aria-label="Picture or PDF" @change="file = $event.target.files[0]?.name ?? ''"></label>
                <textarea x-ref="words" x-model="words" rows="1" maxlength="4000" placeholder="Write a message" aria-label="Message" @input="typed = Date.now()" @keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); send(); }"></textarea>
                <button type="submit" :disabled="isSending || (! words.trim() && ! file)" aria-label="Send"><i class="ph-fill ph-paper-plane-tilt"></i></button></div>
            <small>Never send a password.</small></form>@endif
    </section>
    <button type="button" class="chat-open" @click="toggle()" :aria-expanded="isOpen" :aria-label="isOpen ? 'Close the chat' : 'Chat with FedhaDesk'" title="Chat with FedhaDesk"><i class="ph-fill" :class="isOpen ? 'ph-caret-down' : 'ph-chats-circle'"></i><span class="chat-here" x-show="here && ! unread"></span><b x-show="unread" x-text="unread" x-cloak></b></button>
</div>
