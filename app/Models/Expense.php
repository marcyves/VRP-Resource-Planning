<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Expense extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'expense_report_id',
        'expense_date',
        'payment_date',
        'label',
        'vendor',
        'amount',
        'tax_amount',
        'vat_non_recoverable',
        'category',
        'payment_method',
        'is_recurring',
        'recurring_frequency',
        'recurring_until',
        'notes',
    ];

    protected $casts = [
        'vat_non_recoverable' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ExpenseReport::class, 'expense_report_id');
    }

    public function bankReconciliation(): MorphOne
    {
        return $this->morphOne(BankReconciliation::class, 'reconcilable');
    }

    public function taxRate(): float
    {
        return (float) ($this->tax_amount ?? 20);
    }

    public function vatIsNonRecoverable(): bool
    {
        return (bool) $this->vat_non_recoverable;
    }

    public function amountTtc(): float
    {
        return round((float) $this->amount, 2);
    }

    /** HT for reports: TTC when VAT is not recoverable. */
    public function amountHt(): float
    {
        if ($this->vatIsNonRecoverable()) {
            return $this->amountTtc();
        }

        $rate = $this->taxRate();
        if ($rate <= 0) {
            return $this->amountTtc();
        }

        return round($this->amountTtc() / (1 + ($rate / 100)), 2);
    }
}
