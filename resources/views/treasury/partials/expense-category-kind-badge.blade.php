@php
    $isCredit = (bool) ($isCredit ?? false);
@endphp
@if ($isCredit)
    <span class="category-kind category-kind--credit" data-category-kind="credit">{{ __('messages.credit') }}</span>
@endif
