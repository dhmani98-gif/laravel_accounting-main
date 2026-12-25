<?php

declare(strict_types=1);

namespace App\Support\Zatca;

use App\Models\Company;
use App\Models\Invoice;

class ZatcaComplianceValidator
{
    /**
     * Validate a company and invoice against core ZATCA FATOORA pre-flight requirements.
     *
     * @return array{valid: bool, errors: list<string>, warnings: list<string>}
     */
    public function validate(Company $company, Invoice $invoice, string $invoiceType): array
    {
        $errors = [];
        $warnings = [];

        if (strtoupper((string) $company->country_code) !== 'SA') {
            $errors[] = 'ZATCA FATOORA e-invoicing is only available for Saudi Arabia (SA) companies.';
        }

        $sellerName = trim((string) ($company->name_ar ?: $company->name));
        if ($sellerName === '') {
            $errors[] = 'Company seller name is required for ZATCA e-invoicing.';
        }

        $vatNumber = preg_replace('/\s+/', '', (string) $company->tax_number);
        if (! $this->isValidSaudiVatNumber($vatNumber)) {
            $errors[] = 'Company VAT number must be a valid 15-digit Saudi VAT number starting and ending with 3.';
        }

        if (trim((string) $invoice->invoice_number) === '') {
            $errors[] = 'Invoice number is required.';
        }

        if (! $invoice->invoice_date) {
            $errors[] = 'Invoice issue date is required.';
        }

        $items = $invoice->relationLoaded('items') ? $invoice->items : $invoice->items()->get();
        if ($items->isEmpty()) {
            $errors[] = 'Invoice must contain at least one line item for ZATCA UBL XML generation.';
        }

        $subtotal = number_format((float) $invoice->subtotal, 2, '.', '');
        $taxAmount = number_format((float) $invoice->tax_amount, 2, '.', '');
        $total = number_format((float) $invoice->total, 2, '.', '');

        if (bccomp($total, '0.00', 2) <= 0) {
            $errors[] = 'Invoice total must be greater than zero.';
        }

        $expectedTotal = bcadd($subtotal, $taxAmount, 2);
        if (bccomp($expectedTotal, $total, 2) !== 0) {
            $errors[] = sprintf(
                'Invoice totals are inconsistent: subtotal (%s) + tax (%s) != total (%s).',
                $subtotal,
                $taxAmount,
                $total
            );
        }

        if (strtoupper((string) ($invoice->currency ?: $company->currency ?: 'SAR')) !== 'SAR') {
            $warnings[] = 'Invoice currency is not SAR; ZATCA requires TaxCurrencyCode to be SAR.';
        }

        if ($invoiceType === 'standard') {
            $customer = $invoice->relationLoaded('customer') ? $invoice->customer : $invoice->customer()->first();
            if (! $customer || trim((string) ($customer->name_ar ?: $customer->name)) === '') {
                $errors[] = 'Standard (B2B) tax invoices require buyer name details.';
            }

            $buyerVat = preg_replace('/\s+/', '', (string) ($customer?->tax_number ?? ''));
            if ($buyerVat === '') {
                $errors[] = 'Standard (B2B) tax invoices require the buyer VAT registration number.';
            } elseif (! $this->isValidSaudiVatNumber($buyerVat)) {
                $warnings[] = 'Buyer VAT number does not match the 15-digit Saudi VAT format; verify if buyer is non-resident.';
            }
        }

        if (trim((string) $company->address) === '' || trim((string) $company->city) === '') {
            $warnings[] = 'Company street address and city should be completed for full ZATCA Phase 2 postal address compliance.';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    public function isValidSaudiVatNumber(?string $vatNumber): bool
    {
        if ($vatNumber === null) {
            return false;
        }

        return preg_match('/^3\d{13}3$/', trim($vatNumber)) === 1;
    }
}
