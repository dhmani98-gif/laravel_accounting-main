<?php

declare(strict_types=1);

namespace App\Support\SaaS;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubscriptionService
{
    public function ensureDefaultPlansSeeded(): void
    {
        if (SubscriptionPlan::query()->count() === 0) {
            (new SubscriptionPlanSeeder())->run();
        }
    }

    /**
     * Start a free trial subscription for a newly registered company.
     */
    public function startTrialForCompany(Company $company, ?string $planCode = null): CompanySubscription
    {
        $this->ensureDefaultPlansSeeded();

        $code = $planCode ?: (string) config('saas.default_trial_plan', 'growth');
        $plan = SubscriptionPlan::query()->where('code', $code)->first()
            ?? SubscriptionPlan::query()->orderBy('sort_order')->firstOrFail();

        $trialDays = (int) ($plan->trial_days ?: config('saas.trial_days', 14));
        $graceDays = (int) config('saas.grace_period_days', 5);
        $now = now();
        $trialEnd = $now->copy()->addDays($trialDays);

        $subscription = CompanySubscription::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'trial',
            'price_amount' => 0,
            'discount_amount' => 0,
            'currency' => $plan->currency,
            'payment_method' => 'trial',
            'trial_ends_at' => $trialEnd,
            'starts_at' => $now,
            'ends_at' => $trialEnd,
            'grace_ends_at' => $trialEnd->copy()->addDays($graceDays),
        ]);

        $this->syncCompanyColumns($company, $plan->code, 'trial', $now, $trialEnd);

        return $subscription->load('plan');
    }

    /**
     * Get the latest subscription for a company.
     */
    public function currentSubscription(Company $company): ?CompanySubscription
    {
        return CompanySubscription::query()
            ->with('plan')
            ->where('company_id', $company->id)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Check whether the company's current plan allows a given SaaS feature.
     */
    public function canUseFeature(Company $company, string $feature): bool
    {
        $subscription = $this->currentSubscription($company);

        // Legacy companies without an explicit subscription row remain accessible unless marked expired.
        if (! $subscription) {
            return ($company->subscription_status ?? 'trial') !== 'expired';
        }

        if (! $subscription->allowsAccess()) {
            return false;
        }

        return (bool) $subscription->plan?->hasFeature($feature);
    }

    /**
     * Check quota for a countable resource: max_users | max_branches | max_monthly_invoices.
     *
     * @return array{allowed: bool, current: int, limit: ?int, message: ?string}
     */
    public function checkQuota(Company $company, string $metric): array
    {
        $subscription = $this->currentSubscription($company);
        $current = $this->currentUsageCount($company, $metric);

        if (! $subscription) {
            return ['allowed' => true, 'current' => $current, 'limit' => null, 'message' => null];
        }

        if (! $subscription->allowsAccess()) {
            return [
                'allowed' => false,
                'current' => $current,
                'limit' => 0,
                'message' => 'انتهت صلاحية الاشتراك الحالي. يرجى تجديد الباقة للمتابعة.',
            ];
        }

        $limit = $subscription->plan?->limitFor($metric);
        if ($limit === null) {
            return ['allowed' => true, 'current' => $current, 'limit' => null, 'message' => null];
        }

        $allowed = $current < $limit;

        return [
            'allowed' => $allowed,
            'current' => $current,
            'limit' => $limit,
            'message' => $allowed ? null : "تم بلوغ الحد الأقصى المسموح به في باقتك الحالية ({$current}/{$limit}). يرجى الترقية إلى باقة أعلى.",
        ];
    }

    /**
     * @return array<string, array{current: int, limit: ?int, percent: int}>
     */
    public function usageSummary(Company $company): array
    {
        $subscription = $this->currentSubscription($company);
        $plan = $subscription?->plan;

        $summary = [];
        foreach (['max_users', 'max_branches', 'max_monthly_invoices'] as $metric) {
            $current = $this->currentUsageCount($company, $metric);
            $limit = $plan?->limitFor($metric);
            $percent = ($limit !== null && $limit > 0)
                ? min(100, (int) round(($current / $limit) * 100))
                : 0;

            $summary[$metric] = [
                'current' => $current,
                'limit' => $limit,
                'percent' => $percent,
            ];
        }

        return $summary;
    }

    /**
     * Subscribe or upgrade a company to a paid plan, applying optional coupon and 15% Saudi VAT.
     *
     * @return array{subscription: CompanySubscription, invoice: SubscriptionInvoice}
     */
    public function subscribe(
        Company $company,
        string $planCode,
        string $billingCycle = 'monthly',
        ?string $couponCode = null,
        string $paymentMethod = 'bank_transfer',
        ?string $paymentReference = null,
        bool $markPaid = true,
    ): array {
        $this->ensureDefaultPlansSeeded();

        if (! in_array($billingCycle, ['monthly', 'annual'], true)) {
            throw new InvalidArgumentException('Billing cycle must be monthly or annual.');
        }

        if (! in_array($paymentMethod, ['bank_transfer', 'moyasar', 'manual'], true)) {
            throw new InvalidArgumentException('Unsupported payment method.');
        }

        $plan = SubscriptionPlan::query()
            ->where('code', $planCode)
            ->where('is_active', true)
            ->first();

        if (! $plan) {
            throw new InvalidArgumentException('Selected subscription plan is not available.');
        }

        return DB::transaction(function () use ($company, $plan, $billingCycle, $couponCode, $paymentMethod, $paymentReference, $markPaid): array {
            $subtotal = $plan->priceForCycle($billingCycle);
            $discount = '0.00';
            $appliedCouponCode = null;

            if ($couponCode !== null && trim($couponCode) !== '') {
                $normalizedCode = strtoupper(trim($couponCode));
                $coupon = DB::table('subscription_coupons')
                    ->where('code', $normalizedCode)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $coupon) {
                    throw new InvalidArgumentException('كود الخصم غير صالح أو غير مفعّل.');
                }
                if ($coupon->expires_at && now()->gt($coupon->expires_at)) {
                    throw new InvalidArgumentException('انتهت صلاحية كود الخصم.');
                }
                if ($coupon->max_redemptions !== null && (int) $coupon->times_redeemed >= (int) $coupon->max_redemptions) {
                    throw new InvalidArgumentException('تم استنفاد الحد الأقصى لاستخدام كود الخصم.');
                }

                $discount = $coupon->discount_type === 'percent'
                    ? bcdiv(bcmul($subtotal, number_format((float) $coupon->discount_value, 2, '.', ''), 4), '100', 2)
                    : number_format((float) $coupon->discount_value, 2, '.', '');

                if (bccomp($discount, $subtotal, 2) > 0) {
                    $discount = $subtotal;
                }

                DB::table('subscription_coupons')
                    ->where('id', $coupon->id)
                    ->increment('times_redeemed');

                $appliedCouponCode = $normalizedCode;
            }

            $taxable = bcsub($subtotal, $discount, 2);
            $vatRate = number_format((float) config('saas.vat_rate', 15.0), 2, '.', '');
            $vatAmount = bcdiv(bcmul($taxable, $vatRate, 4), '100', 2);
            $total = bcadd($taxable, $vatAmount, 2);

            $now = now();
            $endsAt = $billingCycle === 'annual' ? $now->copy()->addYear() : $now->copy()->addMonth();
            $graceDays = (int) config('saas.grace_period_days', 5);

            // Close any previous active/trial subscriptions
            CompanySubscription::query()
                ->where('company_id', $company->id)
                ->whereIn('status', ['trial', 'active', 'past_due'])
                ->update(['status' => 'cancelled', 'cancelled_at' => $now]);

            $subStatus = $markPaid ? 'active' : 'past_due';

            $subscription = CompanySubscription::create([
                'company_id' => $company->id,
                'plan_id' => $plan->id,
                'billing_cycle' => $billingCycle,
                'status' => $subStatus,
                'price_amount' => $taxable,
                'discount_amount' => $discount,
                'currency' => $plan->currency,
                'coupon_code' => $appliedCouponCode,
                'payment_method' => $paymentMethod,
                'external_reference' => $paymentReference,
                'starts_at' => $now,
                'ends_at' => $endsAt,
                'grace_ends_at' => $endsAt->copy()->addDays($graceDays),
            ]);

            $invoiceSeq = SubscriptionInvoice::query()->count() + 1;
            $invoiceNumber = sprintf('SUB-%s-%05d', $now->format('Y'), $invoiceSeq);

            $invoice = SubscriptionInvoice::create([
                'company_id' => $company->id,
                'company_subscription_id' => $subscription->id,
                'invoice_number' => $invoiceNumber,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'vat_amount' => $vatAmount,
                'total' => $total,
                'currency' => $plan->currency,
                'status' => $markPaid ? 'paid' : 'pending',
                'payment_method' => $paymentMethod,
                'payment_reference' => $paymentReference,
                'paid_at' => $markPaid ? $now : null,
                'notes' => $markPaid ? null : 'بانتظار تأكيد التحويل البنكي.',
            ]);

            $this->syncCompanyColumns($company, $plan->code, $subStatus, $now, $endsAt);

            return [
                'subscription' => $subscription->load('plan'),
                'invoice' => $invoice,
            ];
        });
    }

    public function cancelSubscription(Company $company): ?CompanySubscription
    {
        $subscription = $this->currentSubscription($company);
        if (! $subscription) {
            return null;
        }

        $subscription->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);

        $company->update([
            'subscription_status' => 'cancelled',
        ]);

        return $subscription->fresh('plan');
    }

    private function currentUsageCount(Company $company, string $metric): int
    {
        return match ($metric) {
            'max_users' => (int) DB::table('users')
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->count(),
            'max_branches' => (int) DB::table('branches')
                ->where('company_id', $company->id)
                ->count(),
            'max_monthly_invoices' => (int) DB::table('invoices')
                ->where('company_id', $company->id)
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
            default => 0,
        };
    }

    private function syncCompanyColumns(Company $company, string $planCode, string $status, $startsAt, $endsAt): void
    {
        $company->forceFill([
            'subscription_plan' => $planCode,
            'subscription_status' => $status,
            'subscription_start' => $startsAt,
            'subscription_end' => $endsAt,
        ])->save();
    }
}
