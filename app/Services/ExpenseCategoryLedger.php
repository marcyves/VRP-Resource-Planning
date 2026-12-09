<?php

namespace App\Services;

use App\Models\BankReconciliation;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ExpenseCategoryLedger
{
    /**
     * @return array{
     *     totals: Collection<string, array{count: int, amount_ht: float, amount_ttc: float}>,
     *     movements: Collection<string, Collection<int, array<string, mixed>>>
     * }
     */
    public function forYear(int $companyId, ?int $year): array
    {
        $movements = $this->collectMovements($companyId, $year);
        $grouped = $movements->groupBy(fn (array $movement) => $movement['category']);

        $totals = $grouped->map(fn (Collection $group) => [
            'count' => $group->count(),
            'amount_ht' => round((float) $group->sum('amount_ht'), 2),
            'amount_ttc' => round((float) $group->sum('amount_ttc'), 2),
        ]);

        return [
            'totals' => $totals,
            'movements' => $grouped,
        ];
    }

    /**
     * @param  Collection<string, Collection<int, array<string, mixed>>>  $movementsByName
     * @param  iterable<int, string|null>  $names
     * @param  Collection<string, mixed>|array<string, mixed>  $kindByName
     * @return array{
     *     months: list<array{number: int, label: string}>,
     *     rows: list<array{key: string, name: string, label: string, is_credit: bool, months: array<int, float>, total: float}>,
     *     month_totals: array<int, float>,
     *     grand_total: float,
     *     debit_month_totals: array<int, float>,
     *     credit_month_totals: array<int, float>,
     *     treasury_month_totals: array<int, float>,
     *     debit_total: float,
     *     credit_total: float,
     *     treasury_total: float
     * }
     */
    public function yearMatrix(Collection $movementsByName, iterable $names, ?int $year, Collection|array $kindByName = []): array
    {
        $locale = app()->getLocale();
        $labelYear = $year ?? (int) now()->format('Y');
        $months = [];
        $debitMonthTotals = [];
        $creditMonthTotals = [];
        $kinds = $kindByName instanceof Collection ? $kindByName : collect($kindByName);

        foreach (range(1, 12) as $number) {
            $months[] = [
                'number' => $number,
                'label' => Carbon::create($labelYear, $number, 1)->locale($locale)->translatedFormat('M'),
            ];
            $debitMonthTotals[$number] = 0.0;
            $creditMonthTotals[$number] = 0.0;
        }

        $rows = [];
        $seen = [];

        foreach ($names as $rawName) {
            $name = (string) $rawName;
            if (isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;

            $rowMonths = array_fill(1, 12, 0.0);
            foreach ($movementsByName->get($name, collect()) as $movement) {
                $month = (int) $movement['month'];
                if ($month < 1 || $month > 12) {
                    continue;
                }
                $rowMonths[$month] = round($rowMonths[$month] + (float) $movement['amount_ttc'], 2);
            }

            $total = round(array_sum($rowMonths), 2);
            $isCredit = (bool) $kinds->get($name, false);
            foreach ($rowMonths as $month => $amount) {
                if ($isCredit) {
                    $creditMonthTotals[$month] = round($creditMonthTotals[$month] + $amount, 2);
                } else {
                    $debitMonthTotals[$month] = round($debitMonthTotals[$month] + $amount, 2);
                }
            }

            $rows[] = [
                'key' => $name === '' ? 'category:uncategorized' : 'category:'.$name,
                'name' => $name,
                'label' => $name === '' ? __('messages.expense_uncategorized') : $name,
                'is_credit' => $isCredit,
                'months' => $rowMonths,
                'total' => $total,
            ];
        }

        $treasuryMonthTotals = [];
        foreach (range(1, 12) as $number) {
            $treasuryMonthTotals[$number] = round($creditMonthTotals[$number] - $debitMonthTotals[$number], 2);
        }

        $debitTotal = round(array_sum($debitMonthTotals), 2);
        $creditTotal = round(array_sum($creditMonthTotals), 2);
        $treasuryTotal = round($creditTotal - $debitTotal, 2);

        return [
            'months' => $months,
            'rows' => $rows,
            'month_totals' => $treasuryMonthTotals,
            'grand_total' => $treasuryTotal,
            'debit_month_totals' => $debitMonthTotals,
            'credit_month_totals' => $creditMonthTotals,
            'treasury_month_totals' => $treasuryMonthTotals,
            'debit_total' => $debitTotal,
            'credit_total' => $creditTotal,
            'treasury_total' => $treasuryTotal,
        ];
    }

    /**
     * @return array{key: string, label: string, months: array<int, float>, total: float}
     */
    public function invoiceYearRow(int $companyId, ?int $year): array
    {
        $rowMonths = array_fill(1, 12, 0.0);

        $invoices = Invoice::query()
            ->where('company_id', $companyId)
            ->whereNotNull('bill_date')
            ->when($year, fn ($query) => $query->whereYear('bill_date', $year))
            ->get();

        foreach ($invoices as $invoice) {
            $month = (int) Carbon::parse($invoice->bill_date)->month;
            if ($month < 1 || $month > 12) {
                continue;
            }
            $rowMonths[$month] = round($rowMonths[$month] + $invoice->amountTtc(), 2);
        }

        return [
            'key' => 'invoices',
            'label' => __('messages.invoices'),
            'months' => $rowMonths,
            'total' => round(array_sum($rowMonths), 2),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function collectMovements(int $companyId, ?int $year): Collection
    {
        $expenses = Expense::query()
            ->where('company_id', $companyId)
            ->with('report')
            ->when($year, fn ($query) => $query->whereYear('expense_date', $year))
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get();

        $movements = $expenses
            ->map(fn (Expense $expense) => $this->expenseMovement($expense))
            ->filter()
            ->values();

        $claimedExpenseIds = [];
        $matches = BankReconciliation::query()
            ->where('company_id', $companyId)
            ->where('reconcilable_type', ExpenseCategory::class)
            ->with(['line', 'reconcilable'])
            ->whereHas('line', function ($query) use ($year): void {
                $query->when($year, fn ($lineQuery) => $lineQuery->whereYear('operation_date', $year));
            })
            ->get();

        foreach ($matches as $match) {
            $category = $match->reconcilable;
            $line = $match->line;
            if (! $category instanceof ExpenseCategory || ! $line) {
                continue;
            }

            $name = $category->name;
            $ttc = round((float) $match->matched_amount, 2);
            if ($ttc <= 0 || $name === '') {
                continue;
            }

            $twin = $this->matchingExpenseForBankCategory($expenses, $name, $ttc, $line->operation_date, $claimedExpenseIds);
            if ($twin) {
                $claimedExpenseIds[$twin->id] = true;

                continue;
            }

            $movements->push($this->bankMovement($name, $ttc, $line->operation_date, (string) $line->label));
        }

        return $movements
            ->sortBy([
                ['date', 'desc'],
                ['label', 'asc'],
            ])
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function expenseMovement(Expense $expense): ?array
    {
        if (! $expense->expense_date) {
            return null;
        }

        $date = Carbon::parse($expense->expense_date);
        $isReport = filled($expense->expense_report_id);
        $period = $expense->report?->periodLabel();

        return [
            'category' => filled($expense->category) ? (string) $expense->category : '',
            'date' => $date->toDateString(),
            'date_label' => $date->format('d/m/Y'),
            'month' => (int) $date->month,
            'amount_ht' => $expense->amountHt(),
            'amount_ttc' => $expense->amountTtc(),
            'source' => $isReport ? 'expense_report' : 'standalone',
            'source_label' => $isReport
                ? __('messages.bank_match_expense_report', ['period' => $period ?: $date->format('Y-m')])
                : __('messages.expense_category_movement_standalone'),
            'label' => (string) $expense->label,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bankMovement(string $name, float $ttc, mixed $operationDate, string $label): array
    {
        $date = Carbon::parse($operationDate);

        return [
            'category' => $name,
            'date' => $date->toDateString(),
            'date_label' => $date->format('d/m/Y'),
            'month' => (int) $date->month,
            'amount_ht' => round($ttc / 1.2, 2),
            'amount_ttc' => $ttc,
            'source' => 'bank',
            'source_label' => __('messages.expense_category_movement_bank'),
            'label' => $label,
        ];
    }

    /**
     * @param  Collection<int, Expense>  $expenses
     * @param  array<int, true>  $claimedExpenseIds
     */
    private function matchingExpenseForBankCategory(
        Collection $expenses,
        string $name,
        float $ttc,
        mixed $operationDate,
        array $claimedExpenseIds,
    ): ?Expense {
        $opDate = Carbon::parse($operationDate);
        $from = $opDate->copy()->subDays(45);
        $to = $opDate->copy()->addDays(45);

        return $expenses->first(function (Expense $expense) use ($name, $ttc, $from, $to, $claimedExpenseIds) {
            if (isset($claimedExpenseIds[$expense->id])) {
                return false;
            }

            if ((filled($expense->category) ? $expense->category : '') !== $name) {
                return false;
            }

            if (abs($expense->amountTtc() - $ttc) > 0.02) {
                return false;
            }

            foreach ([$expense->expense_date, $expense->payment_date] as $date) {
                if (! $date) {
                    continue;
                }

                if (Carbon::parse($date)->between($from, $to)) {
                    return true;
                }
            }

            return false;
        });
    }
}
