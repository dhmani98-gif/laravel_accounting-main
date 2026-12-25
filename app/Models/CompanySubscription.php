<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanySubscription extends Model
{
    protected $fillable = [
        'company_id',
        'plan_id',
        'billing_cycle',
        'status',
        'price_amount',
        'discount_amount',
        'currency',
        'coupon_code',
        'payment_method',
        'external_reference',
        'trial_ends_at',
        'starts_at',
        'ends_at',
        'grace_ends_at',
        'cancelled_at',
    ];

    protected $casts = [
        'price_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'trial_ends_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'grace_ends_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    public function effectiveStatus(): string
    {
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }

        $now = now();

        if ($this->status === 'trial') {
            if ($this->trial_ends_at && $now->gt($this->trial_ends_at)) {
                if ($this->grace_ends_at && $now->lte($this->grace_ends_at)) {
                    return 'grace_period';
                }

                return 'expired';
            }

            return 'trial';
        }

        if ($this->status === 'active') {
            if ($this->ends_at && $now->gt($this->ends_at)) {
                if ($this->grace_ends_at && $now->lte($this->grace_ends_at)) {
                    return 'grace_period';
                }

                return 'expired';
            }

            return 'active';
        }

        if ($this->status === 'past_due' && $this->grace_ends_at && $now->lte($this->grace_ends_at)) {
            return 'grace_period';
        }

        return 'expired';
    }

    public function allowsAccess(): bool
    {
        return in_array($this->effectiveStatus(), ['trial', 'active', 'grace_period'], true);
    }

    public function daysRemaining(): int
    {
        $target = $this->status === 'trial' ? $this->trial_ends_at : $this->ends_at;
        if (! $target) {
            return 0;
        }

        return max(0, (int) now()->diffInDays($target, false));
    }
}
