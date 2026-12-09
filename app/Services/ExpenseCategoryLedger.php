<?php

namespace App\Services;

use App\Models\BankReconciliation;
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

        return $this->withTreasuryTotals($months, $rows, $debitMonthTotals, $creditMonthTotals);
    }

    /**
     * Fold issued invoices into credit month totals (crédit − débit includes Factures).
     *
     * @param  array{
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
     * }  $matrix
     * @param  array{key: string, label: string, months: array<int, float>, total: float}  $invoiceYearRow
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
    public function includeInvoicesInCredit(array $matrix, array $invoiceYearRow): array
    {
        $creditMonthTotals = $matrix['credit_month_totals'];

        foreach (range(1, 12) as $month) {
            $creditMonthTotals[$month] = round(
                $creditMonthTotals[$month] + (float) ($invoiceYearRow['months'][$month] ?? 0.0),
                2
            );
        }

        return $this->withTreasuryTotals(
            $matrix['months'],
            $matrix['rows'],
            $matrix['debit_month_totals'],
            $creditMonthTotals,
        );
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
     * Category amounts come only from bank statement matches (relevé bancaire).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function collectMovements(int $companyId, ?int $year): Collection
    {
        $movements = collect();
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
     * @param  list<array{number: int, label: string}>  $months
     * @param  list<array{key: string, name: string, label: string, is_credit: bool, months: array<int, float>, total: float}>  $rows
     * @param  array<int, float>  $debitMonthTotals
     * @param  array<int, float>  $creditMonthTotals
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
    private function withTreasuryTotals(array $months, array $rows, array $debitMonthTotals, array $creditMonthTotals): array
    {
        $treasuryMonthTotals = [];
        foreach (range(1, 12) as $number) {
            $treasuryMonthTotals[$number] = round(
                ($creditMonthTotals[$number] ?? 0.0) - ($debitMonthTotals[$number] ?? 0.0),
                2
            );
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
}
