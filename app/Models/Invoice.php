<?php

namespace App\Models;

use App\Enums\ElectronicInvoiceStatus;
use App\Http\Utility\Tools;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Invoice extends Model
{
    use HasFactory;

    /**
     * Indicates if the model's ID is auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The primary key associated with the table.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * The data type of the primary key ID.
     *
     * @var string
     */
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'description',
        'comment',
        'bonus_label',
        'bonus_amount',
        'bill_date',
        'amount',
        'paid_at',
        'company_id',
        'school_id',
        'course_id',
        'electronic_invoice_status',
        'pdp_reference',
        'electronic_status_at',
        'rejection_reason',
    ];

    protected $casts = [
        'electronic_invoice_status' => ElectronicInvoiceStatus::class,
        'electronic_status_at' => 'datetime',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bankReconciliation(): MorphOne
    {
        return $this->morphOne(BankReconciliation::class, 'reconcilable');
    }

    // accéder aux sessions de cours liées
    public function plannings()
    {
        return $this->hasMany(Planning::class);
    }

    public function electronicStatusLabel(): string
    {
        return $this->electronic_invoice_status?->label()
            ?? ElectronicInvoiceStatus::Draft->label();
    }

    public function canSubmitElectronic(): bool
    {
        return $this->paid_at === null
            && $this->electronic_invoice_status === ElectronicInvoiceStatus::Ready;
    }

    /**
     * Last id in the company numbering series (same order as InvoiceService::calculateNextInvoiceId).
     */
    public static function latestIdForCompany(?int $companyId): ?string
    {
        if (! $companyId) {
            return null;
        }

        $id = static::query()
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->value('id');

        return $id !== null && $id !== '' ? (string) $id : null;
    }

    public function isLastInNumberingSeries(?string $latestId = null): bool
    {
        $latestId ??= static::latestIdForCompany($this->company_id !== null ? (int) $this->company_id : null);

        return $latestId !== null && (string) $this->id === (string) $latestId;
    }

    /** Unpaid and last in the company series: the only invoice that may still be edited or deleted. */
    public function canAlterDocument(?string $latestId = null): bool
    {
        return $this->paid_at === null && $this->isLastInNumberingSeries($latestId);
    }

    public function alterationLockMessage(?string $latestId = null): ?string
    {
        if ($this->canAlterDocument($latestId)) {
            return null;
        }

        if ($this->paid_at) {
            return (string) __('messages.invoice_paid_locked');
        }

        return (string) __('messages.invoice_series_locked');
    }

    /** @var array<string, float|null> */
    protected static array $planningTotalHtCache = [];

    /** Grand total TTC: sessions (`invoices.amount`) + prime hors cours. */
    public function amountTtc(): float
    {
        return round($this->sessionAmountTtc() + $this->bonusAmountTtc(), 2);
    }

    /** Grand total HT: sessions + prime hors cours. */
    public function amountHt(): float
    {
        return round($this->sessionAmountHt() + $this->bonusAmountHt(), 2);
    }

    /** Session / on-demand TTC stored in `invoices.amount` (prime excluded). */
    public function sessionAmountTtc(): float
    {
        $amount = (float) $this->amount;

        if ($this->amountStoredAsHt()) {
            return round($amount * 1.2, 2);
        }

        return round($amount, 2);
    }

    /** Session / on-demand HT derived from `invoices.amount` (prime excluded). */
    public function sessionAmountHt(): float
    {
        $amount = (float) $this->amount;

        if ($this->amountStoredAsHt()) {
            return round($amount, 2);
        }

        return Tools::amountHtFromTtc($amount);
    }

    public function hasBonus(): bool
    {
        return $this->bonusAmountTtc() > 0;
    }

    public function bonusLabel(): string
    {
        $label = trim((string) ($this->bonus_label ?? ''));

        return $label !== '' ? $label : (string) __('messages.invoice_bonus_default_label');
    }

    /** Prime TTC stored in `invoices.bonus_amount` (same basis as `invoices.amount`). */
    public function bonusAmountTtc(): float
    {
        $amount = round((float) ($this->bonus_amount ?? 0), 2);

        return $amount > 0 ? $amount : 0.0;
    }

    public function bonusAmountHt(): float
    {
        $ttc = $this->bonusAmountTtc();

        return $ttc > 0 ? Tools::amountHtFromTtc($ttc) : 0.0;
    }

    public function hasLinkedSessions(): bool
    {
        $this->loadMissing('company');
        $invoiceName = ($this->company?->bill_prefix ?? '').$this->id;

        return Planning::query()->where('invoice_id', $invoiceName)->exists();
    }

    /**
     * Certaines factures ont été enregistrées en HT (fallback planning, édition « gain »).
     */
    public function amountStoredAsHt(): bool
    {
        $amount = round((float) $this->amount, 2);
        if ($amount <= 0) {
            return false;
        }

        $planningHt = $this->resolvePlanningTotalHt();
        if ($planningHt !== null && abs($amount - $planningHt) < 0.02) {
            return true;
        }

        return false;
    }

    protected function resolvePlanningTotalHt(): ?float
    {
        if (! $this->school_id || ! $this->bill_date) {
            return null;
        }

        $key = (string) $this->id;
        if (array_key_exists($key, self::$planningTotalHtCache)) {
            return self::$planningTotalHtCache[$key];
        }

        // Treasury / school lists join `schools.name as school`, so $this->school is a
        // string. Nested loadMissing('school.company') then calls relationLoaded() on it.
        // The prefix lives on invoices.company_id, same as hasLinkedSessions().
        $this->loadMissing('company');
        if (! $this->company) {
            self::$planningTotalHtCache[$key] = null;

            return null;
        }

        $date = Carbon::parse($this->bill_date);
        $invoiceName = ($this->company->bill_prefix ?? '').$this->id;

        [, $ht] = Tools::getInvoiceDetails(
            $this->school_id,
            $date->month,
            $date->year,
            $invoiceName,
            false,
            $this->course_id ? (int) $this->course_id : null
        );

        $ht = round((float) $ht, 2);
        self::$planningTotalHtCache[$key] = $ht > 0 ? $ht : null;

        return self::$planningTotalHtCache[$key];
    }

    public static function getAmount($year)
    {
        return Invoice::where('created_at', '>', "$year-01-01")->where('created_at', '<', "$year-12-31")->sum('amount');
    }

    public static function getPayedAmount($year)
    {
        return Invoice::where('created_at', '>', "$year-01-01")->where('created_at', '<', "$year-12-31")
            ->where('paid_at', '>', "$year-01-01")->where('paid_at', '<', "$year-12-31")
            ->sum('amount');
    }

    public static function getCount($year)
    {
        return Invoice::where('created_at', '>', "$year-01-01")->where('created_at', '<', "$year-12-31")->count();
    }
}
