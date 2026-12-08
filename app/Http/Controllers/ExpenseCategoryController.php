<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseCategoryFolder;
use Illuminate\Http\Request;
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

        $expenses = Expense::where('company_id', $companyId)
            ->when($year, fn ($query) => $query->whereYear('expense_date', $year))
            ->get();

        $catalogOrder = ExpenseCategory::orderedForCompany($companyId)
            ->pluck('name')
            ->values();

        $categoryTotals = $expenses
            ->groupBy(fn (Expense $expense) => filled($expense->category) ? $expense->category : '')
            ->map(function ($group, $key) {
                return [
                    'name' => $key === '' ? null : $key,
                    'count' => $group->count(),
                    'amount_ht' => $group->sum(fn (Expense $expense) => $expense->amountHt()),
                    'amount_ttc' => $group->sum(fn (Expense $expense) => $expense->amountTtc()),
                ];
            })
            ->sort(function (array $left, array $right) use ($catalogOrder) {
                if ($left['name'] === null) {
                    return 1;
                }
                if ($right['name'] === null) {
                    return -1;
                }

                $leftIndex = $catalogOrder->search($left['name']);
                $rightIndex = $catalogOrder->search($right['name']);
                $leftIndex = $leftIndex === false ? PHP_INT_MAX : $leftIndex;
                $rightIndex = $rightIndex === false ? PHP_INT_MAX : $rightIndex;

                if ($leftIndex === $rightIndex) {
                    return strcasecmp($left['name'], $right['name']);
                }

                return $leftIndex <=> $rightIndex;
            })
            ->values();

        $categoryTotalHt = $categoryTotals->sum('amount_ht');
        $categoryTotalTtc = $categoryTotals->sum('amount_ttc');

        return view('treasury.expense-categories', compact(
            'current_year',
            'year',
            'folders',
            'unfiledCategories',
            'catalogEmpty',
            'categoryTotals',
            'categoryTotalHt',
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

    private function authorizeCategory(ExpenseCategory $category): void
    {
        abort_unless($category->company_id === Auth::user()->company_id, 403);
    }

    private function authorizeFolder(ExpenseCategoryFolder $folder): void
    {
        abort_unless($folder->company_id === Auth::user()->company_id, 403);
    }
}
