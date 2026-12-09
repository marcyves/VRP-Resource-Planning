@php
    $kind = $kind ?? (! empty($row['is_credit']) ? 'credit' : 'debit');
    $showKindBadge = $showKindBadge ?? ($kind === 'credit');
@endphp
<tr data-year-row="{{ $row['key'] }}" data-year-kind="{{ $kind }}">
    <th scope="row">
        {{ $row['label'] }}
        @if($showKindBadge)
            @include('treasury.partials.expense-category-kind-badge', ['isCredit' => true])
        @endif
    </th>
    @foreach($months as $month)
        @php $amount = $row['months'][$month['number']] ?? 0.0; @endphp
        <td
            class="money"
            data-year-cell="{{ $row['key'] }}:{{ $month['number'] }}"
            data-amount="{{ number_format((float) $amount, 2, '.', '') }}"
        >
            @if($amount > 0)
                @money($amount)
            @endif
        </td>
    @endforeach
    <td class="money category-year-table__total-col" data-year-row-total="{{ $row['key'] }}">
        @if($row['total'] > 0)
            @money($row['total'])
        @else
            @money(0)
        @endif
    </td>
</tr>
