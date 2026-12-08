<?php

namespace App\Http\Controllers;

use App\Models\BankReconciliation;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseCategoryFolder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ExpenseCategoryController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $companyId = $user->company_id;
        $current_year = session('current_year', now()->format('Y'));
        $year = $current_year === 'all' ? null : (int) $current_year;

        $folders = ExpenseCategoryFolder::where('company_id', $companyId)
            ->with(['categories' => fn ($query) => $query->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $unfiledCategories = ExpenseCategory::where('company_id', $companyId)
            ->whereNull('folder_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $catalogEmpty = $folders->isEmpty() && $unfiledCategories->isEmpty();

        $totalsByName = $this->expenseTotalsByCategory($companyId, $year);
        $catalogNames = $folders
            ->flatMap(fn (ExpenseCategoryFolder $folder) => $folder->categories->pluck('name'))
            ->concat($unfiledCategories->pluck('name'))
            ->all();

        $folderTotals = $folders->mapWithKeys(function (ExpenseCategoryFolder $folder) use ($totalsByName) {
            return [$folder->id => $this->sumNamedTotals($totalsByName, $folder->categories->pluck('name'))];
        });

        $orphanTotals = $totalsByName
            ->except(array_merge($catalogNames, ['']))
            ->map(fn (array $totals, mixed $name) => ['name' => (string) $name] + $totals)
            ->sortBy(fn (array $row) => mb_strtolower($row['name']), SORT_NATURAL)
            ->values();

        $uncategorizedTotals = $this->totalsForName($totalsByName, '');
        $unfiledTotals = $this->sumTotals([
            $this->sumNamedTotals($totalsByName, $unfiledCategories->pluck('name')),
            $this->sumNamedTotals($totalsByName, $orphanTotals->pluck('name')),
            $uncategorizedTotals,
        ]);

        $showUnfiledGroup = $unfiledCategories->isNotEmpty()
            || $orphanTotals->isNotEmpty()
            || $uncategorizedTotals['count'] > 0
            || $folders->isEmpty();

        $categoryTotalTtc = $totalsByName->sum('amount_ttc');

        return view('treasury.expense-categories', compact(
            'current_year',
            'year',
            'folders',
            'unfiledCategories',
            'catalogEmpty',
            'totalsByName',
            'folderTotals',
            'unfiledTotals',
            'orphanTotals',
            'uncategorizedTotals',
            'showUnfiledGroup',
            'categoryTotalTtc',
        ));
    }

    public function store(Request $request)
    {
        $companyId = Auth::user()->company_id;
        $validated = $this->validateCategory($request, $companyId);
        $folderId = $this->nullableFolderId($validated['folder_id'] ?? null);
        $name = trim($validated['name']);

        ExpenseCategory::create([
            'company_id' => $companyId,
            'folder_id' => $folderId,
            'name' => $name,
            'sort_order' => ExpenseCategory::nextSortOrder($companyId, $folderId),
        ]);

        session()->flash('success', __('messages.expense_category_created'));

        return redirect()->route('treasury.expenses.categories');
    }

    public function update(Request $request, ExpenseCategory $category)
    {
        $this->authorizeCategory($category);
        $companyId = Auth::user()->company_id;
        $validated = $this->validateCategory($request, $companyId, $category->id);
        $folderId = $this->nullableFolderId($validated['folder_id'] ?? null);
        $oldName = $category->name;
        $name = trim($validated['name']);

        $updates = ['name' => $name];

        if ((int) ($category->folder_id ?? 0) !== (int) ($folderId ?? 0)) {
            $updates['folder_id'] = $folderId;
            $updates['sort_order'] = ExpenseCategory::nextSortOrder($companyId, $folderId);
        }

        $category->update($updates);

        if ($oldName !== $name) {
            Expense::where('company_id', $companyId)
                ->where('category', $oldName)
                ->update(['category' => $name]);
        }

        session()->flash('success', __('messages.expense_category_updated'));

        return redirect()->route('treasury.expenses.categories');
    }

    public function destroy(ExpenseCategory $category)
    {
        $this->authorizeCategory($category);

        if ($category->bankReconciliations()->exists()) {
            session()->flash('danger', __('messages.expense_category_delete_has_matches'));

            return redirect()->route('treasury.expenses.categories');
        }

        $category->delete();

        session()->flash('success', __('messages.expense_category_deleted'));

        return redirect()->route('treasury.expenses.categories');
    }

    public function move(Request $request, ExpenseCategory $category)
    {
        $this->authorizeCategory($category);

        $validated = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ]);

        $category->move($validated['direction']);

        return redirect()->route('treasury.expenses.categories');
    }

    public function storeFolder(Request $request)
    {
        $companyId = Auth::user()->company_id;
        $validated = $this->validateFolder($request, $companyId);

        ExpenseCategoryFolder::create([
            'company_id' => $companyId,
            'name' => trim($validated['name']),
            'sort_order' => ExpenseCategoryFolder::nextSortOrder($companyId),
        ]);

        session()->flash('success', __('messages.expense_category_folder_created'));

        return redirect()->route('treasury.expenses.categories');
    }

    public function updateFolder(Request $request, ExpenseCategoryFolder $folder)
    {
        $this->authorizeFolder($folder);
        $companyId = Auth::user()->company_id;
        $validated = $this->validateFolder($request, $companyId, $folder->id);

        $folder->update(['name' => trim($validated['name'])]);

        session()->flash('success', __('messages.expense_category_folder_updated'));

        return redirect()->route('treasury.expenses.categories');
    }

    public function destroyFolder(ExpenseCategoryFolder $folder)
    {
        $this->authorizeFolder($folder);
        $companyId = $folder->company_id;
        $next = ExpenseCategory::nextSortOrder($companyId, null);

        foreach ($folder->categories()->orderBy('sort_order')->orderBy('name')->get() as $index => $category) {
            $category->update([
                'folder_id' => null,
                'sort_order' => $next + $index,
            ]);
        }

        $folder->delete();

        session()->flash('success', __('messages.expense_category_folder_deleted'));

        return redirect()->route('treasury.expenses.categories');
    }

    public function moveFolder(Request $request, ExpenseCategoryFolder $folder)
    {
        $this->authorizeFolder($folder);

        $validated = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ]);

        $folder->move($validated['direction']);

        return redirect()->route('treasury.expenses.categories');
    }

    /**
     * @return array{name: string, folder_id?: mixed}
     */
    private function validateCategory(Request $request, int $companyId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($companyId, $ignoreId): void {
                    $exists = ExpenseCategory::where('company_id', $companyId)
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $value))])
                        ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($exists) {
                        $fail(__('messages.expense_category_name_taken'));
                    }
                },
            ],
            'folder_id' => [
                'nullable',
                Rule::exists('expense_category_folders', 'id')->where('company_id', $companyId),
            ],
            'category_edit_id' => ['nullable', 'integer'],
        ]);
    }

    /**
     * @return array{name: string}
     */
    private function validateFolder(Request $request, int $companyId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($companyId, $ignoreId): void {
                    $exists = ExpenseCategoryFolder::where('company_id', $companyId)
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $value))])
                        ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                        ->exists();

                    if ($exists) {
                        $fail(__('messages.expense_category_folder_name_taken'));
                    }
                },
            ],
            'folder_edit_id' => ['nullable', 'integer'],
        ]);
    }

    private function nullableFolderId(mixed $folderId): ?int
    {
        if ($folderId === null || $folderId === '') {
            return null;
        }

        return (int) $folderId;
    }

    /**
     * @return Collection<string, array{count: int, amount_ht: float, amount_ttc: float}>
     */
    private function expenseTotalsByCategory(int $companyId, ?int $year): Collection
    {
        $expenses = Expense::where('company_id', $companyId)
            ->when($year, fn ($query) => $query->whereYear('expense_date', $year))
            ->get();

        $totals = $expenses
            ->groupBy(fn (Expense $expense) => filled($expense->category) ? $expense->category : '')
            ->map(fn ($group) => [
                'count' => $group->count(),
                'amount_ht' => $group->sum(fn (Expense $expense) => $expense->amountHt()),
                'amount_ttc' => $group->sum(fn (Expense $expense) => $expense->amountTtc()),
            ]);

        $this->addBankCategoryMatchTotals($totals, $expenses, $companyId, $year);

        return $totals;
    }

    /**
     * Add TTC from bank lines pointed at a catalog category (never entered in VRP).
     * Skip a match when an expense of the same category, amount and date window
     * is already counted, so the same spending is not totaled twice.
     *
     * @param  Collection<string, array{count: int, amount_ht: float, amount_ttc: float}>  $totals
     * @param  Collection<int, Expense>  $expenses
     */
    private function addBankCategoryMatchTotals(Collection $totals, Collection $expenses, int $companyId, ?int $year): void
    {
        $matches = BankReconciliation::query()
            ->where('company_id', $companyId)
            ->where('reconcilable_type', ExpenseCategory::class)
            ->with(['line', 'reconcilable'])
            ->whereHas('line', function ($query) use ($year): void {
                $query->when($year, fn ($lineQuery) => $lineQuery->whereYear('operation_date', $year));
            })
            ->get();

        $claimedExpenseIds = [];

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

            $current = $this->totalsForName($totals, $name);
            $totals->put($name, $this->sumTotals([
                $current,
                [
                    'count' => 1,
                    'amount_ht' => $this->bankMatchAmountHt($ttc),
                    'amount_ttc' => $ttc,
                ],
            ]));
        }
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

    private function bankMatchAmountHt(float $ttc): float
    {
        return round($ttc / 1.2, 2);
    }

    /**
     * @return array{count: int, amount_ht: float, amount_ttc: float}
     */
    private function totalsForName(Collection $totalsByName, string $name): array
    {
        return $totalsByName->get($name, [
            'count' => 0,
            'amount_ht' => 0.0,
            'amount_ttc' => 0.0,
        ]);
    }

    /**
     * @param  iterable<int, string|null>  $names
     * @return array{count: int, amount_ht: float, amount_ttc: float}
     */
    private function sumNamedTotals(Collection $totalsByName, iterable $names): array
    {
        $parts = [];
        foreach ($names as $name) {
            if (! filled($name)) {
                continue;
            }
            $parts[] = $this->totalsForName($totalsByName, (string) $name);
        }

        return $this->sumTotals($parts);
    }

    /**
     * @param  iterable<int, array{count: int, amount_ht: float, amount_ttc: float}>  $parts
     * @return array{count: int, amount_ht: float, amount_ttc: float}
     */
    private function sumTotals(iterable $parts): array
    {
        $sum = [
            'count' => 0,
            'amount_ht' => 0.0,
            'amount_ttc' => 0.0,
        ];

        foreach ($parts as $part) {
            $sum['count'] += $part['count'];
            $sum['amount_ht'] += $part['amount_ht'];
            $sum['amount_ttc'] += $part['amount_ttc'];
        }

        return $sum;
    }

    private function authorizeCategory(ExpenseCategory $category): void
    {
        abort_unless($category->company_id === Auth::user()->company_id, 403);
    }

    private function authorizeFolder(ExpenseCategoryFolder $folder): void
    {
        abort_unless($folder->company_id === Auth::user()->company_id, 403);
    }
}
