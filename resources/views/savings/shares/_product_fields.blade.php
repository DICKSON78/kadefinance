@php $key = $product?->id ?? 'new'; @endphp
<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="Name" :name="'p_name_'.$key" required><x-form.input :id="'p_name_'.$key" name="name" value="{{ $product?->name }}" placeholder="e.g. Member shares" maxlength="100" required /></x-field>
    <x-field label="Shares that can be sold in all" :name="'p_total_'.$key" required><x-form.input type="number" :id="'p_total_'.$key" name="total_shares" min="1" value="{{ $product?->total_shares }}" required /></x-field>
    @unless($product)<x-field label="Price of one share (TZS)" name="p_price" required><x-form.input type="number" id="p_price" name="price" min="1" step="any" required /></x-field>@endunless
    <x-field label="Least a member must have" :name="'p_min_'.$key" required><x-form.input type="number" :id="'p_min_'.$key" name="min_shares" min="1" value="{{ $product?->min_shares ?? 1 }}" required /></x-field>
    <x-field label="Most a member can have" :name="'p_max_'.$key" hint="Empty means no limit"><x-form.input type="number" :id="'p_max_'.$key" name="max_shares" min="1" value="{{ $product?->max_shares }}" /></x-field>
    <x-field label="Days before shares can be given back" :name="'p_lock_'.$key"><x-form.input type="number" :id="'p_lock_'.$key" name="lock_days" min="0" value="{{ $product?->lock_days ?? 0 }}" /></x-field>
    <x-field label="Days before shares earn a dividend" :name="'p_div_'.$key"><x-form.input type="number" :id="'p_div_'.$key" name="dividend_days" min="0" max="366" value="{{ $product?->dividend_days ?? 0 }}" /></x-field>
    <x-field label="Fee when buying (%)" :name="'p_buy_'.$key"><x-form.input type="number" :id="'p_buy_'.$key" name="buy_fee_pct" min="0" max="50" step="any" value="{{ $product?->buy_fee_pct ?? 0 }}" /></x-field>
    <x-field label="Fee when giving back (%)" :name="'p_sell_'.$key"><x-form.input type="number" :id="'p_sell_'.$key" name="sell_fee_pct" min="0" max="50" step="any" value="{{ $product?->sell_fee_pct ?? 0 }}" /></x-field>
</div>
<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="keep_while_loan" value="1" @checked($product?->keep_while_loan ?? true)> Shares stay while the member has a running loan</label>
<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="dividends_for_inactive" value="1" @checked($product?->dividends_for_inactive)> Members who are no longer active also get dividends</label>
