<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\SaaS\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlanFeature
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
    ) {
    }

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();
        if (! $user || ! $user->company_id) {
            return $next($request);
        }

        $company = $user->relationLoaded('company') ? $user->company : Company::find($user->company_id);
        if (! $company) {
            return $next($request);
        }

        if (! $this->subscriptions->canUseFeature($company, $feature)) {
            $message = 'هذه الميزة غير متوفرة في باقتك الحالية. يرجى الترقية إلى باقة النمو أو الأعمال.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => $message,
                    'required_feature' => $feature,
                    'upgrade_url' => route('billing.index'),
                ], Response::HTTP_PAYMENT_REQUIRED);
            }

            return redirect()->route('billing.index')->with('warning', $message);
        }

        return $next($request);
    }
}
