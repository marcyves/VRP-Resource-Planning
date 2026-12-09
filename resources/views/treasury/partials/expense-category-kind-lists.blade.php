@php
    $includeUnfiledExtras = (bool) ($includeUnfiledExtras ?? false);
@endphp
@foreach($categories as $category)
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
