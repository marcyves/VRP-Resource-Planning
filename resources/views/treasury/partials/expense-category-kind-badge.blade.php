@php
    $isCredit = (bool) ($isCredit ?? false);
    $kind = $isCredit ? 'credit' : 'debit';
@endphp
<span class="category-kind category-kind--{{ $kind }}" data-category-kind="{{ $kind }}">{{ $isCredit ? __('messages.credit') : __('messages.debit') }}</span>
