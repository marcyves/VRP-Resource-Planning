<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseCategoryFolder;
use App\Services\ExpenseCategoryLedger;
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
            ->with(['categories' => fn ($query) => $query
                ->orderBy('is_credit')
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $unfiledCategories = ExpenseCategory::where('company_id', $companyId)
            ->whereNull('folder_id')
            ->orderBy('is_credit')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $catalogEmpty = $folders->isEmpty() && $unfiledCategories->isEmpty();

        $ledgerService = app(ExpenseCategoryLedger::class);
        $ledger = $ledgerService->forYear($companyId, $year);
        $totalsByName = $ledger['totals'];
        $movementsByName = $ledger['movements'];
        $catalogNames = $folders
            ->flatMap(fn (ExpenseCategoryFolder $folder) => $folder->categories->pluck('name'))
            ->concat($unfiledCategories->pluck('name'))
            ->all();

        $orphanTotals = $totalsByName
            ->except(array_merge($catalogNames, ['']))
            ->map(fn (array $totals, mixed $name) => ['name' => (string) $name] + $totals)
            ->sortBy(fn (array $row) => mb_strtolower($row['name']), SORT_NATURAL)
            ->values();

        $uncategorizedTotals = $this->totalsForName($totalsByName, '');
        $unfiledDebitCategories = $unfiledCategories->filter(fn (ExpenseCategory $category) => $category->isDebit())->values();
        $unfiledCreditCategories = $unfiledCategories->filter(fn (ExpenseCategory $category) => $category->isCredit())->values();
        $unfiledDebitTotals = $this->sumTotals([
            $this->sumNamedTotals($totalsByName, $unfiledDebitCategories->pluck('name')),
            $this->sumNamedTotals($totalsByName, $orphanTotals->pluck('name')),
            $uncategorizedTotals,
        ]);
        $unfiledCreditTotals = $this->sumNamedTotals($totalsByName, $unfiledCreditCategories->pluck('name'));
        $showUnfiledDebit = $unfiledDebitCategories->isNotEmpty()
            || $orphanTotals->isNotEmpty()
            || $uncategorizedTotals['count'] > 0;
        $showUnfiledCredit = $unfiledCreditCategories->isNotEmpty();

        $debitFolderGroups = $this->folderGroupsForKind($folders, $totalsByName, false);
        $creditFolderGroups = $this->folderGroupsForKind($folders, $totalsByName, true);

        $kindByName = ExpenseCategory::where('company_id', $companyId)
            ->pluck('is_credit', 'name');

        $catalogCategories = $folders
            ->flatMap(fn (ExpenseCategoryFolder $folder) => $folder->categories)
            ->concat($unfiledCategories);
        $debitNames = $catalogCategories
            ->filter(fn (ExpenseCategory $category) => $category->isDebit())
            ->pluck('name')
            ->concat($orphanTotals->pluck('name'))
            ->when(
                $uncategorizedTotals['count'] > 0,
                fn (Collection $names) => $names->push('')
            );
        $creditNames = $catalogCategories
            ->filter(fn (ExpenseCategory $category) => $category->isCredit())
            ->pluck('name');
        $yearNames = $debitNames->concat($creditNames);
        $yearMatrix = $ledgerService->yearMatrix($movementsByName, $yearNames, $year, $kindByName);
        $invoiceYearRow = $ledgerService->invoiceYearRow($companyId, $year);
        $yearMatrix = $ledgerService->includeInvoicesInCredit($yearMatrix, $invoiceYearRow);
        $debitTotalTtc = $yearMatrix['debit_total'];
        $creditTotalTtc = $yearMatrix['credit_total'];
        $treasuryTotalTtc = $yearMatrix['treasury_total'];

        return view('treasury.expense-categories', compact(
            'current_year',
            'year',
            'folders',
            'unfiledCategories',
            'catalogEmpty',
            'totalsByName',
            'movementsByName',
            'orphanTotals',
            'uncategorizedTotals',
            'unfiledDebitCategories',
            'unfiledCreditCategories',
            'unfiledDebitTotals',
            'unfiledCreditTotals',
            'showUnfiledDebit',
            'showUnfiledCredit',
            'debitFolderGroups',
            'creditFolderGroups',
            'debitTotalTtc',
            'creditTotalTtc',
            'treasuryTotalTtc',
            'yearMatrix',
            'invoiceYearRow',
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
            'is_credit' => (bool) ($validated['is_credit'] ?? false),
            'sort_order' => ExpenseCategory::nextSortOrder($companyId, $folderId),
        ]);

        session()->flash('success', __('messages.expense_category_created'));

        return redirect()->route('treasury.categories');
    }

    public function update(Request $request, ExpenseCategory $category)
    {
        $this->authorizeCategory($category);
        $companyId = Auth::user()->company_id;
        $validated = $this->validateCategory($request, $companyId, $category->id);
        $folderId = $this->nullableFolderId($validated['folder_id'] ?? null);
        $oldName = $category->name;
        $name = trim($validated['name']);

        $updates = [
            'name' => $name,
            'is_credit' => (bool) ($validated['is_credit'] ?? false),
        ];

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

        return redirect()->route('treasury.categories');
    }

    public function destroy(ExpenseCategory $category)
    {
        $this->authorizeCategory($category);

        if ($category->bankReconciliations()->exists()) {
            session()->flash('danger', __('messages.expense_category_delete_has_matches'));

            return redirect()->route('treasury.categories');
        }

        $category->delete();

        session()->flash('success', __('messages.expense_category_deleted'));

        return redirect()->route('treasury.categories');
    }

    public function move(Request $request, ExpenseCategory $category)
    {
        $this->authorizeCategory($category);

        $validated = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ]);

        $category->move($validated['direction']);

        return redirect()->route('treasury.categories');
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

        return redirect()->route('treasury.categories');
    }

    public function updateFolder(Request $request, ExpenseCategoryFolder $folder)
    {
        $this->authorizeFolder($folder);
        $companyId = Auth::user()->company_id;
        $validated = $this->validateFolder($request, $companyId, $folder->id);

        $folder->update(['name' => trim($validated['name'])]);

        session()->flash('success', __('messages.expense_category_folder_updated'));

        return redirect()->route('treasury.categories');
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

        return redirect()->route('treasury.categories');
    }

    public function moveFolder(Request $request, ExpenseCategoryFolder $folder)
    {
        $this->authorizeFolder($folder);

        $validated = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ]);

        $folder->move($validated['direction']);

        return redirect()->route('treasury.categories');
    }

    /**
     * @return array{name: string, folder_id?: mixed, is_credit?: mixed}
     */
    private function validateCategory(Request $request, int $companyId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'is_credit' => ['sometimes', 'boolean'],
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
     * @param  Collection<int, ExpenseCategoryFolder>  $folders
     * @param  Collection<string, array{count: int, amount_ht: float, amount_ttc: float}>  $totalsByName
     * @return Collection<int, array{folder: ExpenseCategoryFolder, categories: Collection<int, ExpenseCategory>, totals: array{count: int, amount_ht: float, amount_ttc: float}, show_actions: bool}>
     */
    private function folderGroupsForKind(Collection $folders, Collection $totalsByName, bool $credit): Collection
    {
        return $folders
            ->map(function (ExpenseCategoryFolder $folder) use ($totalsByName, $credit) {
                $categories = $folder->categories
                    ->filter(fn (ExpenseCategory $category) => $category->isCredit() === $credit)
                    ->values();

                if ($categories->isEmpty()) {
                    if ($credit || $folder->categories->isNotEmpty()) {
                        return null;
                    }
                }

                return [
                    'folder' => $folder,
                    'categories' => $categories,
                    'totals' => $this->sumNamedTotals($totalsByName, $categories->pluck('name')),
                    'show_actions' => $credit
                        ? $folder->categories->every(fn (ExpenseCategory $category) => $category->isCredit())
                        : true,
                ];
            })
            ->filter()
            ->values();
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
