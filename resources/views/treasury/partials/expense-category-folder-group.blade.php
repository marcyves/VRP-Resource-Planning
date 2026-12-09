@php
    $kind = $kind ?? 'debit';
    $groupCategories = $groupCategories ?? collect();
    $folder = $folder ?? null;
    $isUnfiled = (bool) ($isUnfiled ?? false);
    $showFolderActions = (bool) ($showFolderActions ?? false);
    $includeUnfiledExtras = (bool) ($includeUnfiledExtras ?? false);
    $folderName = $isUnfiled ? __('messages.expense_category_folder_none') : $folder->name;
    $folderKey = $isUnfiled ? 'unfiled' : (string) $folder->id;
    $visibleCount = $groupCategories->count() + ($includeUnfiledExtras ? $orphanTotals->count() : 0);
    $folderIndex = $isUnfiled || ! $folder
        ? null
        : $folders->values()->search(fn ($candidate) => $candidate->id === $folder->id);
    $canMoveUp = is_int($folderIndex) && $folderIndex > 0;
    $canMoveDown = is_int($folderIndex) && $folderIndex < $folders->count() - 1;
@endphp
<li class="category-catalog__group" data-catalog-folder="{{ $folderKey }}" data-catalog-kind="{{ $kind }}">
    <div class="category-catalog__row category-catalog__row--folder">
        <span class="category-catalog__icon" aria-hidden="true">
            <x-rune-icon :name="$isUnfiled ? 'inbox' : 'folder'" :size="18" />
        </span>
        <span class="category-catalog__name">{{ $folderName }}</span>
        <span class="category-catalog__meta">{{ trans_choice('messages.expense_category_folder_count', $visibleCount, ['count' => $visibleCount]) }}</span>
        @include('treasury.partials.expense-category-totals', [
            'totals' => $totals,
            'totalsKey' => 'folder:'.($isUnfiled ? 'unfiled' : $folderName).':'.$kind,
        ])
        @if($editMode && $showFolderActions && $folder)
            <div class="category-catalog__actions">
                <form action="{{ route('treasury.category-folders.move', $folder) }}" method="post">
                    @csrf
                    <input type="hidden" name="direction" value="up" />
                    <button
                        class="icon icon--sort"
                        type="submit"
                        @disabled(! $canMoveUp)
                        aria-label="{{ __('messages.expense_category_folder_move_up') }}"
                    >
                        <x-rune-icon name="arrow-up" :size="16" />
                    </button>
                </form>
                <form action="{{ route('treasury.category-folders.move', $folder) }}" method="post">
                    @csrf
                    <input type="hidden" name="direction" value="down" />
                    <button
                        class="icon icon--sort icon--sort-down"
                        type="submit"
                        @disabled(! $canMoveDown)
                        aria-label="{{ __('messages.expense_category_folder_move_down') }}"
                    >
                        <x-rune-icon name="arrow-up" :size="16" />
                    </button>
                </form>
                <button
                    type="button"
                    class="icon icon--edit"
                    aria-label="{{ __('messages.expense_category_folder_edit') }}"
                    data-category-dialog-open="folder-edit-dialog-{{ $folder->id }}"
                >
                    <x-rune-icon name="edit" :size="18" />
                </button>
                <form
                    action="{{ route('treasury.category-folders.destroy', $folder) }}"
                    method="post"
                    onsubmit="return confirm(@js(__('messages.expense_category_folder_delete_confirm')));"
                >
                    @csrf
                    @method('delete')
                    <x-button-delete :label="__('messages.expense_category_folder_delete')" />
                </form>
            </div>
        @else
            <div class="category-catalog__actions" aria-hidden="true"></div>
        @endif
    </div>
    @if($groupCategories->isEmpty() && ! $includeUnfiledExtras)
        <p class="category-catalog__empty">{{ __('messages.expense_category_folder_empty') }}</p>
    @elseif($groupCategories->isEmpty() && $includeUnfiledExtras && $orphanTotals->isEmpty() && $uncategorizedTotals['count'] === 0)
        <p class="category-catalog__empty">{{ __('messages.expense_category_folder_empty') }}</p>
    @else
        <ul class="category-catalog__children">
            @include('treasury.partials.expense-category-kind-lists', [
                'categories' => $groupCategories,
                'editMode' => $editMode,
                'includeUnfiledExtras' => $includeUnfiledExtras,
            ])
        </ul>
    @endif
</li>
