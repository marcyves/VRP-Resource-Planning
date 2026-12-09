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

    <x-treasury-module-tabs active="categories" />

    <div class="category-page" x-data="{ view: 'catalog' }">
    <section class="category-toolbar-box" data-catalog-grand-total>
        <div class="category-toolbar-box__bar">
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
                </div>
            @endif
        </div>
        <div class="category-toolbar-box__totals category-treasury-totals">
            <div class="category-treasury-totals__list">
                <div class="category-treasury-totals__item" data-catalog-total="debit">
                    <span class="category-treasury-totals__label">{{ __('messages.expense_category_total_debit') }}</span>
                    <strong class="treasury-section-header__total">@money($debitTotalTtc)</strong>
                </div>
                <div class="category-treasury-totals__item" data-catalog-total="credit">
                    <span class="category-treasury-totals__label">{{ __('messages.expense_category_total_credit') }}</span>
                    <strong class="treasury-section-header__total">@money($creditTotalTtc)</strong>
                </div>
                <div
                    class="category-treasury-totals__item category-treasury-totals__item--solde @if($treasuryTotalTtc >= 0) is-positive @else is-negative @endif"
                    data-catalog-total="treasury"
                >
                    <span class="category-treasury-totals__label">
                        {{ __('messages.expense_category_total_treasury') }}
                        <span class="category-treasury-totals__hint">{{ __('messages.expense_category_total_treasury_hint') }}</span>
                    </span>
                    <strong class="treasury-section-header__total">@money($treasuryTotalTtc)</strong>
                </div>
            </div>
        </div>
    </section>

    @if($editMode)
        <dialog id="category-add-dialog" class="category-dialog" @if($openCategoryCreate) open @endif>
            <form action="{{ route('treasury.categories.store') }}" method="post" class="profile-modal-form nice-form">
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
            <form action="{{ route('treasury.category-folders.store') }}" method="post" class="profile-modal-form nice-form">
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
                <form action="{{ route('treasury.category-folders.update', $folder) }}" method="post" class="profile-modal-form nice-form">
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

    <section id="expense-category-catalog" class="category-catalog-section" x-show="view === 'catalog'">
        @if($catalogEmpty && $orphanTotals->isEmpty() && $uncategorizedTotals['count'] === 0)
            <p class="treasury-empty">
                <x-empty-state icon="layers">{{ __('messages.no_expense_category_catalog') }}</x-empty-state>
            </p>
        @else
            @if($debitFolderGroups->isNotEmpty() || $showUnfiledDebit)
                @include('treasury.partials.expense-category-kind-block', [
                    'kind' => 'debit',
                    'folderGroups' => $debitFolderGroups,
                    'showUnfiled' => $showUnfiledDebit,
                    'unfiledCategoriesForKind' => $unfiledDebitCategories,
                    'unfiledTotalsForKind' => $unfiledDebitTotals,
                    'includeUnfiledExtras' => true,
                    'editMode' => $editMode,
                ])
            @endif
            @if($creditFolderGroups->isNotEmpty() || $showUnfiledCredit)
                @include('treasury.partials.expense-category-kind-block', [
                    'kind' => 'credit',
                    'folderGroups' => $creditFolderGroups,
                    'showUnfiled' => $showUnfiledCredit,
                    'unfiledCategoriesForKind' => $unfiledCreditCategories,
                    'unfiledTotalsForKind' => $unfiledCreditTotals,
                    'includeUnfiledExtras' => false,
                    'editMode' => $editMode,
                ])
            @endif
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
