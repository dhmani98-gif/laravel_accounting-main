<?php

declare(strict_types=1);

namespace App\Support\Zatca;

use App\Models\Company;
use App\Models\Invoice;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

class ZatcaUblXmlBuilder
{
    private const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    private const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    private const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';
    private const NS_EXT = 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2';

    public function __construct(
        private readonly ZatcaTlvEncoder $tlvEncoder,
    ) {
    }

    /**
     * Build a ZATCA-compliant UBL 2.1 XML document, compute its canonical SHA-256 hash,
     * and embed the ZATCA TLV Base64 QR code (Tags 1–6).
     *
     * @return array{xml: string, invoice_hash: string, qr_tlv_base64: string, issue_timestamp: string}
     */
    public function build(
        Company $company,
        Invoice $invoice,
        string $uuid,
        int $icv,
        string $pih,
        string $invoiceType = 'simplified',
        string $documentTypeCode = '388',
    ): array {
        $invoiceSubtype = $invoiceType === 'standard' ? '0100000' : '0200000';
        $currency = strtoupper((string) ($invoice->currency ?: $company->currency ?: 'SAR'));
        $issueDate = $invoice->invoice_date->format('Y-m-d');
        $issueTime = ($invoice->created_at ?? now())->utc()->format('H:i:s');
        $issueTimestamp = $issueDate . 'T' . $issueTime . 'Z';

        $sellerName = trim((string) ($company->name_ar ?: $company->name));
        $sellerVat = preg_replace('/\s+/', '', (string) $company->tax_number);
        $totalWithVat = number_format((float) $invoice->total, 2, '.', '');
        $vatTotal = number_format((float) $invoice->tax_amount, 2, '.', '');
        $subtotal = number_format((float) $invoice->subtotal, 2, '.', '');

        $dom = $this->createInvoiceDom(
            company: $company,
            invoice: $invoice,
            uuid: $uuid,
            icv: $icv,
            pih: $pih,
            documentTypeCode: $documentTypeCode,
            invoiceSubtype: $invoiceSubtype,
            currency: $currency,
            issueDate: $issueDate,
            issueTime: $issueTime,
            sellerName: $sellerName,
            sellerVat: $sellerVat,
            subtotal: $subtotal,
            vatTotal: $vatTotal,
            totalWithVat: $totalWithVat,
            qrTlvBase64: null,
        );

        $invoiceHash = $this->computeInvoiceHash($dom);

        $qrTlvBase64 = $this->tlvEncoder->encode([
            1 => $sellerName,
            2 => $sellerVat,
            3 => $issueTimestamp,
            4 => $totalWithVat,
            5 => $vatTotal,
            6 => $invoiceHash,
        ]);

        // Embed the QR AdditionalDocumentReference after PIH
        $domWithQr = $this->createInvoiceDom(
            company: $company,
            invoice: $invoice,
            uuid: $uuid,
            icv: $icv,
            pih: $pih,
            documentTypeCode: $documentTypeCode,
            invoiceSubtype: $invoiceSubtype,
            currency: $currency,
            issueDate: $issueDate,
            issueTime: $issueTime,
            sellerName: $sellerName,
            sellerVat: $sellerVat,
            subtotal: $subtotal,
            vatTotal: $vatTotal,
            totalWithVat: $totalWithVat,
            qrTlvBase64: $qrTlvBase64,
        );

        $xml = $domWithQr->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Failed to serialize ZATCA UBL 2.1 XML.');
        }

