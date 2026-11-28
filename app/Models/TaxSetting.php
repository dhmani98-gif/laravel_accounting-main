<?php

namespace App\Models;
use App\Models\Concerns\BelongsToCompany;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxSetting extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'tax_name',
        'tax_name_ar',
        'tax_type',
        'country_code',
        'region_code',
        'rate',
        'is_default',
        'effective_from',
        'effective_to',
        'account_id',
        'company_id',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'is_default' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function scopeEffectiveOn(
        Builder $query,
        string $countryCode,
        ?string $regionCode = null,
        ?string $date = null,
    ): Builder {
        $date ??= now()->toDateString();

        return $query
            ->where('country_code', strtoupper($countryCode))
            ->where(function (Builder $query) use ($regionCode): void {
                $query->whereNull('region_code');

                if ($regionCode !== null) {
                    $query->orWhere('region_code', $regionCode);
                }
            })
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
            })
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            })
            ->orderByRaw('CASE WHEN region_code IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('effective_from');
    }

    public function getNameAttribute(): string
    {
        return $this->tax_name_ar ?: ($this->tax_name ?: 'إعداد ضريبي');
    }
}
