<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'name_ar',
        'description',
        'description_ar',
        'currency',
        'monthly_price',
        'annual_price',
        'trial_days',
        'limits',
        'features',
        'is_active',
        'is_featured',
        'sort_order',
    ];

    protected $casts = [
        'monthly_price' => 'decimal:2',
        'annual_price' => 'decimal:2',
        'trial_days' => 'integer',
        'limits' => 'array',
        'features' => 'array',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function hasFeature(string $feature): bool
    {
        return (bool) (($this->features ?? [])[$feature] ?? false);
    }

    public function limitFor(string $metric): ?int
    {
        $value = ($this->limits ?? [])[$metric] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function priceForCycle(string $cycle): string
    {
        return $cycle === 'annual'
            ? number_format((float) $this->annual_price, 2, '.', '')
            : number_format((float) $this->monthly_price, 2, '.', '');
    }
}
