<x-app-layout>
    <x-slot name="header">
        <h2>{{ __('messages.expense_category_totals') }} @if($current_year !== 'all'){{ $year }}@endif</h2>
    </x-slot>

    <x-expense-module-tabs active="categories" />

    <section class="page-toolbar">
        <x-year-filter />
        @if(Auth::user()->getMode() == "Edit")
            <div class="page-toolbar__actions">
                <a class="btn btn-primary" href="{{ route('treasury.expenses.create') }}">{{ __('messages.expense_create') }}</a>
            </div>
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
</x-app-layout>
