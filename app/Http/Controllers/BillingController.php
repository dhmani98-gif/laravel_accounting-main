<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Support\SaaS\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class BillingController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
    ) {
    }

    public function index(Request $request): View
    {
        $this->subscriptions->ensureDefaultPlansSeeded();
        $company = Company::findOrFail((int) $request->user()->company_id);

        return view('billing.index', [
            'company' => $company,
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'subscription' => $this->subscriptions->currentSubscription($company),
            'usage' => $this->subscriptions->usageSummary($company),
            'invoices' => SubscriptionInvoice::query()
                ->where('company_id', $company->id)
                ->orderByDesc('id')
                ->limit(20)
                ->get(),
        ]);
    }

    public function subscribeWeb(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plan_code' => ['required', 'string', 'max:40'],
            'billing_cycle' => ['required', 'in:monthly,annual'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['nullable', 'in:bank_transfer,moyasar,manual'],
            'payment_reference' => ['nullable', 'string', 'max:160'],
        ]);

        $company = Company::findOrFail((int) $request->user()->company_id);
        $paymentMethod = $validated['payment_method'] ?? 'bank_transfer';

        try {
            $result = $this->subscriptions->subscribe(
                company: $company,
                planCode: $validated['plan_code'],
                billingCycle: $validated['billing_cycle'],
                couponCode: $validated['coupon_code'] ?? null,
                paymentMethod: $paymentMethod,
                paymentReference: $validated['payment_reference'] ?? null,
                markPaid: $paymentMethod !== 'bank_transfer',
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['coupon_code' => $e->getMessage()])->withInput();
        }

        $msg = $result['invoice']->status === 'paid'
            ? 'تم تفعيل اشتراكك بنجاح وإصدار فاتورة الاشتراك رقم ' . $result['invoice']->invoice_number
            : 'تم تسجيل طلب الاشتراك بنجاح (فاتورة رقم ' . $result['invoice']->invoice_number . ') وبانتظار تأكيد التحويل البنكي.';

        return redirect()->route('billing.index')->with('success', $msg);
    }

    public function cancelWeb(Request $request): RedirectResponse
    {
        $company = Company::findOrFail((int) $request->user()->company_id);
        $this->subscriptions->cancelSubscription($company);

        return redirect()->route('billing.index')->with('warning', 'تم إلغاء الاشتراك الحالي.');
    }

    public function apiPlans(): JsonResponse
    {
        $this->subscriptions->ensureDefaultPlansSeeded();

        return response()->json([
            'data' => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function apiCurrent(Request $request): JsonResponse
    {
        $this->subscriptions->ensureDefaultPlansSeeded();
        $company = Company::findOrFail((int) $request->user()->company_id);
        $subscription = $this->subscriptions->currentSubscription($company);

        return response()->json([
            'data' => [
                'subscription' => $subscription ? [
                    'id' => $subscription->id,
                    'plan_code' => $subscription->plan?->code,
                    'plan_name' => $subscription->plan?->name_ar ?: $subscription->plan?->name,
                    'billing_cycle' => $subscription->billing_cycle,
                    'status' => $subscription->status,
                    'effective_status' => $subscription->effectiveStatus(),
                    'days_remaining' => $subscription->daysRemaining(),
                    'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                    'ends_at' => $subscription->ends_at?->toIso8601String(),
                    'features' => $subscription->plan?->features ?? [],
                    'limits' => $subscription->plan?->limits ?? [],
                ] : null,
                'usage' => $this->subscriptions->usageSummary($company),
            ],
        ]);
    }

    public function apiSubscribe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_code' => ['required', 'string', 'max:40'],
            'billing_cycle' => ['required', 'in:monthly,annual'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['nullable', 'in:bank_transfer,moyasar,manual'],
            'payment_reference' => ['nullable', 'string', 'max:160'],
            'mark_paid' => ['nullable', 'boolean'],
        ]);

        $company = Company::findOrFail((int) $request->user()->company_id);
        $paymentMethod = $validated['payment_method'] ?? 'manual';

        try {
            $result = $this->subscriptions->subscribe(
                company: $company,
                planCode: $validated['plan_code'],
                billingCycle: $validated['billing_cycle'],
                couponCode: $validated['coupon_code'] ?? null,
                paymentMethod: $paymentMethod,
                paymentReference: $validated['payment_reference'] ?? null,
                markPaid: (bool) ($validated['mark_paid'] ?? ($paymentMethod !== 'bank_transfer')),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'data' => [
                'subscription' => $result['subscription'],
                'invoice' => $result['invoice'],
            ],
        ], Response::HTTP_CREATED);
    }

    public function apiCancel(Request $request): JsonResponse
    {
        $company = Company::findOrFail((int) $request->user()->company_id);
        $subscription = $this->subscriptions->cancelSubscription($company);

        return response()->json(['data' => $subscription]);
    }
}
