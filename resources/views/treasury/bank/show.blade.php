@php
    $reconcilableLabel = function ($reconciliation) {
        $item = $reconciliation->reconcilable;
        if (! $item) {
            return '—';
        }
        if ($item instanceof \App\Models\Invoice) {
            return __('messages.bank_match_invoice', ['id' => $item->id, 'amount' => number_format($item->amountTtc(), 2, ',', ' ')]);
        }
        if ($item instanceof \App\Models\Expense) {
            return __('messages.bank_match_expense', ['label' => $item->label, 'amount' => number_format((float) $item->amount, 2, ',', ' ')]);
        }
        if ($item instanceof \App\Models\ExpenseReport) {
            return __('messages.bank_match_expense_report', [
                'period' => $item->periodLabel(),
            ]);
        }
        if ($item instanceof \App\Models\ExpenseCategory) {
            return __('messages.bank_match_expense_category', ['name' => $item->name]);
        }

        return '—';
    };

    $lineReconciliationLabel = function (\App\Models\BankStatementLine $line) use ($reconcilableLabel) {
        $reconciliations = $line->reconciliations;

        if ($reconciliations->isEmpty()) {
            return null;
        }

        $invoices = $reconciliations
            ->filter(fn ($r) => $r->reconcilable instanceof \App\Models\Invoice)
            ->map(fn ($r) => $r->reconcilable);

        if ($invoices->count() === $reconciliations->count() && $invoices->count() > 1) {
            $school = $invoices->first()?->school;

            return __('messages.bank_match_invoices_label', [
                'count' => $invoices->count(),
                'client' => $school?->name ?? '—',
            ]);
        }

        return $reconciliations
            ->map(fn ($r) => $reconcilableLabel($r))
            ->implode(' · ');
    };

    $categorySuffix = function (?string $summary): string {
        $summary = trim((string) $summary);

        return $summary !== '' ? ' ('.$summary.')' : '';
    };

    $sortLink = function (string $column) use ($import, $sort, $direction, $reconciledFilter) {
        $nextDirection = ($sort === $column && $direction === 'asc') ? 'desc' : 'asc';

        return route('treasury.bank.imports.show', array_filter([
            'import' => $import,
            'sort' => $column,
            'direction' => $nextDirection,
            'reconciled' => $reconciledFilter !== 'all' ? $reconciledFilter : null,
        ]));
    };

    $matchableLines = $lines->filter(fn (\App\Models\BankStatementLine $line) => ! $line->isReconciled());
    $canBulkMatch = Auth::user()->getMode() == 'Edit' && $matchableLines->isNotEmpty();
    $columnCount = 5 + (Auth::user()->getMode() == 'Edit' ? 1 : 0) + ($canBulkMatch ? 1 : 0);
    $suggestions = $suggestions ?? [];
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2>{{ __('messages.bank') }} — {{ $import->bankAccount?->displayName() ?? $import->file_name }}</h2>
    </x-slot>

    <section class="bank-reconciliation-meta">
        <p>
            @if ($import->bankAccount?->bank)
                <strong>{{ $import->bankAccount->bank->name }}</strong>
            @endif
            @if ($import->bankAccount?->account_number ?? $import->account_number)
                · {{ __('messages.account') }} {{ $import->bankAccount?->account_number ?? $import->account_number }}
            @endif
        </p>
        @if ($import->period_start && $import->period_end)
            <p class="form-hint">{{ __('messages.period') }} : @formatDate($import->period_start) – @formatDate($import->period_end)</p>
        @endif
        <p class="form-hint">
            {{ __('messages.bank_reconciliation_progress', [
                'done' => $import->reconciledCount(),
                'total' => $import->lines_count,
            ]) }}
        </p>
        <p class="bank-reconciliation-meta__actions">
            <a class="btn btn-secondary btn--compact" href="{{ route('treasury.bank.index', array_filter(['bank' => $import->bankAccount?->bank_id])) }}">{{ __('messages.back_to_imports') }}</a>
        </p>
    </section>

    <section>
        <div class="bank-reconciliation-toolbar-wrap">
            <form method="get" action="{{ route('treasury.bank.imports.show', $import) }}" class="bank-reconciliation-toolbar nice-form nice-form--embedded">
                <input type="hidden" name="sort" value="{{ $sort }}" />
                <input type="hidden" name="direction" value="{{ $direction }}" />
                <div class="form-group">
                    <x-input-label for="reconciled_filter">{{ __('messages.bank_reconciliation_filter') }}</x-input-label>
                    <select name="reconciled" id="reconciled_filter" class="form-input" onchange="this.form.submit()">
                        <option value="all" @selected($reconciledFilter === 'all')>{{ __('messages.bank_reconciliation_filter_all') }}</option>
                        <option value="reconciled" @selected($reconciledFilter === 'reconciled')>{{ __('messages.bank_reconciliation_filter_reconciled') }}</option>
                        <option value="unreconciled" @selected($reconciledFilter === 'unreconciled')>{{ __('messages.bank_reconciliation_filter_unreconciled') }}</option>
                    </select>
                </div>
                <p class="form-hint bank-reconciliation-toolbar__count">
                    {{ trans_choice('messages.bank_reconciliation_lines_shown', $lines->count(), ['count' => $lines->count(), 'total' => $import->lines_count]) }}
                </p>
            </form>
            @if ($canBulkMatch)
                <form
                    id="bank-bulk-match-form"
                    action="{{ route('treasury.bank.imports.match-bulk', $import) }}"
                    method="post"
                    class="bank-match-form bank-match-form--header"
                >
                    @csrf
                    <x-button-primary type="submit" class="btn--compact">{{ __('messages.match') }}</x-button-primary>
                </form>
            @endif
        </div>

        <div class="data-table bank-reconciliation-table">
            <table>
                <thead>
                    <tr>
                        @if ($canBulkMatch)
                            <th class="bank-reconciliation-table__select">
                                <input
                                    type="checkbox"
                                    id="bank-match-select-all"
                                    form="bank-bulk-match-form"
                                    aria-label="{{ __('messages.bank_match_select_all') }}"
                                />
                            </th>
                        @endif
                        <th class="bank-reconciliation-table__sortable">
                            <a href="{{ $sortLink('date') }}" @class(['bank-reconciliation-table__sort-link', 'bank-reconciliation-table__sort-link--active' => $sort === 'date'])">
                                {{ __('messages.date') }}
                                @if ($sort === 'date')
                                    <span class="bank-reconciliation-table__sort-indicator" aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>
                                @endif
                            </a>
                        </th>
                        <th class="bank-reconciliation-table__sortable">
                            <a href="{{ $sortLink('label') }}" @class(['bank-reconciliation-table__sort-link', 'bank-reconciliation-table__sort-link--active' => $sort === 'label'])">
                                {{ __('messages.label') }}
                                @if ($sort === 'label')
                                    <span class="bank-reconciliation-table__sort-indicator" aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>
                                @endif
                            </a>
                        </th>
                        <th class="money">{{ __('messages.debit') }}</th>
                        <th class="money">{{ __('messages.credit') }}</th>
                        <th>{{ __('messages.reconciliation') }}</th>
                        @if (Auth::user()->getMode() == 'Edit')
                            <th>{{ __('messages.actions') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lines as $line)
                        <tr @class(['bank-line--reconciled' => $line->isReconciled(), 'bank-line--partial' => $line->isPartiallyReconciled()])>
                            @if ($canBulkMatch)
                                <td class="bank-reconciliation-table__select">
                                    @if (! $line->isReconciled())
                                        <input
                                            type="checkbox"
                                            form="bank-bulk-match-form"
                                            name="line_ids[]"
                                            value="{{ $line->id }}"
                                            class="bank-line__select"
                                            aria-label="{{ __('messages.bank_match_select_line') }}"
                                        />
                                    @endif
                                </td>
                            @endif
                            <td class="date">@formatDate($line->operation_date)</td>
                            <td class="bank-line__label">{{ $line->label }}</td>
                            <td class="money">@if($line->debit > 0)@money($line->debit)@endif</td>
                            <td class="money">@if($line->credit > 0)@money($line->credit)@endif</td>
                            <td>
                                @if ($line->isReconciled())
                                    <span class="status-chip treasury-status treasury-status--paid">{{ $lineReconciliationLabel($line) }}</span>
                                    @if ($line->reconciliations->count() > 1)
                                        <ul class="bank-line__reconciliation-details">
                                            @foreach ($line->reconciliations as $reconciliation)
                                                <li>{{ $reconcilableLabel($reconciliation) }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @elseif ($line->isPartiallyReconciled())
                                    <span class="status-chip treasury-status treasury-status--partial">{{ __('messages.bank_match_partial') }}</span>
                                    <p class="bank-line__remaining">
                                        <span class="bank-line__remaining-icon" aria-hidden="true">
                                            <x-rune-icon name="coins" :size="16" />
                                        </span>
                                        {{ __('messages.bank_match_remaining', ['amount' => number_format($line->remainingAmount(), 2, ',', ' ')]) }}
                                    </p>
                                    <ul class="bank-line__reconciliation-details">
                                        @foreach ($line->reconciliations as $reconciliation)
                                            <li>{{ $reconcilableLabel($reconciliation) }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="status-chip treasury-status treasury-status--draft">{{ __('messages.unreconciled') }}</span>
                                @endif
                            </td>
                            @if (Auth::user()->getMode() == 'Edit')
                                <td class="bank-line__actions">
                                    @if ($line->isReconciled() || $line->isPartiallyReconciled())
                                        @php $firstReconciliation = $line->reconciliations->first(); @endphp
                                        @if ($firstReconciliation)
                                            <form action="{{ route('treasury.bank.imports.unmatch', [$import, $firstReconciliation]) }}" method="post">
                                                @csrf
                                                @method('delete')
                                                <x-button-secondary type="submit" class="btn--compact">{{ __('messages.unmatch') }}</x-button-secondary>
                                            </form>
                                        @endif
                                    @endif
                                    @if (! $line->isReconciled())
                                        @php $candidates = $suggestions[$line->id] ?? ['invoices' => collect(), 'invoice_groups' => collect(), 'expenses' => collect(), 'expense_reports' => collect(), 'expense_categories' => collect(), 'expense_category_groups' => collect()]; @endphp
                                        <select
                                            name="match_refs[{{ $line->id }}]"
                                            form="bank-bulk-match-form"
                                            class="form-input bank-match-form__select bank-line__match-select"
                                            data-line-id="{{ $line->id }}"
                                            aria-label="{{ __('messages.bank_match_choose_item') }}"
                                        >
                                            @include('treasury.bank.partials.match-select-options', [
                                                'candidates' => $candidates,
                                                'categorySuffix' => $categorySuffix,
                                            ])
                                        </select>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $columnCount }}" class="treasury-empty">
                                <x-empty-state icon="banknote">{{ __('messages.bank_reconciliation_no_lines') }}</x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @if ($canBulkMatch)
        <script>
            (function () {
                var selectAll = document.getElementById('bank-match-select-all');
                var boxes = function () {
                    return Array.prototype.slice.call(
                        document.querySelectorAll('input[name="line_ids[]"][form="bank-bulk-match-form"]')
                    );
                };
                var syncSelectAll = function () {
                    if (!selectAll) {
                        return;
                    }

                    var all = boxes();
                    selectAll.checked = all.length > 0 && all.every(function (item) { return item.checked; });
                    selectAll.indeterminate = !selectAll.checked && all.some(function (item) { return item.checked; });
                };

                document.querySelectorAll('.bank-line__match-select').forEach(function (select) {
                    select.addEventListener('change', function () {
                        if (!select.value) {
                            return;
                        }

                        var lineId = select.getAttribute('data-line-id');
                        var box = document.querySelector(
                            'input[name="line_ids[]"][form="bank-bulk-match-form"][value="' + lineId + '"]'
                        );
                        if (box) {
                            box.checked = true;
                            syncSelectAll();
                        }
                    });
                });

                if (selectAll) {
                    selectAll.addEventListener('change', function () {
                        boxes().forEach(function (box) {
                            box.checked = selectAll.checked;
                        });
                    });
                    boxes().forEach(function (box) {
                        box.addEventListener('change', syncSelectAll);
                    });
                }
            })();
        </script>
    @endif
</x-app-layout>
