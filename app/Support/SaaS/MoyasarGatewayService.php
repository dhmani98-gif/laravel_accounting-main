<?php

declare(strict_types=1);

namespace App\Support\SaaS;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\SubscriptionInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MoyasarGatewayService
{
    /**
     * Fetch a payment directly from Moyasar's REST API to verify status & amount server-side.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function fetchPayment(string $paymentId): array
    {
        $secretKey = (string) config('moyasar.secret_key', '');
        if ($secretKey === '') {
            throw new RuntimeException('Moyasar secret key is not configured.');
        }

        $url = config('moyasar.base_url', 'https://api.moyasar.com/v1') . '/payments/' . urlencode($paymentId);

        $response = Http::timeout((int) config('moyasar.timeout', 20))
            ->withBasicAuth($secretKey, '')
            ->acceptJson()
            ->get($url);

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'body' => is_array($response->json()) ? $response->json() : [],
        ];
    }

    public function verifyWebhookSecret(?string $providedSecret): bool
    {
        $expected = (string) config('moyasar.webhook_secret', '');
        if ($expected === '' || ! is_string($providedSecret) || $providedSecret === '') {
            return false;
        }

        return hash_equals($expected, $providedSecret);
    }

    /**
     * Record a Moyasar payment transaction and activate the linked subscription if paid & amount matches.
     *
     * @param  array<string, mixed>  $payment
     * @return array{activated: bool, status: string, message: string}
     */
    public function processPaymentForInvoice(SubscriptionInvoice $invoice, array $payment): array
    {
        $paymentId = (string) ($payment['id'] ?? '');
        if ($paymentId === '') {
            return ['activated' => false, 'status' => 'failed', 'message' => 'Missing payment ID from gateway.'];
        }

        $gatewayStatus = strtolower((string) ($payment['status'] ?? 'failed'));
        $amountHalalas = (int) ($payment['amount'] ?? 0);
        $expectedHalalas = (int) round(((float) $invoice->total) * 100);
        $source = is_array($payment['source'] ?? null) ? $payment['source'] : [];
        $methodType = (string) ($source['type'] ?? 'creditcard');
        $cardBrand = isset($source['company']) ? (string) $source['company'] : null;
        $cardNumber = isset($source['number']) ? (string) $source['number'] : '';
        $cardLast4 = strlen($cardNumber) >= 4 ? substr($cardNumber, -4) : null;
        $failureReason = $gatewayStatus !== 'paid'
            ? (string) ($source['message'] ?? $payment['description'] ?? 'Payment was not completed.')
            : null;

        if ($gatewayStatus === 'paid' && $amountHalalas !== $expectedHalalas) {
            $gatewayStatus = 'failed';
            $failureReason = sprintf('Amount mismatch: expected %d halalas, received %d.', $expectedHalalas, $amountHalalas);
        }

        $now = now();

        DB::transaction(function () use (
            $invoice,
            $paymentId,
            $amountHalalas,
            $gatewayStatus,
            $methodType,
            $cardBrand,
            $cardLast4,
            $failureReason,
            $payment,
            $now
        ): void {
            DB::table('payment_transactions')->updateOrInsert(
                ['external_payment_id' => $paymentId],
                [
                    'company_id' => $invoice->company_id,
                    'subscription_invoice_id' => $invoice->id,
                    'provider' => 'moyasar',
                    'amount_halalas' => $amountHalalas,
                    'amount' => number_format($amountHalalas / 100, 2, '.', ''),
                    'currency' => strtoupper((string) ($payment['currency'] ?? $invoice->currency ?? 'SAR')),
                    'status' => $gatewayStatus,
                    'payment_method_type' => $methodType,
                    'card_brand' => $cardBrand,
                    'card_last4' => $cardLast4,
                    'failure_reason' => $failureReason,
                    'gateway_payload' => json_encode($payment, JSON_THROW_ON_ERROR),
                    'paid_at' => $gatewayStatus === 'paid' ? $now : null,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );

            if ($gatewayStatus === 'paid') {
                $invoice->forceFill([
                    'status' => 'paid',
                    'payment_method' => 'moyasar',
                    'payment_reference' => $paymentId,
                    'paid_at' => $now,
                ])->save();

                $subscription = CompanySubscription::with('plan')->find($invoice->company_subscription_id);
                if ($subscription) {
                    $subscription->forceFill([
                        'status' => 'active',
                        'payment_method' => 'moyasar',
                        'external_reference' => $paymentId,
                    ])->save();

                    Company::query()->where('id', $invoice->company_id)->update([
                        'subscription_plan' => $subscription->plan?->code ?? 'growth',
                        'subscription_status' => 'active',
                        'subscription_start' => $subscription->starts_at ?? $now,
                        'subscription_end' => $subscription->ends_at,
                    ]);
                }
            } elseif ($gatewayStatus === 'failed') {
                $invoice->forceFill([
                    'status' => 'failed',
                    'notes' => $failureReason,
                ])->save();
            }
        });

        return [
            'activated' => $gatewayStatus === 'paid',
            'status' => $gatewayStatus,
            'message' => $gatewayStatus === 'paid'
                ? 'تم تأكيد الدفع وتفعيل اشتراكك بنجاح.'
                : ($failureReason ?: 'لم تكتمل عملية الدفع.'),
        ];
    }

    /**
     * Idempotently handle an incoming Moyasar webhook event.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, duplicate: bool, status: string, message: string}
     */
    public function handleWebhook(array $payload): array
    {
        $eventId = (string) ($payload['id'] ?? ($payload['data']['id'] ?? ''));
        $eventType = (string) ($payload['type'] ?? 'payment_paid');
        $paymentData = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if ($eventId === '' || empty($paymentData['id'])) {
            return ['ok' => false, 'duplicate' => false, 'status' => 'ignored', 'message' => 'Missing event or payment ID.'];
        }

        $existing = DB::table('webhook_events')
            ->where('provider', 'moyasar')
            ->where('event_id', $eventId)
            ->first();

        if ($existing && $existing->status === 'processed') {
            return ['ok' => true, 'duplicate' => true, 'status' => 'processed', 'message' => 'Webhook already processed.'];
        }

        $now = now();
        if (! $existing) {
            DB::table('webhook_events')->insert([
                'provider' => 'moyasar',
                'event_id' => $eventId,
                'event_type' => $eventType,
                'status' => 'received',
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $invoiceNumber = (string) ($paymentData['metadata']['invoice_number'] ?? '');
        $invoiceId = isset($paymentData['metadata']['subscription_invoice_id'])
            ? (int) $paymentData['metadata']['subscription_invoice_id']
            : null;

        $invoice = $invoiceId
            ? SubscriptionInvoice::find($invoiceId)
            : ($invoiceNumber !== '' ? SubscriptionInvoice::query()->where('invoice_number', $invoiceNumber)->first() : null);

        if (! $invoice) {
            DB::table('webhook_events')
                ->where('provider', 'moyasar')
                ->where('event_id', $eventId)
                ->update(['status' => 'ignored', 'error_message' => 'Matching subscription invoice not found.', 'processed_at' => now(), 'updated_at' => now()]);

            return ['ok' => true, 'duplicate' => false, 'status' => 'ignored', 'message' => 'No matching subscription invoice.'];
        }

        $result = $this->processPaymentForInvoice($invoice, $paymentData);

        DB::table('webhook_events')
            ->where('provider', 'moyasar')
            ->where('event_id', $eventId)
            ->update([
                'status' => 'processed',
                'processed_at' => now(),
                'updated_at' => now(),
            ]);

        return [
            'ok' => true,
            'duplicate' => false,
            'status' => $result['status'],
            'message' => $result['message'],
        ];
    }
}
