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

    <section class="page-toolbar">
        <x-year-filter />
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

    <section id="expense-category-catalog" class="category-catalog-section">
        <header class="treasury-section-header">
            <h3>{{ __('messages.expense_category_catalog') }}</h3>
        </header>

        @if($catalogEmpty)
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
                                    ])
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach

                @if($unfiledCategories->isNotEmpty() || $folders->isEmpty())
                    <li class="category-catalog__group">
                        <div class="category-catalog__row category-catalog__row--folder">
                            <span class="category-catalog__icon" aria-hidden="true">
                                <x-rune-icon name="inbox" :size="18" />
                            </span>
                            <span class="category-catalog__name">{{ __('messages.expense_category_folder_none') }}</span>
                            <span class="category-catalog__meta">{{ trans_choice('messages.expense_category_folder_count', $unfiledCategories->count(), ['count' => $unfiledCategories->count()]) }}</span>
                        </div>
                        @if($unfiledCategories->isEmpty())
                            <p class="category-catalog__empty">{{ __('messages.expense_category_folder_empty') }}</p>
                        @else
                            <ul class="category-catalog__children">
                                @foreach($unfiledCategories as $category)
                                    @include('treasury.partials.expense-category-row', [
                                        'category' => $category,
                                        'canMoveUp' => ! $loop->first,
                                        'canMoveDown' => ! $loop->last,
                                        'editMode' => $editMode,
                                    ])
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endif
            </ul>
        @endif
    </section>

    <section id="expense-categories">
        <header class="treasury-section-header">
            <h3>{{ __('messages.expense_category_totals') }}</h3>
            <strong class="treasury-section-header__total">@money($categoryTotalTtc)</strong>
        </header>

        @if($categoryTotals->isEmpty())
            <p class="treasury-empty"><x-empty-state icon="layers">{{ __('messages.no_expense_category') }}</x-empty-state></p>
        @else
            <div class="data-table">
            <table>
                <thead>
                    <tr>
                        <th>{{ __('messages.category') }}</th>
                        <th>{{ __('messages.expense_category_count') }}</th>
                        <th>{{ __('messages.amount_ht') }}</th>
                        <th>{{ __('messages.amount_ttc') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($categoryTotals as $row)
                    <tr>
                        <td>{{ $row['name'] ?? __('messages.expense_uncategorized') }}</td>
                        <td>{{ $row['count'] }}</td>
                        <td class="money">@money($row['amount_ht'])</td>
                        <td class="money">@money($row['amount_ttc'])</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>{{ __('messages.total') }}</th>
                        <th>{{ $categoryTotals->sum('count') }}</th>
                        <th class="money">@money($categoryTotalHt)</th>
                        <th class="money">@money($categoryTotalTtc)</th>
                    </tr>
                </tfoot>
            </table>
            </div>
        @endif
    </section>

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
</x-app-layout>
