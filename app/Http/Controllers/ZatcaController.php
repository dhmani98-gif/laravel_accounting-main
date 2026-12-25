<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Invoice;
use App\Support\Zatca\ZatcaInvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ZatcaController extends Controller
{
    public function __construct(
        private readonly ZatcaInvoiceService $zatcaService,
    ) {
    }

    public function page(Request $request): View
    {
        $company = Company::findOrFail((int) $request->user()->company_id);
        $device = DB::table('zatca_devices')
            ->where('company_id', $company->id)
            ->orderByDesc('updated_at')
            ->first();

        $invoices = Invoice::query()
            ->where('company_id', $company->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $zatcaByInvoice = DB::table('zatca_invoices')
            ->where('company_id', $company->id)
            ->whereIn('invoice_id', $invoices->pluck('id'))
            ->get()
            ->keyBy('invoice_id');

        return view('zatca.index', [
            'company' => $company,
            'device' => $device,
            'invoices' => $invoices,
            'zatcaByInvoice' => $zatcaByInvoice,
        ]);
    }

    public function showDevice(Request $request): JsonResponse
    {
        $companyId = (int) $request->user()->company_id;
        $environment = $request->string('environment', (string) config('zatca.default_environment', 'sandbox'))->toString();

        $device = DB::table('zatca_devices')
            ->where('company_id', $companyId)
            ->where('environment', $environment)
            ->first();

        return response()->json([
            'data' => $device ? $this->serializeDevice($device) : null,
        ]);
    }

    public function configureDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'environment' => ['nullable', 'in:sandbox,simulation,production'],
            'organization_identifier' => ['nullable', 'string', 'regex:/^3\d{13}3$/'],
            'organization_unit_name' => ['nullable', 'string', 'max:160'],
            'common_name' => ['nullable', 'string', 'max:160'],
            'egs_serial_number' => ['nullable', 'string', 'max:160'],
            'invoice_type_code' => ['nullable', 'in:1100,1000,0100'],
            'location_address' => ['nullable', 'string', 'max:255'],
            'industry_business_category' => ['nullable', 'string', 'max:160'],
            'regenerate_csr' => ['nullable', 'boolean'],
        ]);

        $company = Company::findOrFail((int) $request->user()->company_id);

        try {
            $device = $this->zatcaService->configureDevice($company, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['data' => $this->serializeDevice($device)]);
    }

    public function onboardCompliance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'string', 'min:4', 'max:20'],
            'environment' => ['nullable', 'in:sandbox,simulation,production'],
        ]);

        $company = Company::findOrFail((int) $request->user()->company_id);

        try {
            $result = $this->zatcaService->onboardComplianceCsid(
                $company,
                $validated['otp'],
                $validated['environment'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'data' => [
                'ok' => $result['ok'],
                'gateway_status' => $result['gateway_status'],
                'device' => $this->serializeDevice($result['device']),
                'gateway_response' => $result['response'],
            ],
        ], $result['ok'] ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY);
    }

    public function promoteProduction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'environment' => ['nullable', 'in:sandbox,simulation,production'],
        ]);

        $company = Company::findOrFail((int) $request->user()->company_id);

        try {
            $result = $this->zatcaService->promoteToProductionCsid(
                $company,
                $validated['environment'] ?? null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'data' => [
                'ok' => $result['ok'],
                'gateway_status' => $result['gateway_status'],
                'device' => $this->serializeDevice($result['device']),
                'gateway_response' => $result['response'],
            ],
        ], $result['ok'] ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY);
    }

    public function showInvoice(Request $request, int $invoiceId): JsonResponse
    {
        $invoice = $this->invoiceForCompany($request, $invoiceId);
        $record = DB::table('zatca_invoices')->where('invoice_id', $invoice->id)->first();
        abort_if(! $record, 404, 'No ZATCA e-invoice record exists for this invoice yet.');

        return response()->json(['data' => $this->serializeInvoice($record)]);
    }

    public function generateInvoice(Request $request, int $invoiceId): JsonResponse
    {
        $validated = $request->validate([
            'invoice_type' => ['nullable', 'in:standard,simplified'],
            'document_type_code' => ['nullable', 'in:388,381,383'],
            'environment' => ['nullable', 'in:sandbox,simulation,production'],
        ]);

        $invoice = $this->invoiceForCompany($request, $invoiceId);
        $existed = DB::table('zatca_invoices')->where('invoice_id', $invoice->id)->exists();

        try {
            $record = $this->zatcaService->generateForInvoice(
                invoice: $invoice,
                invoiceType: $validated['invoice_type'] ?? null,
                documentTypeCode: $validated['document_type_code'] ?? '388',
                environment: $validated['environment'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(
            ['data' => $this->serializeInvoice($record)],
            $existed ? Response::HTTP_OK : Response::HTTP_CREATED
        );
    }

    public function downloadXml(Request $request, int $invoiceId): Response
    {
        $invoice = $this->invoiceForCompany($request, $invoiceId);
        $record = DB::table('zatca_invoices')->where('invoice_id', $invoice->id)->first();
        abort_if(! $record, 404, 'No ZATCA UBL XML has been generated for this invoice yet.');

        $xml = (string) ($record->signed_xml_content ?: $record->xml_content);
        $filename = sprintf('zatca-%s-%s.xml', $invoice->invoice_number, $record->uuid);

        return response($xml, Response::HTTP_OK, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function submitInvoice(Request $request, int $invoiceId): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'in:auto,compliance,reporting,clearance'],
        ]);

        $invoice = $this->invoiceForCompany($request, $invoiceId);

        try {
            $record = $this->zatcaService->submitToZatca(
                invoice: $invoice,
                userId: (int) $request->user()->id,
                mode: $validated['mode'] ?? 'auto',
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_CONFLICT);
        }

        return response()->json(['data' => $this->serializeInvoice($record)]);
    }

    public function signInvoice(Request $request, int $invoiceId): JsonResponse
    {
        $invoice = $this->invoiceForCompany($request, $invoiceId);

        try {
            $record = $this->zatcaService->signInvoice($invoice);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_CONFLICT);
        }

        return response()->json(['data' => $this->serializeInvoice($record)]);
    }

    public function verifyInvoice(Request $request, int $invoiceId): JsonResponse
    {
        $invoice = $this->invoiceForCompany($request, $invoiceId);
        $result = $this->zatcaService->verifyInvoiceSignature($invoice);

        return response()->json(['data' => $result], $result['valid'] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function invoiceForCompany(Request $request, int $invoiceId): Invoice
    {
        $invoice = Invoice::query()
            ->where('company_id', (int) $request->user()->company_id)
            ->where('id', $invoiceId)
            ->with(['company', 'customer', 'items'])
            ->first();

        abort_if(! $invoice, 404, 'Invoice not found.');

        return $invoice;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDevice(object $device): array
    {
        return [
            'id' => (int) $device->id,
            'company_id' => (int) $device->company_id,
            'egs_serial_number' => $device->egs_serial_number,
            'organization_identifier' => $device->organization_identifier,
            'organization_unit_name' => $device->organization_unit_name,
            'common_name' => $device->common_name,
            'environment' => $device->environment,
            'invoice_type_code' => $device->invoice_type_code,
            'location_address' => $device->location_address,
            'industry_business_category' => $device->industry_business_category,
            'status' => $device->status,
            'has_csr' => filled($device->csr_pem),
            'has_compliance_csid' => filled($device->compliance_csid_encrypted),
            'has_production_csid' => filled($device->production_csid_encrypted),
            'last_icv' => (int) $device->last_icv,
            'last_pih' => $device->last_pih,
            'onboarded_at' => $device->onboarded_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeInvoice(object $record): array
    {
        return [
            'id' => (int) $record->id,
            'invoice_id' => (int) $record->invoice_id,
            'zatca_device_id' => $record->zatca_device_id ? (int) $record->zatca_device_id : null,
            'uuid' => $record->uuid,
            'icv' => (int) $record->icv,
            'pih' => $record->pih,
            'invoice_hash' => $record->invoice_hash,
            'invoice_type' => $record->invoice_type,
            'document_type_code' => $record->document_type_code,
            'invoice_subtype' => $record->invoice_subtype,
            'qr_tlv_base64' => $record->qr_tlv_base64,
            'is_signed' => filled($record->signed_xml_content),
            'status' => $record->status,
            'clearance_status' => $record->clearance_status,
            'reporting_status' => $record->reporting_status,
            'warnings' => $record->zatca_warnings ? json_decode((string) $record->zatca_warnings, true) : [],
            'errors' => $record->zatca_errors ? json_decode((string) $record->zatca_errors, true) : [],
            'submitted_at' => $record->submitted_at,
        ];
    }
}
