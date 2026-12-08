@php
    $movementKey = $movementKey ?? '';
    $movements = $movements ?? collect();
@endphp
<div
    class="category-catalog__movements"
    x-show="open"
    x-cloak
    data-category-movements="{{ $movementKey }}"
>
    @if($movements->isEmpty())
        <p class="category-catalog__empty">{{ __('messages.expense_category_no_movements') }}</p>
    @else
        <table class="category-catalog__movement-table">
            <thead>
                <tr>
                    <th>{{ __('messages.date') }}</th>
                    <th>{{ __('messages.description') }}</th>
                    <th>{{ __('messages.expense_category_movement_source') }}</th>
                    <th class="money">{{ __('messages.amount_ttc') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($movements as $movement)
                    <tr
                        data-category-movement
                        data-source="{{ $movement['source'] }}"
                        data-date="{{ $movement['date'] }}"
                        data-amount="{{ number_format((float) $movement['amount_ttc'], 2, '.', '') }}"
                    >
                        <td class="date">{{ $movement['date_label'] }}</td>
                        <td>{{ $movement['label'] }}</td>
                        <td>{{ $movement['source_label'] }}</td>
                        <td class="money">@money($movement['amount_ttc'])</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
