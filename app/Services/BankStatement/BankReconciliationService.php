<?php

namespace App\Services\BankStatement;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseReport;
use App\Models\Invoice;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BankReconciliationService
{
    private const AMOUNT_TOLERANCE = 0.02;

    public function __construct(
        private readonly CaBankStatementParser $parser = new CaBankStatementParser,
    ) {}

    public function import(UploadedFile $file, BankAccount $account, ?int $userId): BankStatementImport
    {
        $parsed = $this->parser->parse($file->getRealPath());

        if ($parsed['account_number'] && $parsed['account_number'] !== $account->account_number) {
            $account->update(['account_number' => $parsed['account_number']]);
        }

        if ($parsed['account_label'] && ! $account->label) {
            $account->update(['label' => $parsed['account_label']]);
        }

        return DB::transaction(function () use ($file, $account, $userId, $parsed) {
            $import = BankStatementImport::create([
                'company_id' => $account->company_id,
                'bank_account_id' => $account->id,
                'user_id' => $userId,
                'file_name' => $file->getClientOriginalName(),
                'account_number' => $parsed['account_number'] ?? $account->account_number,
                'account_label' => $parsed['account_label'] ?? $account->label,
                'period_start' => $parsed['period_start'],
                'period_end' => $parsed['period_end'],
                'statement_balance' => $parsed['statement_balance'],
                'lines_count' => count($parsed['lines']),
            ]);

            foreach ($parsed['lines'] as $line) {
                BankStatementLine::create([
                    'bank_statement_import_id' => $import->id,
                    'bank_account_id' => $account->id,
                    'company_id' => $account->company_id,
                    'operation_date' => $line['operation_date'],
                    'label' => $line['label'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'amount' => $line['amount'],
                    'line_hash' => $this->lineHash($line),
                    'row_index' => $line['row_index'],
                ]);
            }

            return $import;
        });
    }

    /**
     * @param  array{operation_date: string, label: string, debit: float, credit: float, amount: float, row_index: int}  $line
     */
    private function lineHash(array $line): string
    {
        return hash('sha256', implode('|', [
            $line['operation_date'],
            $line['label'],
            number_format($line['debit'], 2, '.', ''),
            number_format($line['credit'], 2, '.', ''),
            (string) $line['row_index'],
        ]));
    }

    /**
     * @return array<string, Collection<int, object>>
     */
    public function matchCandidates(BankStatementLine $line, int $companyId): array
    {
        $amount = $line->remainingAmount();
        $date = $line->operation_date;
        $tolerance = self::AMOUNT_TOLERANCE;
        $windowDays = 45;

        if ($line->isCredit()) {
            $schoolId = $this->matchedInvoiceSchoolId($line);

            return [
                'invoices' => $this->invoiceCandidates($companyId, $amount, $date, $tolerance, $windowDays, $schoolId),
                'invoice_groups' => $this->invoiceGroupCandidates($companyId, $amount, $date, $tolerance, $windowDays, $schoolId),
                'expenses' => collect(),
                'expense_reports' => collect(),
                'expense_categories' => collect(),
            ];
        }

        return [
            'invoices' => collect(),
            'invoice_groups' => collect(),
            'expenses' => $this->expenseCandidates($companyId, $amount, $date, $tolerance, $windowDays),
            'expense_reports' => $this->expenseReportCandidates($companyId, $amount, $date, $tolerance, $windowDays),
            'expense_categories' => $this->expenseCategoryCandidates($companyId),
        ];
    }

    public function match(BankStatementLine $line, string $type, string|int $id, int $companyId): BankReconciliation
    {
        if ($line->isReconciled()) {
            throw new RuntimeException(__('messages.bank_line_already_reconciled'));
        }

        $reconcilable = $this->resolveReconcilable($type, $id, $companyId, $line);

        $matchedAmount = $reconcilable instanceof Invoice
            ? $reconcilable->amountTtc()
            : $line->absoluteAmount();

        if ($reconcilable instanceof Invoice) {
            $this->assertSameClientAsMatchedInvoices($line, $reconcilable);
            $this->assertAmountFitsRemaining($matchedAmount, $line->remainingAmount());
        }

        return DB::transaction(function () use ($line, $reconcilable, $companyId, $matchedAmount) {
            $reconciliation = BankReconciliation::create([
                'bank_statement_line_id' => $line->id,
                'company_id' => $companyId,
                'reconcilable_type' => $reconcilable::class,
                'reconcilable_id' => $reconcilable->getKey(),
                'matched_amount' => $matchedAmount,
            ]);

            $this->applyReconciliationSideEffects($line, $reconcilable);

            return $reconciliation;
        });
    }

    /**
     * @param  array<int, string>  $invoiceIds
     * @return Collection<int, BankReconciliation>
     */
    public function matchInvoices(BankStatementLine $line, array $invoiceIds, int $companyId): Collection
    {
        if ($line->isReconciled()) {
            throw new RuntimeException(__('messages.bank_line_already_reconciled'));
        }

        abort_unless($line->isCredit(), 422);

        $invoiceIds = array_values(array_unique(array_map('strval', $invoiceIds)));

        if (count($invoiceIds) < 2) {
            throw new RuntimeException(__('messages.bank_match_invoices_min_two'));
        }

        $invoices = Invoice::where('company_id', $companyId)
            ->whereDoesntHave('bankReconciliation')
            ->whereIn('id', $invoiceIds)
            ->get();

        if ($invoices->count() !== count($invoiceIds)) {
            throw new RuntimeException(__('messages.bank_match_invoices_not_found'));
        }

        $schoolIds = $invoices->pluck('school_id')->filter()->unique();

        if ($schoolIds->count() !== 1) {
            throw new RuntimeException(__('messages.bank_match_invoices_same_client'));
        }

        $total = $invoices->sum(fn (Invoice $invoice) => $invoice->amountTtc());

        $this->assertSameClientAsMatchedInvoices($line, $invoices->first());
        $this->assertAmountFitsRemaining($total, $line->remainingAmount());

        return DB::transaction(function () use ($line, $invoices, $companyId) {
            $reconciliations = collect();

            foreach ($invoices as $invoice) {
                $reconciliation = BankReconciliation::create([
                    'bank_statement_line_id' => $line->id,
                    'company_id' => $companyId,
                    'reconcilable_type' => Invoice::class,
                    'reconcilable_id' => $invoice->getKey(),
                    'matched_amount' => $invoice->amountTtc(),
                ]);

                $this->applyReconciliationSideEffects($line, $invoice);
                $reconciliations->push($reconciliation);
            }

            return $reconciliations;
        });
    }

    public function unmatch(BankReconciliation $reconciliation): void
    {
        $line = $reconciliation->line;

        if ($line) {
            $this->unmatchLine($line);

            return;
        }

        $reconciliation->delete();
    }

    public function unmatchLine(BankStatementLine $line): void
    {
        $line->reconciliations()->delete();
    }

    public function deleteImport(BankStatementImport $import): void
    {
        $import->delete();
    }

    public function deleteAccount(BankAccount $account): void
    {
        DB::transaction(function () use ($account) {
            Company::query()
                ->where('billing_bank_account_id', $account->id)
                ->update(['billing_bank_account_id' => null]);

            $account->imports()->each(fn (BankStatementImport $import) => $import->delete());

            $account->lines()->delete();
            $account->delete();
        });
    }

    private function resolveReconcilable(string $type, string|int $id, int $companyId, BankStatementLine $line): Invoice|Expense|ExpenseReport|ExpenseCategory
    {
        return match ($type) {
            'invoice' => $this->findInvoiceCandidate($id, $companyId, $line),
            'expense' => $this->findExpenseCandidate($id, $companyId, $line),
            'expense_report' => $this->findExpenseReportCandidate($id, $companyId, $line),
            'expense_category' => $this->findExpenseCategoryCandidate($id, $companyId, $line),
            default => throw new RuntimeException(__('messages.bank_match_invalid_type')),
        };
    }

    private function findInvoiceCandidate(string|int $id, int $companyId, BankStatementLine $line): Invoice
    {
        abort_unless($line->isCredit(), 422);

        $invoice = Invoice::where('company_id', $companyId)
            ->whereDoesntHave('bankReconciliation')
            ->whereKey($id)
            ->firstOrFail();

        return $invoice;
    }

    private function findExpenseCandidate(string|int $id, int $companyId, BankStatementLine $line): Expense
    {
        abort_unless($line->isDebit(), 422);

        return Expense::where('company_id', $companyId)
            ->whereNull('expense_report_id')
            ->whereDoesntHave('bankReconciliation')
            ->whereKey($id)
            ->firstOrFail();
    }

    private function findExpenseReportCandidate(string|int $id, int $companyId, BankStatementLine $line): ExpenseReport
    {
        abort_unless($line->isDebit(), 422);

        return ExpenseReport::where('company_id', $companyId)
            ->whereDoesntHave('bankReconciliation')
            ->withSum('expenses', 'amount')
            ->whereKey($id)
            ->firstOrFail();
    }

    private function findExpenseCategoryCandidate(string|int $id, int $companyId, BankStatementLine $line): ExpenseCategory
    {
        abort_unless($line->isDebit(), 422);

        $category = ExpenseCategory::where('company_id', $companyId)
            ->whereKey($id)
            ->firstOrFail();

        abort_unless($this->categoryIsUsedOnExpenseReports($companyId, $category->name), 422);

        return $category;
    }

    private function categoryIsUsedOnExpenseReports(int $companyId, string $name): bool
    {
        return Expense::where('company_id', $companyId)
            ->whereNotNull('expense_report_id')
            ->whereNotNull('category')
            ->where('category', $name)
            ->exists();
    }

    private function assertAmountFitsRemaining(float $amount, float $remaining): void
    {
        if ($amount - $remaining > self::AMOUNT_TOLERANCE) {
            throw new RuntimeException(__('messages.bank_match_amount_exceeds_remaining', [
                'amount' => number_format($remaining, 2, ',', ' '),
            ]));
        }
    }

    private function assertSameClientAsMatchedInvoices(BankStatementLine $line, Invoice $invoice): void
    {
        $lockedSchoolId = $this->matchedInvoiceSchoolId($line);

        if ($lockedSchoolId && (int) $invoice->school_id !== $lockedSchoolId) {
            throw new RuntimeException(__('messages.bank_match_invoices_same_client'));
        }
    }

    private function matchedInvoiceSchoolId(BankStatementLine $line): ?int
    {
        $reconciliations = $line->relationLoaded('reconciliations')
            ? $line->reconciliations
            : $line->reconciliations()->with('reconcilable')->get();

        $schoolIds = $reconciliations
            ->filter(fn (BankReconciliation $item) => $item->reconcilable instanceof Invoice)
            ->map(fn (BankReconciliation $item) => $item->reconcilable->school_id)
            ->filter()
            ->unique()
            ->values();

        return $schoolIds->count() === 1 ? (int) $schoolIds->first() : null;
    }

    private function applyReconciliationSideEffects(BankStatementLine $line, Invoice|Expense|ExpenseReport|ExpenseCategory $reconcilable): void
    {
        $date = $line->operation_date;

        if ($reconcilable instanceof Invoice) {
            if (! $reconcilable->paid_at) {
                $reconcilable->paid_at = Carbon::parse($date)->startOfDay();
                $reconcilable->save();
            }

            return;
        }

        if ($reconcilable instanceof Expense) {
            if (! $reconcilable->payment_date) {
                $reconcilable->payment_date = $date;
                $reconcilable->save();
            }

            return;
        }

        if ($reconcilable instanceof ExpenseCategory) {
            return;
        }

        if ($reconcilable->status !== 'paid') {
            $reconcilable->update([
                'status' => 'paid',
                'reimbursed_at' => $date,
                'submitted_at' => $reconcilable->submitted_at ?? $date,
            ]);
        }
    }

    /**
     * Matching dropdown: current calendar year plus December of the previous year.
     *
     * SQL: invoices.bill_date BETWEEN '{Y-1}-12-01' AND '{Y}-12-31'
     */
    private function constrainToMatchingInvoicePeriod(Builder $query): Builder
    {
        $year = now()->year;

        return $query
            ->whereNotNull('bill_date')
            ->whereBetween('bill_date', [
                Carbon::create($year - 1, 12, 1)->toDateString(),
                Carbon::create($year, 12, 31)->toDateString(),
            ]);
    }

    private function invoiceCandidates(int $companyId, float $amount, $date, float $tolerance, int $windowDays, ?int $schoolId = null): Collection
    {
        $from = Carbon::parse($date)->subDays($windowDays);
        $to = Carbon::parse($date)->addDays($windowDays);

        $base = $this->constrainToMatchingInvoicePeriod(
            Invoice::where('company_id', $companyId)
                ->whereDoesntHave('bankReconciliation')
                ->with('school')
                ->when($schoolId, fn ($query) => $query->where('school_id', $schoolId))
        );

        $fitsRemaining = fn (Invoice $invoice) => $invoice->amountTtc() <= $amount + $tolerance;

        $strict = (clone $base)
            ->whereBetween('bill_date', [$from, $to])
            ->get()
            ->filter(fn (Invoice $invoice) => abs($invoice->amountTtc() - $amount) <= $tolerance);

        $pool = $strict->isNotEmpty() ? $strict : $base->get()->filter($fitsRemaining);

        return $pool
            ->sortBy('id')
            ->values();
    }

    /**
     * @return Collection<int, object{school: \App\Models\School|null, invoices: Collection<int, Invoice>, total: float}>
     */
    private function invoiceGroupCandidates(int $companyId, float $amount, $date, float $tolerance, int $windowDays, ?int $schoolId = null): Collection
    {
        $from = Carbon::parse($date)->subDays($windowDays);
        $to = Carbon::parse($date)->addDays($windowDays);

        $invoices = $this->constrainToMatchingInvoicePeriod(
            Invoice::where('company_id', $companyId)
                ->whereDoesntHave('bankReconciliation')
                ->whereNotNull('school_id')
                ->when($schoolId, fn ($query) => $query->where('school_id', $schoolId))
                ->with('school')
        )
            ->get()
            ->filter(fn (Invoice $invoice) => $invoice->amountTtc() <= $amount + $tolerance);

        $groups = collect();

        foreach ($invoices->groupBy('school_id') as $schoolInvoices) {
            if ($schoolInvoices->count() < 2) {
                continue;
            }

            $inWindow = $schoolInvoices->filter(
                fn (Invoice $invoice) => $invoice->bill_date
                    && Carbon::parse($invoice->bill_date)->between($from, $to)
            );

            $pool = $inWindow->count() >= 2 ? $inWindow : $schoolInvoices;

            foreach ($this->invoiceCombinationsMatchingAmount($pool, $amount, $tolerance) as $combo) {
                $groups->push((object) [
                    'school' => $combo->first()->school,
                    'invoices' => $combo->sortBy('id')->values(),
                    'total' => (float) $combo->sum(fn (Invoice $invoice) => $invoice->amountTtc()),
                ]);
            }
        }

        return $groups
            ->unique(fn ($group) => $group->invoices->pluck('id')->sort()->implode(','))
            ->sortBy(fn ($group) => abs($group->total - $amount))
            ->take(12)
            ->values();
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return array<int, Collection<int, Invoice>>
     */
    private function invoiceCombinationsMatchingAmount(Collection $invoices, float $amount, float $tolerance): array
    {
        $items = $invoices->values()->all();
        $matches = [];
        $maxResults = 20;

        $search = function (int $start, Collection $picked, float $sum) use (
            &$search,
            &$matches,
            $items,
            $amount,
            $tolerance,
            $maxResults
        ): void {
            if (count($matches) >= $maxResults) {
                return;
            }

            if ($picked->count() >= 2 && abs($sum - $amount) <= $tolerance) {
                $key = $picked->pluck('id')->sort()->implode(',');
                $matches[$key] = $picked->values();
            }

            if ($picked->count() >= 8 || $sum > $amount + $tolerance) {
                return;
            }

            for ($i = $start, $n = count($items); $i < $n; $i++) {
                $invoice = $items[$i];
                $nextSum = $sum + $invoice->amountTtc();
                $nextPicked = $picked->concat([$invoice]);
                $search($i + 1, $nextPicked, $nextSum);
            }
        };

        $search(0, collect(), 0.0);

        return array_values($matches);
    }

    private function expenseCandidates(int $companyId, float $amount, $date, float $tolerance, int $windowDays): Collection
    {
        $from = Carbon::parse($date)->subDays($windowDays);
        $to = Carbon::parse($date)->addDays($windowDays);

        $base = Expense::where('company_id', $companyId)
            ->whereNull('expense_report_id')
            ->whereDoesntHave('bankReconciliation');

        $strict = (clone $base)
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('expense_date', [$from, $to])
                    ->orWhereBetween('payment_date', [$from, $to]);
            })
            ->get()
            ->filter(fn (Expense $expense) => abs((float) $expense->amount - $amount) <= $tolerance);

        $pool = $strict->isNotEmpty() ? $strict : $base->get();

        return $pool
            ->sortBy(fn (Expense $expense) => abs((float) $expense->amount - $amount))
            ->values();
    }

    private function expenseReportCandidates(int $companyId, float $amount, $date, float $tolerance, int $windowDays): Collection
    {
        $from = Carbon::parse($date)->subDays($windowDays);
        $to = Carbon::parse($date)->addDays($windowDays);

        $base = ExpenseReport::where('company_id', $companyId)
            ->whereDoesntHave('bankReconciliation')
            ->whereIn('status', ['validated', 'paid'])
            ->withSum('expenses', 'amount');

        $reports = $base->get();

        $strict = $reports->filter(function (ExpenseReport $report) use ($amount, $tolerance, $from, $to) {
            $reportTotal = (float) ($report->expenses_sum_amount ?? 0);
            if (abs($reportTotal - $amount) > $tolerance) {
                return false;
            }
            $anchor = Carbon::create($report->year, $report->month, 1);

            return $anchor->between($from, $to);
        });

        $pool = $strict->isNotEmpty() ? $strict : $reports;

        return $pool
            ->sortBy(fn (ExpenseReport $report) => abs((float) ($report->expenses_sum_amount ?? 0) - $amount))
            ->values();
    }

    /**
     * Categories that appear on note-de-frais lines. Reusable match targets
     * for bank debits that were never entered in VRP.
     *
     * SQL: expense_categories.company_id = ? AND name IN (
     *   SELECT DISTINCT category FROM expenses
     *    WHERE company_id = ? AND expense_report_id IS NOT NULL
     *      AND category IS NOT NULL AND category != ''
     * )
     * ORDER BY folder sort_order, category sort_order, name
     */
    private function expenseCategoryCandidates(int $companyId): Collection
    {
        $names = Expense::query()
            ->where('company_id', $companyId)
            ->whereNotNull('expense_report_id')
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        if ($names->isEmpty()) {
            return collect();
        }

        return ExpenseCategory::query()
            ->where('expense_categories.company_id', $companyId)
            ->whereIn('expense_categories.name', $names)
            ->ordered()
            ->get();
    }
}
