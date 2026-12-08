@php
    $parts = \App\Models\ExpenseCategory::partitionByKind($categories);
    $includeUnfiledExtras = (bool) ($includeUnfiledExtras ?? false);
    $hasExtras = $includeUnfiledExtras && ($orphanTotals->isNotEmpty() || $uncategorizedTotals['count'] > 0);
@endphp
@foreach($parts['debit'] as $category)
    @include('treasury.partials.expense-category-row', [
        'category' => $category,
        'canMoveUp' => ! $loop->first,
        'canMoveDown' => ! $loop->last,
        'editMode' => $editMode,
        'totals' => $totalsByName->get($category->name),
    ])
@endforeach
@if($includeUnfiledExtras)
    @include('treasury.partials.expense-category-unfiled-extras')
@endif
@if($parts['credit']->isNotEmpty() && ($parts['debit']->isNotEmpty() || $hasExtras))
    <li class="category-catalog__kind-break" data-category-kind-group="credit" role="presentation"></li>
@endif
@foreach($parts['credit'] as $category)
    @include('treasury.partials.expense-category-row', [
        'category' => $category,
        'canMoveUp' => ! $loop->first,
        'canMoveDown' => ! $loop->last,
        'editMode' => $editMode,
        'totals' => $totalsByName->get($category->name),
    ])
@endforeach
