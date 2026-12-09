@php
    $kind = $kind ?? 'debit';
    $folderGroups = $folderGroups ?? collect();
    $showUnfiled = (bool) ($showUnfiled ?? false);
    $unfiledCategoriesForKind = $unfiledCategoriesForKind ?? collect();
    $unfiledTotalsForKind = $unfiledTotalsForKind ?? ['count' => 0, 'amount_ht' => 0.0, 'amount_ttc' => 0.0];
    $includeUnfiledExtras = (bool) ($includeUnfiledExtras ?? false);
    $heading = $kind === 'credit'
        ? __('messages.expense_category_block_credit')
        : __('messages.expense_category_block_debit');
@endphp
<section class="category-catalog__kind" data-category-kind-block="{{ $kind }}">
    <h3 class="category-catalog__kind-title">{{ $heading }}</h3>
    <ul class="category-catalog">
        @foreach($folderGroups as $group)
            @include('treasury.partials.expense-category-folder-group', [
                'folder' => $group['folder'],
                'groupCategories' => $group['categories'],
                'totals' => $group['totals'],
                'kind' => $kind,
                'showFolderActions' => $group['show_actions'],
                'includeUnfiledExtras' => false,
                'editMode' => $editMode,
            ])
        @endforeach

        @if($showUnfiled)
            @include('treasury.partials.expense-category-folder-group', [
                'isUnfiled' => true,
                'groupCategories' => $unfiledCategoriesForKind,
                'totals' => $unfiledTotalsForKind,
                'kind' => $kind,
                'showFolderActions' => false,
                'includeUnfiledExtras' => $includeUnfiledExtras,
                'editMode' => $editMode,
            ])
        @endif
    </ul>
</section>
