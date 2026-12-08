<?php

namespace App\Models;

use App\Support\TerminologyLocale;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Collection;

class ExpenseReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'year',
        'month',
        'status',
        'submitted_at',
        'reimbursed_at',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function bankReconciliation(): MorphOne
    {
        return $this->morphOne(BankReconciliation::class, 'reconcilable');
    }

    public function periodLabel(): string
    {
        return ucfirst(Carbon::create((int) $this->year, (int) $this->month, 1)
            ->locale(TerminologyLocale::normalizeBaseLocale(app()->getLocale()))
            ->translatedFormat('F Y'));
    }

    /**
     * Unique Dépenses catalog names on this report (`expenses.category`).
     *
     * @return Collection<int, string>
     */
    public function categoryNames(): Collection
    {
        $source = $this->relationLoaded('expenses')
            ? $this->expenses
            : $this->expenses()->get(['id', 'expense_report_id', 'category']);

        return $source
            ->pluck('category')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->sort(fn ($a, $b) => strcasecmp((string) $a, (string) $b))
            ->values();
    }

    public function categorySummary(): string
    {
        return $this->categoryNames()->implode(', ');
    }
}
