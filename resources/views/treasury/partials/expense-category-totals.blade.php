@php
    $totals = $totals ?? ['count' => 0, 'amount_ht' => 0.0, 'amount_ttc' => 0.0];
@endphp
<span class="category-catalog__totals" @if(! empty($totalsKey)) data-catalog-totals="{{ $totalsKey }}" @endif>
    <span class="category-catalog__total">
        <span class="category-catalog__total-label">{{ __('messages.amount_ht') }}</span>
        <span class="category-catalog__total-value money">@money($totals['amount_ht'])</span>
    </span>
    <span class="category-catalog__total">
        <span class="category-catalog__total-label">{{ __('messages.amount_ttc') }}</span>
        <span class="category-catalog__total-value money">@money($totals['amount_ttc'])</span>
    </span>
</span>
