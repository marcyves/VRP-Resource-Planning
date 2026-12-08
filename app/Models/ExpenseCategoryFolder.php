<?php

namespace App\Models;

use App\Support\SiblingOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategoryFolder extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(ExpenseCategory::class, 'folder_id')
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    public static function nextSortOrder(int $companyId): int
    {
        return SiblingOrder::next(
            static::query()->where('company_id', $companyId)
        );
    }

    public function move(string $direction): bool
    {
        return SiblingOrder::move($this, $this->siblingQuery(), $direction);
    }

    private function siblingQuery(): Builder
    {
        return static::query()
            ->where('company_id', $this->company_id)
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
