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
                        <th scope="col" class="money">{{ __('messages.total') }}</th>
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
                    @if($creditYearRows->isNotEmpty() && $debitYearRows->isNotEmpty())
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
                        @if($yearRows->isNotEmpty())
                            <tr class="category-year-table__kind-break" data-year-kind-break="invoices">
                                <td colspan="{{ $colspan }}"></td>
                            </tr>
                        @endif
                        @include('treasury.partials.expense-category-year-row', [
                            'row' => $invoiceYearRow,
                            'kind' => 'invoices',
                            'months' => $yearMatrix['months'],
                            'showKindBadge' => false,
                        ])
                    @endif
                </tbody>
                @if($yearRows->isNotEmpty())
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
                @endif
            </table>
        </div>
    @endif
</section>
