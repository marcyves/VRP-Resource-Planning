@php
    $candidates = $candidates ?? [
        'invoices' => collect(),
        'invoice_groups' => collect(),
        'expenses' => collect(),
        'expense_reports' => collect(),
        'expense_category_groups' => collect(),
    ];
    $categorySuffix = $categorySuffix ?? fn (?string $summary): string => trim((string) $summary) !== '' ? ' ('.trim((string) $summary).')' : '';
@endphp
<option value="">{{ __('messages.bank_match_choose_item') }}</option>
@if (($candidates['invoice_groups'] ?? collect())->isNotEmpty())
    <optgroup label="{{ __('messages.bank_match_invoice_groups') }}">
        @foreach ($candidates['invoice_groups'] as $group)
            <option value="invoices:{{ $group->invoices->pluck('id')->implode(',') }}">
                {{ __('messages.bank_match_invoice_group_option', [
                    'client' => $group->school?->name ?? '—',
                    'count' => $group->invoices->count(),
                    'amount' => number_format($group->total, 2, ',', ' '),
                ]) }}
                — {{ $group->invoices->pluck('id')->implode(', ') }}
            </option>
        @endforeach
    </optgroup>
@endif
@if (($candidates['invoices'] ?? collect())->isNotEmpty())
    <optgroup label="{{ __('messages.invoices') }}">
        @foreach ($candidates['invoices'] as $invoice)
            <option value="invoice:{{ $invoice->id }}">
                {{ $invoice->id }} — @money($invoice->amountTtc()) {{ __('messages.amount_ttc') }}
                @if ($invoice->school)
                    ({{ $invoice->school->name }})
                @endif
                ({{ $invoice->bill_date ? \Carbon\Carbon::parse($invoice->bill_date)->format('d/m/Y') : '—' }})
            </option>
        @endforeach
    </optgroup>
@endif
@if (($candidates['expenses'] ?? collect())->isNotEmpty())
    <optgroup label="{{ __('messages.standalone_expenses') }}">
        @foreach ($candidates['expenses'] as $expense)
            <option value="expense:{{ $expense->id }}">
                {{ $expense->label }}{{ $categorySuffix($expense->category) }} — @money($expense->amount)
            </option>
        @endforeach
    </optgroup>
@endif
@if (($candidates['expense_reports'] ?? collect())->isNotEmpty())
    <optgroup label="{{ __('messages.expense_reports') }}">
        @foreach ($candidates['expense_reports'] as $report)
            <option value="expense_report:{{ $report->id }}">
                {{ __('messages.bank_match_expense_report', ['period' => $report->periodLabel()]) }} — @money($report->expenses_sum_amount)
            </option>
        @endforeach
    </optgroup>
@endif
@if (($candidates['expense_category_groups'] ?? collect())->isNotEmpty())
    @foreach ($candidates['expense_category_groups'] as $group)
        <optgroup label="{{ $group['label'] }}">
            @foreach ($group['categories'] as $category)
                <option value="expense_category:{{ $category->id }}">
                    {{ $category->name }}
                </option>
            @endforeach
        </optgroup>
    @endforeach
@endif
