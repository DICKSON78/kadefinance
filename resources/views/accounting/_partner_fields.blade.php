<div class="grid sm:grid-cols-2 gap-4">
    <div class="sm:col-span-2"><x-field label="Name" name="p_name" required><x-form.input id="p_name" name="name" value="{{ $partner?->name }}" required /></x-field></div>
    <x-field label="Its part of a loan (%)" name="p_share" required hint="0 when it only brings loans and covers losses"><x-form.input type="number" id="p_share" name="share_percent" min="0" max="100" step="0.01" value="{{ $partner ? (float) $partner->share_percent : '' }}" required /></x-field>
    <x-field label="Interest it keeps (%)" name="p_interest" required hint="100 when it gets all the interest on its part"><x-form.input type="number" id="p_interest" name="interest_percent" min="0" max="100" step="0.01" value="{{ $partner ? (float) $partner->interest_percent : 100 }}" required /></x-field>
    <x-field label="Fees it gets (%)" name="p_fees" required hint="Of fees and late charges on its part"><x-form.input type="number" id="p_fees" name="fee_percent" min="0" max="100" step="0.01" value="{{ (float) $partner?->fee_percent }}" required /></x-field>
    <x-field label="Losses it carries for us (%)" name="p_cover" required hint="Of all we lent with it. 0 for none"><x-form.input type="number" id="p_cover" name="cover_pct" min="0" max="100" step="0.01" value="{{ (float) $partner?->cover_pct }}" required /></x-field>
    <x-field label="Claimed when a loan is late by (days)" name="p_cover_days" required><x-form.input type="number" id="p_cover_days" name="cover_days" min="1" max="3650" value="{{ $partner?->cover_days ?? 90 }}" required /></x-field>
    <x-field label="Contact person" name="p_contact"><x-form.input id="p_contact" name="contact_person" value="{{ $partner?->contact_person }}" /></x-field>
    <x-field label="Phone" name="p_phone"><x-form.input type="tel" id="p_phone" name="phone" value="{{ $partner?->phone }}" /></x-field>
    <x-field label="Email" name="p_email"><x-form.input type="email" id="p_email" name="email" value="{{ $partner?->email }}" /></x-field>
    <div class="sm:col-span-2"><x-field label="Notes" name="p_notes"><x-form.textarea id="p_notes" name="notes" rows="2" maxlength="1000">{{ $partner?->notes }}</x-form.textarea></x-field></div>
</div>