        return [
            'xml' => $xml,
            'invoice_hash' => $invoiceHash,
            'qr_tlv_base64' => $qrTlvBase64,
            'issue_timestamp' => $issueTimestamp,
        ];
    }

    /**
     * Compute Base64-encoded SHA-256 hash of the canonicalized UBL XML
     * excluding UBLExtensions, Signature, and QR AdditionalDocumentReference per ZATCA spec.
     */
    public function computeInvoiceHash(DOMDocument $dom): string
    {
        $clone = new DOMDocument('1.0', 'UTF-8');
        $clone->preserveWhiteSpace = false;
        $clone->formatOutput = false;
        $xml = $dom->saveXML();
        if ($xml === false || ! $clone->loadXML($xml)) {
            throw new RuntimeException('Unable to canonicalize UBL XML for hashing.');
        }

        $xpath = new DOMXPath($clone);
        $xpath->registerNamespace('ext', 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2');
        $xpath->registerNamespace('cac', self::NS_CAC);
        $xpath->registerNamespace('cbc', self::NS_CBC);

        $removeQueries = [
            '//ext:UBLExtensions',
            '//cac:Signature',
            "//cac:AdditionalDocumentReference[cbc:ID='QR']",
        ];

        foreach ($removeQueries as $query) {
            $nodes = $xpath->query($query);
            if ($nodes !== false) {
                foreach (iterator_to_array($nodes) as $node) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }

        $canonical = $clone->documentElement?->C14N(false, false);
        if (! is_string($canonical) || $canonical === '') {
            throw new RuntimeException('Failed to canonicalize UBL XML node.');
        }

        return base64_encode(hash('sha256', $canonical, true));
    }

    private function createInvoiceDom(
        Company $company,
        Invoice $invoice,
        string $uuid,
        int $icv,
        string $pih,
        string $documentTypeCode,
        string $invoiceSubtype,
        string $currency,
        string $issueDate,
        string $issueTime,
        string $sellerName,
        string $sellerVat,
        string $subtotal,
        string $vatTotal,
        string $totalWithVat,
        ?string $qrTlvBase64,
    ): DOMDocument {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;

        $root = $dom->createElementNS(self::NS_INVOICE, 'Invoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::NS_CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::NS_CBC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ext', self::NS_EXT);
        $dom->appendChild($root);

        $this->appendCbc($dom, $root, 'ProfileID', 'reporting:1.0');
        $this->appendCbc($dom, $root, 'ID', (string) $invoice->invoice_number);
        $this->appendCbc($dom, $root, 'UUID', $uuid);
        $this->appendCbc($dom, $root, 'IssueDate', $issueDate);
        $this->appendCbc($dom, $root, 'IssueTime', $issueTime);

        $typeNode = $this->appendCbc($dom, $root, 'InvoiceTypeCode', $documentTypeCode);
        $typeNode->setAttribute('name', $invoiceSubtype);

        $this->appendCbc($dom, $root, 'DocumentCurrencyCode', $currency);
        $this->appendCbc($dom, $root, 'TaxCurrencyCode', 'SAR');

        // ICV reference
        $icvRef = $this->appendCac($dom, $root, 'AdditionalDocumentReference');
        $this->appendCbc($dom, $icvRef, 'ID', 'ICV');
        $this->appendCbc($dom, $icvRef, 'UUID', (string) $icv);

        // PIH reference
        $pihRef = $this->appendCac($dom, $root, 'AdditionalDocumentReference');
        $this->appendCbc($dom, $pihRef, 'ID', 'PIH');
        $pihAttachment = $this->appendCac($dom, $pihRef, 'Attachment');
        $pihBinary = $this->appendCbc($dom, $pihAttachment, 'EmbeddedDocumentBinaryObject', $pih);
        $pihBinary->setAttribute('mimeCode', 'text/plain');

        // QR reference (Phase 1 / Phase 2 TLV Base64)
        if ($qrTlvBase64 !== null) {
            $qrRef = $this->appendCac($dom, $root, 'AdditionalDocumentReference');
            $this->appendCbc($dom, $qrRef, 'ID', 'QR');
            $qrAttachment = $this->appendCac($dom, $qrRef, 'Attachment');
            $qrBinary = $this->appendCbc($dom, $qrAttachment, 'EmbeddedDocumentBinaryObject', $qrTlvBase64);
            $qrBinary->setAttribute('mimeCode', 'text/plain');
        }

        // Supplier Party
        $supplier = $this->appendCac($dom, $root, 'AccountingSupplierParty');
        $supplierParty = $this->appendCac($dom, $supplier, 'Party');
        if (filled($company->commercial_reg)) {
            $partyId = $this->appendCac($dom, $supplierParty, 'PartyIdentification');
            $idNode = $this->appendCbc($dom, $partyId, 'ID', trim((string) $company->commercial_reg));
            $idNode->setAttribute('schemeID', 'CRN');
        }
        $supplierAddress = $this->appendCac($dom, $supplierParty, 'PostalAddress');
        $this->appendCbc($dom, $supplierAddress, 'StreetName', trim((string) ($company->address ?: 'N/A')));
        $this->appendCbc($dom, $supplierAddress, 'CityName', trim((string) ($company->city ?: 'Riyadh')));
        $supplierCountry = $this->appendCac($dom, $supplierAddress, 'Country');
        $this->appendCbc($dom, $supplierCountry, 'IdentificationCode', 'SA');

        $supplierTax = $this->appendCac($dom, $supplierParty, 'PartyTaxScheme');
        $this->appendCbc($dom, $supplierTax, 'CompanyID', $sellerVat);
        $supplierScheme = $this->appendCac($dom, $supplierTax, 'TaxScheme');
        $this->appendCbc($dom, $supplierScheme, 'ID', 'VAT');

        $supplierLegal = $this->appendCac($dom, $supplierParty, 'PartyLegalEntity');
        $this->appendCbc($dom, $supplierLegal, 'RegistrationName', $sellerName);

        // Customer Party
        $customer = $invoice->relationLoaded('customer') ? $invoice->customer : $invoice->customer()->first();
        $customerNode = $this->appendCac($dom, $root, 'AccountingCustomerParty');
        $customerParty = $this->appendCac($dom, $customerNode, 'Party');
        if ($customer) {
            if (filled($customer->address) || filled($customer->city)) {
                $custAddr = $this->appendCac($dom, $customerParty, 'PostalAddress');
                $this->appendCbc($dom, $custAddr, 'StreetName', trim((string) ($customer->address ?: 'N/A')));
                $this->appendCbc($dom, $custAddr, 'CityName', trim((string) ($customer->city ?: 'Riyadh')));
                $custCountry = $this->appendCac($dom, $custAddr, 'Country');
                $this->appendCbc($dom, $custCountry, 'IdentificationCode', 'SA');
            }
            if (filled($customer->tax_number)) {
                $custTax = $this->appendCac($dom, $customerParty, 'PartyTaxScheme');
                $this->appendCbc($dom, $custTax, 'CompanyID', preg_replace('/\s+/', '', (string) $customer->tax_number));
                $custScheme = $this->appendCac($dom, $custTax, 'TaxScheme');
                $this->appendCbc($dom, $custScheme, 'ID', 'VAT');
            }
            $custLegal = $this->appendCac($dom, $customerParty, 'PartyLegalEntity');
            $this->appendCbc($dom, $custLegal, 'RegistrationName', trim((string) ($customer->name_ar ?: $customer->name)));
        }

        // TaxTotal (SAR tax currency total + detailed breakdown)
        $items = $invoice->relationLoaded('items') ? $invoice->items : $invoice->items()->get();
        $taxTotal = $this->appendCac($dom, $root, 'TaxTotal');
        $taxAmtNode = $this->appendCbc($dom, $taxTotal, 'TaxAmount', $vatTotal);
        $taxAmtNode->setAttribute('currencyID', $currency);

        $grouped = $items->groupBy(fn ($item): string => number_format((float) $item->tax_rate, 2, '.', ''));
        foreach ($grouped as $rate => $groupItems) {
            $groupTax = '0.00';
            $groupTaxable = '0.00';
            foreach ($groupItems as $item) {
                $itemTax = number_format((float) $item->tax_amount, 2, '.', '');
                $itemNet = bcsub(number_format((float) $item->total, 2, '.', ''), $itemTax, 2);
                $groupTax = bcadd($groupTax, $itemTax, 2);
                $groupTaxable = bcadd($groupTaxable, $itemNet, 2);
            }

            $categoryCode = bccomp($rate, '0.00', 2) > 0 ? 'S' : 'Z';
            $sub = $this->appendCac($dom, $taxTotal, 'TaxSubtotal');
            $taxableNode = $this->appendCbc($dom, $sub, 'TaxableAmount', $groupTaxable);
            $taxableNode->setAttribute('currencyID', $currency);
            $subTaxNode = $this->appendCbc($dom, $sub, 'TaxAmount', $groupTax);
            $subTaxNode->setAttribute('currencyID', $currency);
            $taxCat = $this->appendCac($dom, $sub, 'TaxCategory');
            $this->appendCbc($dom, $taxCat, 'ID', $categoryCode);
            $this->appendCbc($dom, $taxCat, 'Percent', $rate);
            $catScheme = $this->appendCac($dom, $taxCat, 'TaxScheme');
            $this->appendCbc($dom, $catScheme, 'ID', 'VAT');
        }

        // LegalMonetaryTotal
        $monetary = $this->appendCac($dom, $root, 'LegalMonetaryTotal');
        foreach ([
            'LineExtensionAmount' => $subtotal,
            'TaxExclusiveAmount' => $subtotal,
            'TaxInclusiveAmount' => $totalWithVat,
            'PayableAmount' => $totalWithVat,
        ] as $tag => $amount) {
            $node = $this->appendCbc($dom, $monetary, $tag, $amount);
            $node->setAttribute('currencyID', $currency);
        }

        // InvoiceLines
        foreach ($items->values() as $index => $item) {
            $lineTax = number_format((float) $item->tax_amount, 2, '.', '');
            $lineTotal = number_format((float) $item->total, 2, '.', '');
            $lineNet = bcsub($lineTotal, $lineTax, 2);
            $rate = number_format((float) $item->tax_rate, 2, '.', '');
            $categoryCode = bccomp($rate, '0.00', 2) > 0 ? 'S' : 'Z';

            $line = $this->appendCac($dom, $root, 'InvoiceLine');
            $this->appendCbc($dom, $line, 'ID', (string) ($index + 1));

            $qty = $this->appendCbc($dom, $line, 'InvoicedQuantity', number_format((float) $item->quantity, 2, '.', ''));
            $qty->setAttribute('unitCode', 'PCE');

            $ext = $this->appendCbc($dom, $line, 'LineExtensionAmount', $lineNet);
            $ext->setAttribute('currencyID', $currency);

            $lineTaxTotal = $this->appendCac($dom, $line, 'TaxTotal');
            $ltAmt = $this->appendCbc($dom, $lineTaxTotal, 'TaxAmount', $lineTax);
            $ltAmt->setAttribute('currencyID', $currency);
            $ltRound = $this->appendCbc($dom, $lineTaxTotal, 'RoundingAmount', $lineTotal);
            $ltRound->setAttribute('currencyID', $currency);

            $itemNode = $this->appendCac($dom, $line, 'Item');
            $this->appendCbc($dom, $itemNode, 'Name', trim((string) ($item->description ?: 'Item ' . ($index + 1))));
            $classified = $this->appendCac($dom, $itemNode, 'ClassifiedTaxCategory');
            $this->appendCbc($dom, $classified, 'ID', $categoryCode);
            $this->appendCbc($dom, $classified, 'Percent', $rate);
            $lineScheme = $this->appendCac($dom, $classified, 'TaxScheme');
            $this->appendCbc($dom, $lineScheme, 'ID', 'VAT');

            $priceNode = $this->appendCac($dom, $line, 'Price');
            $priceAmt = $this->appendCbc($dom, $priceNode, 'PriceAmount', number_format((float) $item->unit_price, 2, '.', ''));
            $priceAmt->setAttribute('currencyID', $currency);
        }

        return $dom;
    }

    private function appendCbc(DOMDocument $dom, DOMElement $parent, string $name, string $value): DOMElement
    {
        $element = $dom->createElementNS(self::NS_CBC, 'cbc:' . $name);
        $element->appendChild($dom->createTextNode($value));
        $parent->appendChild($element);

        return $element;
    }

    private function appendCac(DOMDocument $dom, DOMElement $parent, string $name): DOMElement
    {
        $element = $dom->createElementNS(self::NS_CAC, 'cac:' . $name);
        $parent->appendChild($element);

        return $element;
    }
}
