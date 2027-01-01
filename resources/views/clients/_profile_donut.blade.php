{{-- How complete the profile is while it is being written (resources/js/profile.js): $parts from ClientProfile::parts(), $needed for a loan. --}}
<section class="card profile-ring" data-profile="{{ json_encode($parts) }}" data-needed="{{ $needed }}" aria-label="Profile">
    <h2 class="font-semibold">Profile</h2>
    <div class="donut" style="--p:0"><span>0%</span></div>
    <p class="profile-ring-note" aria-live="polite"></p>
    <ul></ul>
</section>
