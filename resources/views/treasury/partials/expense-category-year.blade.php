<section
    id="expense-category-year"
    class="category-year-section"
    x-show="view === 'year'"
    x-cloak
    data-category-year-matrix
>
    @if(empty($yearMatrix['rows']))
        <p class="treasury-empty">
            <x-empty-state icon="calendar">{{ __('messages.no_expense_category_catalog') }}</x-empty-state>
        </p>
    @else
        <div class="data-table category-year-table-wrap">
            <table class="category-year-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('messages.category') }}</th>
                        @foreach($yearMatrix['months'] as $month)
                            <th scope="col" class="money" data-year-month-label="{{ $month['number'] }}">{{ $month['label'] }}</th>
                        @endforeach
                        <th scope="col" class="money">{{ __('messages.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($yearMatrix['rows'] as $row)
                        <tr data-year-row="{{ $row['key'] }}">
                            <th scope="row">
                                {{ $row['label'] }}
                                @include('treasury.partials.expense-category-kind-badge', [
                                    'isCredit' => (bool) ($kindByName[$row['name']] ?? false),
                                ])
                            </th>
                            @foreach($yearMatrix['months'] as $month)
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
                            <td class="money" data-year-row-total="{{ $row['key'] }}">
                                @if($row['total'] > 0)
                                    @money($row['total'])
                                @else
                                    @money(0)
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr data-year-month-totals>
                        <th scope="row">{{ __('messages.total') }}</th>
                        @foreach($yearMatrix['months'] as $month)
                            @php $amount = $yearMatrix['month_totals'][$month['number']] ?? 0.0; @endphp
                            <td
                                class="money"
                                data-year-month-total="{{ $month['number'] }}"
                                data-amount="{{ number_format((float) $amount, 2, '.', '') }}"
                            >
                                @money($amount)
                            </td>
                        @endforeach
                        <td class="money" data-year-grand-total>
                            @money($yearMatrix['grand_total'])
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</section>
