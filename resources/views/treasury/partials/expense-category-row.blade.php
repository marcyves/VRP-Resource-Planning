<li class="category-catalog__item">
    <div class="category-catalog__row">
        <span class="category-catalog__icon" aria-hidden="true">
            <x-rune-icon name="layers" :size="18" />
        </span>
        <span class="category-catalog__name">{{ $category->name }}</span>
        @include('treasury.partials.expense-category-totals', [
            'totals' => $totals,
            'totalsKey' => 'category:'.$category->name,
        ])
        @if($editMode)
            <div class="category-catalog__actions">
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
</li>
