<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder): void {
            $companyId = app(CompanyContext::class)->id();

            if ($companyId === null) {
                return;
            }

            $table = $builder->getModel()->getTable();
            $builder->where($table . '.company_id', $companyId);
        });
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query
            ->withoutGlobalScope('company')
            ->where($query->getModel()->getTable() . '.company_id', $companyId);
    }
}
