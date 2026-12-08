@foreach($orphanTotals as $orphan)
    @php $orphanKey = 'category:'.$orphan['name']; @endphp
    <li class="category-catalog__item category-catalog__item--orphan" x-data="{ open: false }">
        <div
            class="category-catalog__row category-catalog__row--clickable"
            role="button"
            tabindex="0"
            data-category-toggle="{{ $orphanKey }}"
            :aria-expanded="open.toString()"
            @click="open = !open"
            @keydown.enter.prevent="open = !open"
            @keydown.space.prevent="open = !open"
        >
            <span class="category-catalog__disclosure" :class="{ 'is-open': open }" aria-hidden="true">
                <x-rune-icon name="arrow-up" :size="14" />
            </span>
            <span class="category-catalog__icon" aria-hidden="true">
                <x-rune-icon name="layers" :size="18" />
            </span>
            <span class="category-catalog__name">{{ $orphan['name'] }}</span>
            @include('treasury.partials.expense-category-totals', [
                'totals' => $orphan,
                'totalsKey' => $orphanKey,
            ])
            <div class="category-catalog__actions" aria-hidden="true"></div>
        </div>
        @include('treasury.partials.expense-category-movements', [
            'movementKey' => $orphanKey,
            'movements' => $movementsByName->get($orphan['name'], collect()),
        ])
    </li>
@endforeach
@if($uncategorizedTotals['count'] > 0)
    <li class="category-catalog__item category-catalog__item--uncategorized" x-data="{ open: false }">
        <div
            class="category-catalog__row category-catalog__row--clickable"
            role="button"
            tabindex="0"
            data-category-toggle="category:uncategorized"
            :aria-expanded="open.toString()"
            @click="open = !open"
            @keydown.enter.prevent="open = !open"
            @keydown.space.prevent="open = !open"
        >
            <span class="category-catalog__disclosure" :class="{ 'is-open': open }" aria-hidden="true">
                <x-rune-icon name="arrow-up" :size="14" />
            </span>
            <span class="category-catalog__icon" aria-hidden="true">
                <x-rune-icon name="layers" :size="18" />
            </span>
            <span class="category-catalog__name">{{ __('messages.expense_uncategorized') }}</span>
            @include('treasury.partials.expense-category-totals', [
                'totals' => $uncategorizedTotals,
                'totalsKey' => 'category:uncategorized',
            ])
            <div class="category-catalog__actions" aria-hidden="true"></div>
        </div>
        @include('treasury.partials.expense-category-movements', [
            'movementKey' => 'category:uncategorized',
            'movements' => $movementsByName->get('', collect()),
        ])
    </li>
@endif
