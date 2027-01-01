{{-- Words that came after the page was opened (resources/js/talk.js). --}}
<ul class="talk"><template x-for="one in list" :key="one.id"><li :class="one.mine && 'is-mine'"><p class="talk-who"><span x-text="one.mine ? 'You' : one.who"></span> <time x-text="one.time"></time></p>
    <div><span class="whitespace-pre-line" x-text="one.body"></span><template x-if="one.file"><a :href="one.file.url" target="_blank" rel="noopener"><i class="ph ph-paperclip"></i> <span x-text="one.file.name"></span></a></template></div></li></template></ul>
<p class="chat-types" x-show="types" x-cloak><span></span><span></span><span></span> Writing</p>
<p class="chat-seen" x-show="! types && wasSeen()" x-cloak><i class="ph ph-checks"></i> Seen</p>
