@php
    $movementKey = 'category:'.$category->name;
    $rowMovements = $movementsByName->get($category->name, collect());
@endphp
<li class="category-catalog__item" x-data="{ open: false }">
    <div
        class="category-catalog__row category-catalog__row--clickable"
        role="button"
        tabindex="0"
        data-category-toggle="{{ $movementKey }}"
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
        <span class="category-catalog__name">{{ $category->name }}</span>
        @include('treasury.partials.expense-category-kind-badge', ['isCredit' => $category->isCredit()])
        @include('treasury.partials.expense-category-totals', [
            'totals' => $totals,
            'totalsKey' => $movementKey,
        ])
        @if($editMode)
            <div class="category-catalog__actions" @click.stop>
                <form action="{{ route('treasury.expenses.categories.move', $category) }}" method="post">
                    @csrf
                    <input type="hidden" name="direction" value="up" />
                    <button
                        class="icon icon--sort"
                        type="submit"
                        @disabled(! $canMoveUp)
                        aria-label="{{ __('messages.expense_category_move_up') }}"
                    >
                        <x-rune-icon name="arrow-up" :size="16" />
                    </button>
                </form>
                <form action="{{ route('treasury.expenses.categories.move', $category) }}" method="post">
                    @csrf
                    <input type="hidden" name="direction" value="down" />
                    <button
                        class="icon icon--sort icon--sort-down"
                        type="submit"
                        @disabled(! $canMoveDown)
                        aria-label="{{ __('messages.expense_category_move_down') }}"
                    >
                        <x-rune-icon name="arrow-up" :size="16" />
                    </button>
                </form>
                <button
                    type="button"
                    class="icon icon--edit"
                    aria-label="{{ __('messages.expense_category_edit') }}"
                    data-category-dialog-open="category-edit-dialog-{{ $category->id }}"
                >
                    <x-rune-icon name="edit" :size="18" />
                </button>
                <form
                    action="{{ route('treasury.expenses.categories.destroy', $category) }}"
                    method="post"
                    onsubmit="return confirm(@js(__('messages.expense_category_delete_confirm')));"
                >
                    @csrf
                    @method('delete')
                    <x-button-delete :label="__('messages.expense_category_delete')" />
                </form>
            </div>
        @endif
    </div>
    @include('treasury.partials.expense-category-movements', [
        'movementKey' => $movementKey,
        'movements' => $rowMovements,
    ])
</li>
