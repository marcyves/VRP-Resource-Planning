<?php

namespace App\Models;

use App\Support\SiblingOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

class ExpenseCategory extends Model
{
    protected $fillable = [
        'company_id',
        'folder_id',
        'name',
        'is_credit',
        'sort_order',
    ];

    protected $casts = [
        'is_credit' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategoryFolder::class, 'folder_id');
    }

    public function bankReconciliations(): MorphMany
    {
        return $this->morphMany(BankReconciliation::class, 'reconcilable');
    }

    public function isCredit(): bool
    {
        return (bool) $this->is_credit;
    }

    public function isDebit(): bool
    {
        return ! $this->isCredit();
    }

    public function kind(): string
    {
        return $this->isCredit() ? 'credit' : 'debit';
    }

    public function kindLabel(): string
    {
        return $this->isCredit() ? __('messages.credit') : __('messages.debit');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->leftJoin('expense_category_folders as category_folders', 'category_folders.id', '=', 'expense_categories.folder_id')
            ->orderByRaw('category_folders.id is null')
            ->orderBy('category_folders.sort_order')
            ->orderBy('category_folders.name')
            ->orderBy('expense_categories.sort_order')
            ->orderBy('expense_categories.name')
            ->select('expense_categories.*');
    }

    /**
     * @return Collection<int, self>
     */
    public static function orderedForCompany(int $companyId): Collection
    {
        return static::query()
            ->where('expense_categories.company_id', $companyId)
            ->ordered()
            ->get();
    }

    /**
     * Group catalog rows for the bank matching dropdown.
     * Folder titles become optgroup labels (browser-gray, not selectable).
     * Unfiled names stay under $unfiledLabel (or "Catégories") when nothing
     * is foldered, or "Sans dossier" when folders are present.
     *
     * @param  Collection<int, self>  $categories
     * @return Collection<int, array{label: string, categories: Collection<int, self>}>
     */
    public static function groupedForMatchSelect(Collection $categories, ?string $unfiledLabel = null): Collection
    {
        $hasFolders = $categories->contains(fn (self $category) => $category->folder_id !== null);
        $fallback = $unfiledLabel ?? __('messages.expense_categories');

        return $categories
            ->groupBy(fn (self $category) => $category->folder_id ?? 'unfiled')
            ->map(function (Collection $group) use ($hasFolders, $fallback) {
                $folder = $group->first()?->folder;

                return [
                    'label' => $folder?->name
                        ?? ($hasFolders
                            ? __('messages.expense_category_folder_none')
                            : $fallback),
                    'categories' => $group->values(),
                ];
            })
            ->values();
    }

    public static function nextSortOrder(int $companyId, ?int $folderId): int
    {
        return SiblingOrder::next(
            static::query()
                ->where('company_id', $companyId)
                ->when(
                    $folderId === null,
                    fn (Builder $query) => $query->whereNull('folder_id'),
                    fn (Builder $query) => $query->where('folder_id', $folderId)
                )
        );
    }

    public function move(string $direction): bool
    {
        return SiblingOrder::move($this, $this->siblingQuery(), $direction);
    }

    public static function rememberForCompany(int $companyId, ?string $name): ?string
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '') {
            return null;
        }

        $existing = static::query()
            ->where('company_id', $companyId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($trimmed)])
            ->first();

        if ($existing) {
            return $existing->name;
        }

        static::create([
            'company_id' => $companyId,
            'folder_id' => null,
            'name' => $trimmed,
            'is_credit' => false,
            'sort_order' => static::nextSortOrder($companyId, null),
        ]);

        return $trimmed;
    }

    /**
     * @param  Collection<int, self>  $categories
     * @return array{debit: Collection<int, self>, credit: Collection<int, self>}
     */
    public static function partitionByKind(Collection $categories): array
    {
        return [
            'debit' => $categories->filter(fn (self $category) => $category->isDebit())->values(),
            'credit' => $categories->filter(fn (self $category) => $category->isCredit())->values(),
        ];
    }

    private function siblingQuery(): Builder
    {
        return static::query()
            ->where('company_id', $this->company_id)
            ->where('folder_id', $this->folder_id)
            ->where('is_credit', $this->isCredit())
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
