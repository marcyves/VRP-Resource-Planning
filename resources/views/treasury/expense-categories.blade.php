@php
    $editMode = Auth::user()->getMode() == 'Edit';
    $openCategoryCreate = $errors->any() && old('category_form') === 'create';
    $openFolderCreate = $errors->any() && old('folder_form') === 'create';
    $openCategoryEditId = $errors->any() ? (int) old('category_edit_id') : 0;
    $openFolderEditId = $errors->any() ? (int) old('folder_edit_id') : 0;
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2>{{ __('messages.expense_categories') }} @if($current_year !== 'all'){{ $year }}@endif</h2>
    </x-slot>

    <x-expense-module-tabs active="categories" />

    <div class="category-page" x-data="{ view: 'catalog' }">
    <section class="page-toolbar">
        <div class="page-toolbar__period">
        <x-year-filter />
        <nav class="category-view-toggle" aria-label="{{ __('messages.expense_category_view') }}">
            <button
                type="button"
                class="category-view-toggle__button"
                data-category-view="catalog"
                :class="{ 'is-active': view === 'catalog' }"
                :aria-pressed="(view === 'catalog').toString()"
                @click="view = 'catalog'"
            >
                <x-rune-icon name="layers" :size="16" />
                {{ __('messages.expense_category_view_list') }}
            </button>
            <button
                type="button"
                class="category-view-toggle__button"
                data-category-view="year"
                :class="{ 'is-active': view === 'year' }"
                :aria-pressed="(view === 'year').toString()"
                @click="view = 'year'"
            >
                <x-rune-icon name="calendar" :size="16" />
                {{ __('messages.expense_category_view_year') }}
            </button>
        </nav>
        </div>
        @if($editMode)
            <div class="page-toolbar__actions">
                <button type="button" class="btn btn-secondary" data-category-dialog-open="folder-add-dialog">
                    <x-rune-icon name="folder" :size="16" />
                    {{ __('messages.expense_category_folder_create') }}
                </button>
                <button type="button" class="btn btn-primary" data-category-dialog-open="category-add-dialog">
                    <x-rune-icon name="add" :size="16" />
                    {{ __('messages.expense_category_create') }}
                </button>
                <a class="btn btn-primary" href="{{ route('treasury.expenses.create') }}">{{ __('messages.expense_create') }}</a>
            </div>
        @endif
    </section>

    @if($editMode)
        <dialog id="category-add-dialog" class="category-dialog" @if($openCategoryCreate) open @endif>
            <form action="{{ route('treasury.expenses.categories.store') }}" method="post" class="profile-modal-form nice-form">
                @csrf
                <input type="hidden" name="category_form" value="create" />
                <h2 class="modal-title">{{ __('messages.expense_category_create') }}</h2>
                <div class="form-group">
                    <x-input-label for="category_name">{{ __('messages.category') }}</x-input-label>
                    <x-text-input id="category_name" name="name" type="text" value="{{ old('name') }}" required maxlength="255" />
                    <x-input-error :messages="$errors->get('name')" />
                </div>
                @include('treasury.partials.expense-category-kind-field')
                <div class="form-group">
                    <x-input-label for="category_folder_id">{{ __('messages.expense_category_folder') }}</x-input-label>
                    <select id="category_folder_id" name="folder_id" class="form-input">
                        <option value="">{{ __('messages.expense_category_folder_none') }}</option>
                        @foreach($folders as $folderOption)
                            <option value="{{ $folderOption->id }}" @selected((string) old('folder_id') === (string) $folderOption->id)>{{ $folderOption->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('folder_id')" />
                </div>
                <div class="form-actions">
                    <x-button-secondary type="button" class="category-dialog__close">{{ __('messages.cancel') }}</x-button-secondary>
                    <x-button-primary>{{ __('messages.save') }}</x-button-primary>
                </div>
            </form>
        </dialog>

        <dialog id="folder-add-dialog" class="category-dialog" @if($openFolderCreate) open @endif>
            <form action="{{ route('treasury.expenses.category-folders.store') }}" method="post" class="profile-modal-form nice-form">
                @csrf
                <input type="hidden" name="folder_form" value="create" />
                <h2 class="modal-title">{{ __('messages.expense_category_folder_create') }}</h2>
                <div class="form-group">
                    <x-input-label for="folder_name">{{ __('messages.expense_category_folder_name') }}</x-input-label>
                    <x-text-input id="folder_name" name="name" type="text" value="{{ old('name') }}" required maxlength="255" />
                    <x-input-error :messages="$errors->get('name')" />
                </div>
                <div class="form-actions">
                    <x-button-secondary type="button" class="category-dialog__close">{{ __('messages.cancel') }}</x-button-secondary>
                    <x-button-primary>{{ __('messages.save') }}</x-button-primary>
                </div>
            </form>
        </dialog>

        @foreach($folders as $folder)
            <dialog id="folder-edit-dialog-{{ $folder->id }}" class="category-dialog" @if($openFolderEditId === $folder->id) open @endif>
                <form action="{{ route('treasury.expenses.category-folders.update', $folder) }}" method="post" class="profile-modal-form nice-form">
                    @csrf
                    @method('put')
                    <input type="hidden" name="folder_edit_id" value="{{ $folder->id }}" />
                    <h2 class="modal-title">{{ __('messages.expense_category_folder_edit') }}</h2>
                    <div class="form-group">
                        <x-input-label :for="'folder_edit_name_'.$folder->id">{{ __('messages.expense_category_folder_name') }}</x-input-label>
                        <x-text-input :id="'folder_edit_name_'.$folder->id" name="name" type="text" value="{{ old('name', $folder->name) }}" required maxlength="255" />
                        <x-input-error :messages="$errors->get('name')" />
                    </div>
                    <div class="form-actions">
                        <x-button-secondary type="button" class="category-dialog__close">{{ __('messages.cancel') }}</x-button-secondary>
                        <x-button-primary>{{ __('messages.save') }}</x-button-primary>
                    </div>
                </form>
            </dialog>
        @endforeach

        @foreach($folders as $folder)
            @foreach($folder->categories as $category)
                @include('treasury.partials.expense-category-edit-dialog', ['category' => $category, 'folders' => $folders, 'open' => $openCategoryEditId === $category->id])
            @endforeach
        @endforeach
        @foreach($unfiledCategories as $category)
            @include('treasury.partials.expense-category-edit-dialog', ['category' => $category, 'folders' => $folders, 'open' => $openCategoryEditId === $category->id])
        @endforeach
    @endif

    <header class="treasury-section-header" data-catalog-grand-total>
        <h3>{{ __('messages.total') }} <strong class="treasury-section-header__total">@money($categoryTotalTtc)</strong></h3>
    </header>

    <section id="expense-category-catalog" class="category-catalog-section" x-show="view === 'catalog'">
        @if($catalogEmpty && $orphanTotals->isEmpty() && $uncategorizedTotals['count'] === 0)
            <p class="treasury-empty">
                <x-empty-state icon="layers">{{ __('messages.no_expense_category_catalog') }}</x-empty-state>
            </p>
        @else
            <ul class="category-catalog">
                @foreach($folders as $folder)
                    <li class="category-catalog__group">
                        <div class="category-catalog__row category-catalog__row--folder">
                            <span class="category-catalog__icon" aria-hidden="true">
                                <x-rune-icon name="folder" :size="18" />
                            </span>
                            <span class="category-catalog__name">{{ $folder->name }}</span>
                            <span class="category-catalog__meta">{{ trans_choice('messages.expense_category_folder_count', $folder->categories->count(), ['count' => $folder->categories->count()]) }}</span>
                            @include('treasury.partials.expense-category-totals', [
                                'totals' => $folderTotals[$folder->id] ?? null,
                                'totalsKey' => 'folder:'.$folder->name,
                            ])
                            @if($editMode)
                                <div class="category-catalog__actions">
                                    <form action="{{ route('treasury.expenses.category-folders.move', $folder) }}" method="post">
                                        @csrf
                                        <input type="hidden" name="direction" value="up" />
                                        <button
                                            class="icon icon--sort"
                                            type="submit"
                                            @disabled($loop->first)
                                            aria-label="{{ __('messages.expense_category_folder_move_up') }}"
                                        >
                                            <x-rune-icon name="arrow-up" :size="16" />
                                        </button>
                                    </form>
                                    <form action="{{ route('treasury.expenses.category-folders.move', $folder) }}" method="post">
                                        @csrf
                                        <input type="hidden" name="direction" value="down" />
                                        <button
                                            class="icon icon--sort icon--sort-down"
                                            type="submit"
                                            @disabled($loop->last)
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
                                        action="{{ route('treasury.expenses.category-folders.destroy', $folder) }}"
                                        method="post"
                                        onsubmit="return confirm(@js(__('messages.expense_category_folder_delete_confirm')));"
                                    >
                                        @csrf
                                        @method('delete')
                                        <x-button-delete :label="__('messages.expense_category_folder_delete')" />
                                    </form>
                                </div>
                            @endif
                        </div>
                        @if($folder->categories->isEmpty())
                            <p class="category-catalog__empty">{{ __('messages.expense_category_folder_empty') }}</p>
                        @else
                            <ul class="category-catalog__children">
                                @foreach($folder->categories as $category)
                                    @include('treasury.partials.expense-category-row', [
                                        'category' => $category,
                                        'canMoveUp' => ! $loop->first,
                                        'canMoveDown' => ! $loop->last,
                                        'editMode' => $editMode,
                                        'totals' => $totalsByName->get($category->name),
                                    ])
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach

                @if($showUnfiledGroup)
                    @php
                        $unfiledVisibleCount = $unfiledCategories->count() + $orphanTotals->count();
                    @endphp
                    <li class="category-catalog__group">
                        <div class="category-catalog__row category-catalog__row--folder">
                            <span class="category-catalog__icon" aria-hidden="true">
                                <x-rune-icon name="inbox" :size="18" />
                            </span>
                            <span class="category-catalog__name">{{ __('messages.expense_category_folder_none') }}</span>
                            <span class="category-catalog__meta">{{ trans_choice('messages.expense_category_folder_count', $unfiledVisibleCount, ['count' => $unfiledVisibleCount]) }}</span>
                            @include('treasury.partials.expense-category-totals', [
                                'totals' => $unfiledTotals,
                                'totalsKey' => 'folder:unfiled',
                            ])
                            <div class="category-catalog__actions" aria-hidden="true"></div>
                        </div>
                        @if($unfiledCategories->isEmpty() && $orphanTotals->isEmpty() && $uncategorizedTotals['count'] === 0)
                            <p class="category-catalog__empty">{{ __('messages.expense_category_folder_empty') }}</p>
                        @else
                            <ul class="category-catalog__children">
                                @foreach($unfiledCategories as $category)
                                    @include('treasury.partials.expense-category-row', [
                                        'category' => $category,
                                        'canMoveUp' => ! $loop->first,
                                        'canMoveDown' => ! $loop->last,
                                        'editMode' => $editMode,
                                        'totals' => $totalsByName->get($category->name),
                                    ])
                                @endforeach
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
                            </ul>
                        @endif
                    </li>
                @endif
            </ul>
        @endif
    </section>

    @include('treasury.partials.expense-category-year')

    @if($editMode)
        <script>
            document.querySelectorAll('[data-category-dialog-open]').forEach((trigger) => {
                trigger.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    const dialog = document.getElementById(trigger.dataset.categoryDialogOpen);
                    dialog?.showModal();
                });
            });

            document.querySelectorAll('.category-dialog').forEach((dialog) => {
                dialog.querySelectorAll('.category-dialog__close').forEach((button) => {
                    button.addEventListener('click', () => dialog.close());
                });
                dialog.addEventListener('click', (event) => {
                    if (event.target === dialog) {
                        dialog.close();
                    }
                });
            });
        </script>
    @endif
    </div>
</x-app-layout>
