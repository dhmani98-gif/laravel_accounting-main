<?php

declare(strict_types=1);

namespace App\Support\Zatca;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class ZatcaGatewayClient
{
    /**
     * Request a Compliance CSID using the EGS CSR and portal-issued OTP.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function requestComplianceCsid(string $environment, string $csrBase64, string $otp): array
    {
        $response = Http::baseUrl($this->baseUrl($environment))
            ->timeout((int) config('zatca.timeout', 30))
            ->acceptJson()
            ->withHeaders([
                'Accept-Version' => (string) config('zatca.accept_version', 'V2'),
                'OTP' => $otp,
            ])
            ->post('/compliance', [
                'csr' => $csrBase64,
            ]);

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'body' => $response->json() ?? ['raw' => $response->body()],
        ];
    }

    /**
     * Submit an invoice to the ZATCA Compliance Check endpoint.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function checkComplianceInvoice(
        string $environment,
        string $csid,
        string $secret,
        string $invoiceHash,
        string $uuid,
        string $invoiceXmlBase64,
    ): array {
        return $this->postInvoice(
            environment: $environment,
            path: '/compliance/invoices',
            csid: $csid,
            secret: $secret,
            invoiceHash: $invoiceHash,
            uuid: $uuid,
            invoiceXmlBase64: $invoiceXmlBase64,
            extraHeaders: [],
        );
    }

    /**
     * Promote a Compliance CSID to a Production CSID after compliance checks pass.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function requestProductionCsid(
        string $environment,
        string $complianceCsid,
        string $complianceSecret,
        string $complianceRequestId,
    ): array {
        $response = Http::baseUrl($this->baseUrl($environment))
            ->timeout((int) config('zatca.timeout', 30))
            ->acceptJson()
            ->withBasicAuth($complianceCsid, $complianceSecret)
            ->withHeaders([
                'Accept-Version' => (string) config('zatca.accept_version', 'V2'),
            ])
            ->post('/production/csids', [
                'compliance_request_id' => $complianceRequestId,
            ]);

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'body' => $response->json() ?? ['raw' => $response->body()],
        ];
    }

    /**
     * Report a Simplified (B2C) invoice to ZATCA FATOORA.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function reportSimplifiedInvoice(
        string $environment,
        string $csid,
        string $secret,
        string $invoiceHash,
        string $uuid,
        string $invoiceXmlBase64,
    ): array {
        return $this->postInvoice(
            environment: $environment,
            path: '/invoices/reporting/single',
            csid: $csid,
            secret: $secret,
            invoiceHash: $invoiceHash,
            uuid: $uuid,
            invoiceXmlBase64: $invoiceXmlBase64,
            extraHeaders: ['Clearance-Status' => '0'],
        );
    }

    /**
     * Clear a Standard (B2B) tax invoice with ZATCA FATOORA.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function clearStandardInvoice(
        string $environment,
        string $csid,
        string $secret,
        string $invoiceHash,
        string $uuid,
        string $invoiceXmlBase64,
    ): array {
        return $this->postInvoice(
            environment: $environment,
            path: '/invoices/clearance/single',
            csid: $csid,
            secret: $secret,
            invoiceHash: $invoiceHash,
            uuid: $uuid,
            invoiceXmlBase64: $invoiceXmlBase64,
            extraHeaders: ['Clearance-Status' => '1'],
        );
    }

    /**
     * @param  array<string, string>  $extraHeaders
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    private function postInvoice(
        string $environment,
        string $path,
        string $csid,
        string $secret,
        string $invoiceHash,
        string $uuid,
        string $invoiceXmlBase64,
        array $extraHeaders,
    ): array {
        $response = Http::baseUrl($this->baseUrl($environment))
            ->timeout((int) config('zatca.timeout', 30))
            ->acceptJson()
            ->withBasicAuth($csid, $secret)
            ->withHeaders(array_merge([
                'Accept-Version' => (string) config('zatca.accept_version', 'V2'),
                'Accept-Language' => 'en',
            ], $extraHeaders))
            ->post($path, [
                'invoiceHash' => $invoiceHash,
                'uuid' => $uuid,
                'invoice' => $invoiceXmlBase64,
            ]);

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'body' => $response->json() ?? ['raw' => $response->body()],
        ];
    }

    private function baseUrl(string $environment): string
    {
        $urls = config('zatca.base_urls', []);
        if (! isset($urls[$environment])) {
            throw new InvalidArgumentException('Unsupported ZATCA environment: ' . $environment);
        }

        return rtrim((string) $urls[$environment], '/');
    }
}
