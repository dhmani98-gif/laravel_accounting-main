<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SubscriptionInvoice;
use App\Support\SaaS\MoyasarGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class MoyasarWebhookController extends Controller
{
    public function __construct(
        private readonly MoyasarGatewayService $moyasar,
    ) {
    }

    /**
     * Customer redirect callback after completing Moyasar Mada / Apple Pay / Card payment.
     */
    public function callback(Request $request): RedirectResponse
    {
        $paymentId = $request->string('id')->toString();
        $invoiceNumber = $request->string('invoice')->toString();

        if ($paymentId === '' || $invoiceNumber === '') {
            return redirect()->route('billing.index')->with('error', 'بيانات استجابة بوابة الدفع غير مكتملة.');
        }

        $invoice = SubscriptionInvoice::query()
            ->where('company_id', (int) $request->user()->company_id)
            ->where('invoice_number', $invoiceNumber)
            ->first();

        if (! $invoice) {
            return redirect()->route('billing.index')->with('error', 'لم يتم العثور على فاتورة الاشتراك.');
        }

        try {
            $fetched = $this->moyasar->fetchPayment($paymentId);
        } catch (RuntimeException $e) {
            return redirect()->route('billing.index')->with('error', $e->getMessage());
        }

        if (! $fetched['ok']) {
            return redirect()->route('billing.index')->with('error', 'تعذّر التحقق من عملية الدفع لدى بوابة ميسّر.');
        }

        $result = $this->moyasar->processPaymentForInvoice($invoice, $fetched['body']);

        return redirect()->route('billing.index')->with(
            $result['activated'] ? 'success' : 'error',
            $result['message']
        );
    }

    /**
     * Stateless Moyasar Webhook endpoint (/api/webhooks/moyasar).
     */
    public function webhook(Request $request): JsonResponse
    {
        $secretToken = $request->header('X-Moyasar-Secret')
            ?? (is_string($request->input('secret_token')) ? $request->input('secret_token') : null);

        if (! $this->moyasar->verifyWebhookSecret($secretToken)) {
            return response()->json(['message' => 'Invalid webhook secret.'], Response::HTTP_UNAUTHORIZED);
        }

        $result = $this->moyasar->handleWebhook($request->all());

        return response()->json(['data' => $result], Response::HTTP_OK);
    }
}
