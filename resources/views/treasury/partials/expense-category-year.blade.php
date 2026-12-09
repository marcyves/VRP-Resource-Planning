<section
    id="expense-category-year"
    class="category-year-section"
    x-show="view === 'year'"
    x-cloak
    data-category-year-matrix
>
    @php
        $yearRows = collect($yearMatrix['rows'] ?? []);
        $debitYearRows = $yearRows->reject(fn (array $row) => ! empty($row['is_credit']));
        $creditYearRows = $yearRows->filter(fn (array $row) => ! empty($row['is_credit']));
        $colspan = 2 + count($yearMatrix['months']);
        $invoiceYearRow = $invoiceYearRow ?? null;
    @endphp
    @if($yearRows->isEmpty() && empty($invoiceYearRow))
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
                        <th scope="col" class="money category-year-table__total-col">{{ __('messages.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($debitYearRows as $row)
                        @include('treasury.partials.expense-category-year-row', [
                            'row' => $row,
                            'kind' => 'debit',
                            'months' => $yearMatrix['months'],
                        ])
                    @endforeach
                    @if($debitYearRows->isNotEmpty() && ($creditYearRows->isNotEmpty() || $invoiceYearRow))
                        <tr class="category-year-table__kind-break" data-year-kind-break="credit">
                            <td colspan="{{ $colspan }}"></td>
                        </tr>
                    @endif
                    @foreach($creditYearRows as $row)
                        @include('treasury.partials.expense-category-year-row', [
                            'row' => $row,
                            'kind' => 'credit',
                            'months' => $yearMatrix['months'],
                        ])
                    @endforeach
                    @if($invoiceYearRow)
                        @include('treasury.partials.expense-category-year-row', [
                            'row' => $invoiceYearRow,
                            'kind' => 'invoices',
                            'months' => $yearMatrix['months'],
                            'showKindBadge' => false,
                        ])
                    @endif
                    @if($yearRows->isNotEmpty() || $invoiceYearRow)
                        <tr class="category-year-table__totals-gap" data-year-kind-break="totals">
                            <td colspan="{{ $colspan }}"></td>
                        </tr>
                    @endif
                </tbody>
                @if($yearRows->isNotEmpty() || $invoiceYearRow)
                    <tfoot>
                        @foreach([
                            'debit' => [
                                'label' => __('messages.expense_category_total_debit'),
                                'months' => $yearMatrix['debit_month_totals'],
                                'total' => $yearMatrix['debit_total'],
                            ],
                            'credit' => [
                                'label' => __('messages.expense_category_total_credit'),
                                'months' => $yearMatrix['credit_month_totals'],
                                'total' => $yearMatrix['credit_total'],
                            ],
                            'treasury' => [
                                'label' => __('messages.expense_category_total_treasury'),
                                'hint' => __('messages.expense_category_total_treasury_hint'),
                                'months' => $yearMatrix['treasury_month_totals'],
                                'total' => $yearMatrix['treasury_total'],
                            ],
                        ] as $kind => $footer)
                            <tr
                                data-year-kind-totals="{{ $kind }}"
                                data-year-month-totals="{{ $kind }}"
                                @if($kind === 'treasury')
                                    class="category-year-table__treasury @if($footer['total'] >= 0) is-positive @else is-negative @endif"
                                @endif
                            >
                                <th scope="row">
                                    {{ $footer['label'] }}
                                    @if(! empty($footer['hint']))
                                        <span class="category-year-table__hint">{{ $footer['hint'] }}</span>
                                    @endif
                                </th>
                                @foreach($yearMatrix['months'] as $month)
                                    @php $amount = $footer['months'][$month['number']] ?? 0.0; @endphp
                                    <td
                                        class="money @if($kind === 'treasury' && $amount > 0) is-positive @elseif($kind === 'treasury' && $amount < 0) is-negative @endif"
                                        data-year-month-total="{{ $kind }}:{{ $month['number'] }}"
                                        data-amount="{{ number_format((float) $amount, 2, '.', '') }}"
                                    >
                                        @money($amount)
                                    </td>
                                @endforeach
                                <td class="money category-year-table__total-col" data-year-grand-total="{{ $kind }}">
                                    @money($footer['total'])
                                </td>
                            </tr>
                        @endforeach
                    </tfoot>
                @endif
            </table>
        </div>
    @endif
</section>
