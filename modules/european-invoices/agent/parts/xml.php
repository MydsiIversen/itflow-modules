<?php

/*
 * European invoices - the e-invoice itself, in the two languages machines read it in: CII, which goes
 * inside the PDF (ZUGFeRD / Factur-X), and UBL, for XRechnung and Peppol. Both say the same, in the order
 * their schemas ask for. euInvoice() makes $doc, and euReady() says whether it can be written.
 */

require_once __DIR__ . '/invoice.php';

/** One element. Text is escaped; an array is elements. One with nothing in it isn't written, as the standard asks. */
function euTag(string $name, string|array|null $inside, array $attributes = []): string
{
    if (is_array($inside)) {
        $inside = implode('', $inside);
    } else {
        // Characters XML can't carry are left out
        $inside = trim((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub((string) $inside, 'UTF-8')));
        $inside = htmlspecialchars(str_replace("\r\n", "\n", $inside), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
    if ($inside === '') {
        return '';
    }
    $with = '';
    foreach ($attributes as $attribute => $value) {
        $with .= $value === '' ? '' : " $attribute=\"" . htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"';
    }
    return "<$name$with>$inside</$name>";
}

function euAmount(float $amount): string
{
    $text = number_format($amount, 2, '.', '');
    return $text === '-0.00' ? '0.00' : $text;
}

function euPercent(float $rate): string
{
    return rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.');
}

/** What both formats say the same way. */
function euShared(array $doc): array
{
    // Outside the scope of VAT, the standard wants no VAT IDs at all
    $outside = in_array('O', array_column($doc['vat'], 'category'), true);
    $seller = $doc['seller'];
    $buyer = $doc['buyer'];
    $seller['vat'] = $outside ? '' : $seller['vat'];
    $seller['tax'] = $outside ? '' : $seller['tax'];
    $buyer['vat'] = $outside ? '' : $buyer['vat'];
    // A seller has to have a number of some kind; a small business may only have this one
    $seller['id'] = $seller['vat'] === '' && $seller['number'] === '' ? $seller['tax'] : '';
    foreach ([&$seller, &$buyer] as &$party) {
        $party['endpoint'] = $party['peppol'] ?? ($party['email'] !== '' && filter_var($party['email'], FILTER_VALIDATE_EMAIL) ? ['EM', $party['email']] : null);
        $party['lines'] = array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/', $party['address'])))), 0, 3);
        unset($party);
    }
    return [$seller, $buyer, implode("\n", array_filter([$doc['scope'], $doc['note']]))];
}

/** The e-invoice as CII, for inside the PDF. */
function euCii(array $doc): string
{
    [$seller, $buyer, $note] = euShared($doc);
    $date = fn(string $name, string $on, string $kind = 'udt') => $on === '' ? '' : euTag($name, [euTag("$kind:DateTimeString", date('Ymd', strtotime($on)), ['format' => '102'])]);
    $tax = fn(array $vat, array $before = [], array $between = [], array $after = []) => [...$before, euTag('ram:TypeCode', 'VAT'), ...$between, euTag('ram:CategoryCode', $vat['category']), ...$after,
        $vat['category'] === 'O' ? '' : euTag('ram:RateApplicablePercent', euPercent($vat['rate']))];
    $party = fn(string $name, array $p) => euTag($name, [
        euTag('ram:ID', $p['id'] ?? ''),
        euTag('ram:Name', $p['name']),
        euTag('ram:SpecifiedLegalOrganization', [euTag('ram:ID', $p['number'], ['schemeID' => $p['register']])]),
        euTag('ram:DefinedTradeContact', [
            euTag('ram:PersonName', $p['contact']),
            euTag('ram:TelephoneUniversalCommunication', [euTag('ram:CompleteNumber', $p['phone'])]),
            euTag('ram:EmailURIUniversalCommunication', [euTag('ram:URIID', $p['email'])]),
        ]),
        euTag('ram:PostalTradeAddress', [
            euTag('ram:PostcodeCode', $p['zip']),
            euTag('ram:LineOne', $p['lines'][0] ?? ''), euTag('ram:LineTwo', $p['lines'][1] ?? ''), euTag('ram:LineThree', $p['lines'][2] ?? ''),
            euTag('ram:CityName', $p['city']),
            euTag('ram:CountryID', $p['country']),
            euTag('ram:CountrySubDivisionName', $p['state']),
        ]),
        $p['endpoint'] ? euTag('ram:URIUniversalCommunication', [euTag('ram:URIID', $p['endpoint'][1], ['schemeID' => $p['endpoint'][0]])]) : '',
        euTag('ram:SpecifiedTaxRegistration', [euTag('ram:ID', $p['vat'], ['schemeID' => 'VA'])]),
        isset($p['id']) ? euTag('ram:SpecifiedTaxRegistration', [euTag('ram:ID', $p['tax'], ['schemeID' => 'FC'])]) : '',
    ]);

    $lines = [];
    foreach ($doc['lines'] as $i => $line) {
        $lines[] = euTag('ram:IncludedSupplyChainTradeLineItem', [
            euTag('ram:AssociatedDocumentLineDocument', [euTag('ram:LineID', (string) ($i + 1))]),
            euTag('ram:SpecifiedTradeProduct', [euTag('ram:Name', $line['name']), euTag('ram:Description', $line['description'])]),
            euTag('ram:SpecifiedLineTradeAgreement', [euTag('ram:NetPriceProductTradePrice', [euTag('ram:ChargeAmount', euAmount($line['price']))])]),
            euTag('ram:SpecifiedLineTradeDelivery', [euTag('ram:BilledQuantity', euAmount($line['quantity']), ['unitCode' => 'C62'])]),
            euTag('ram:SpecifiedLineTradeSettlement', [
                euTag('ram:ApplicableTradeTax', $tax($line)),
                euTag('ram:SpecifiedTradeSettlementLineMonetarySummation', [euTag('ram:LineTotalAmount', euAmount($line['net']))]),
            ]),
        ]);
    }
    $taxes = $discounts = [];
    foreach ($doc['vat'] as $vat) {
        $code = ['AE' => 'VATEX-EU-AE', 'K' => 'VATEX-EU-IC', 'G' => 'VATEX-EU-G', 'O' => 'VATEX-EU-O'][$vat['category']] ?? '';
        $taxes[] = euTag('ram:ApplicableTradeTax', $tax($vat, [euTag('ram:CalculatedAmount', euAmount($vat['tax']))],
            [$vat['category'] === 'Z' ? '' : euTag('ram:ExemptionReason', $vat['reason']), euTag('ram:BasisAmount', euAmount($vat['base']))], [euTag('ram:ExemptionReasonCode', $code)]));
        if ($vat['discount'] != 0) {
            $discounts[] = euTag('ram:SpecifiedTradeAllowanceCharge', [
                euTag('ram:ChargeIndicator', [euTag('udt:Indicator', $vat['discount'] < 0 ? 'true' : 'false')]),
                euTag('ram:ActualAmount', euAmount(abs($vat['discount']))),
                euTag('ram:Reason', euWord($doc['language'], 'discount')),
                euTag('ram:CategoryTradeTax', $tax($vat)),
            ]);
        }
    }
    $iban = $doc['bank']['iban'];
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . euTag('rsm:CrossIndustryInvoice', [
        euTag('rsm:ExchangedDocumentContext', [euTag('ram:GuidelineSpecifiedDocumentContextParameter', [euTag('ram:ID', 'urn:cen.eu:en16931:2017')])]),
        euTag('rsm:ExchangedDocument', [
            euTag('ram:ID', $doc['number']), euTag('ram:TypeCode', '380'), $date('ram:IssueDateTime', $doc['date']),
            euTag('ram:IncludedNote', [euTag('ram:Content', $note)]),
        ]),
        euTag('rsm:SupplyChainTradeTransaction', [
            ...$lines,
            euTag('ram:ApplicableHeaderTradeAgreement', [euTag('ram:BuyerReference', $doc['reference']), $party('ram:SellerTradeParty', $seller), $party('ram:BuyerTradeParty', $buyer)]),
            euTag('ram:ApplicableHeaderTradeDelivery', [
                in_array('K', array_column($doc['vat'], 'category'), true)
                    ? euTag('ram:ShipToTradeParty', [euTag('ram:Name', $buyer['name']), euTag('ram:PostalTradeAddress', [euTag('ram:PostcodeCode', $buyer['zip']), euTag('ram:CityName', $buyer['city']), euTag('ram:CountryID', $buyer['country'])])]) : '',
                euTag('ram:ActualDeliverySupplyChainEvent', [$date('ram:OccurrenceDateTime', $doc['delivered'])]),
            ]) ?: '<ram:ApplicableHeaderTradeDelivery/>',
            euTag('ram:ApplicableHeaderTradeSettlement', [
                euTag('ram:PaymentReference', $doc['number']),
                euTag('ram:InvoiceCurrencyCode', $doc['currency']),
                $iban === '' ? '' : euTag('ram:SpecifiedTradeSettlementPaymentMeans', [
                    euTag('ram:TypeCode', $doc['currency'] === 'EUR' ? '58' : '30'),
                    euTag('ram:PayeePartyCreditorFinancialAccount', [euTag('ram:IBANID', $iban), euTag('ram:AccountName', $doc['bank']['holder'])]),
                    euTag('ram:PayeeSpecifiedCreditorFinancialInstitution', [euTag('ram:BICID', $doc['bank']['bic'])]),
                ]),
                ...$taxes,
                ...$discounts,
                euTag('ram:SpecifiedTradePaymentTerms', [$date('ram:DueDateDateTime', $doc['due'])]),
                euTag('ram:SpecifiedTradeSettlementHeaderMonetarySummation', [
                    euTag('ram:LineTotalAmount', euAmount($doc['lines_total'])),
                    $doc['discount'] < 0 ? euTag('ram:ChargeTotalAmount', euAmount(-$doc['discount'])) : '',
                    $doc['discount'] > 0 ? euTag('ram:AllowanceTotalAmount', euAmount($doc['discount'])) : '',
                    euTag('ram:TaxBasisTotalAmount', euAmount($doc['base'])),
                    euTag('ram:TaxTotalAmount', euAmount($doc['tax']), ['currencyID' => $doc['currency']]),
                    euTag('ram:GrandTotalAmount', euAmount($doc['total'])),
                    $doc['paid'] != 0 ? euTag('ram:TotalPrepaidAmount', euAmount($doc['paid'])) : '',
                    euTag('ram:DuePayableAmount', euAmount($doc['to_pay'])),
                ]),
            ]),
        ]),
    ], [
        'xmlns:rsm' => 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100',
        'xmlns:ram' => 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100',
        'xmlns:udt' => 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100',
    ]);
}

/** The e-invoice as UBL - XRechnung or Peppol, whichever the client takes. */
function euUbl(array $doc): string
{
    [$seller, $buyer, $note] = euShared($doc);
    $xrechnung = $doc['format'] === 'xrechnung';
    $amount = fn(string $name, float $value) => euTag("cbc:$name", euAmount($value), ['currencyID' => $doc['currency']]);
    $scheme = fn(string $id = 'VAT') => euTag('cac:TaxScheme', [euTag('cbc:ID', $id)]);
    $category = fn(string $name, array $vat, array $reason = []) => euTag("cac:$name", [euTag('cbc:ID', $vat['category']), $vat['category'] === 'O' ? '' : euTag('cbc:Percent', euPercent($vat['rate'])), ...$reason, $scheme()]);
    $party = fn(string $name, array $p) => euTag("cac:$name", [euTag('cac:Party', [
        $p['endpoint'] ? euTag('cbc:EndpointID', $p['endpoint'][1], ['schemeID' => $p['endpoint'][0]]) : '',
        euTag('cac:PartyIdentification', [euTag('cbc:ID', $p['id'] ?? '')]),
        euTag('cac:PartyName', [euTag('cbc:Name', $p['name'])]),
        euTag('cac:PostalAddress', [
            euTag('cbc:StreetName', $p['lines'][0] ?? ''), euTag('cbc:AdditionalStreetName', $p['lines'][1] ?? ''),
            euTag('cbc:CityName', $p['city']), euTag('cbc:PostalZone', $p['zip']), euTag('cbc:CountrySubentity', $p['state']),
            euTag('cac:AddressLine', [euTag('cbc:Line', $p['lines'][2] ?? '')]),
            euTag('cac:Country', [euTag('cbc:IdentificationCode', $p['country'])]),
        ]),
        $p['vat'] === '' ? '' : euTag('cac:PartyTaxScheme', [euTag('cbc:CompanyID', $p['vat']), $scheme()]),
        isset($p['id']) && $p['tax'] !== '' ? euTag('cac:PartyTaxScheme', [euTag('cbc:CompanyID', $p['tax']), $scheme('TAX')]) : '',
        euTag('cac:PartyLegalEntity', [euTag('cbc:RegistrationName', $p['name']), euTag('cbc:CompanyID', $p['number'], ['schemeID' => $p['register']])]),
        euTag('cac:Contact', [euTag('cbc:Name', $p['contact']), euTag('cbc:Telephone', $p['phone']), euTag('cbc:ElectronicMail', $p['email'])]),
    ])]);

    // Danish law has its own code for a Danish account in kroner, which is in the IBAN
    $iban = $doc['bank']['iban'];
    $danish = $seller['country'] === 'DK' && $doc['currency'] !== 'EUR' && str_starts_with($iban, 'DK');
    $means = $danish ? '42' : ($doc['currency'] === 'EUR' || $seller['country'] === 'DK' ? '58' : '30');

    $taxes = $discounts = $lines = [];
    foreach ($doc['vat'] as $vat) {
        $code = ['AE' => 'VATEX-EU-AE', 'K' => 'VATEX-EU-IC', 'G' => 'VATEX-EU-G', 'O' => 'VATEX-EU-O'][$vat['category']] ?? '';
        $taxes[] = euTag('cac:TaxSubtotal', [$amount('TaxableAmount', $vat['base']), $amount('TaxAmount', $vat['tax']),
            $category('TaxCategory', $vat, $vat['category'] === 'Z' ? [] : [euTag('cbc:TaxExemptionReasonCode', $code), euTag('cbc:TaxExemptionReason', $vat['reason'])])]);
        if ($vat['discount'] != 0) {
            $discounts[] = euTag('cac:AllowanceCharge', [euTag('cbc:ChargeIndicator', $vat['discount'] < 0 ? 'true' : 'false'),
                euTag('cbc:AllowanceChargeReason', euWord($doc['language'], 'discount')), $amount('Amount', abs($vat['discount'])), $category('TaxCategory', $vat)]);
        }
    }
    foreach ($doc['lines'] as $i => $line) {
        $lines[] = euTag('cac:InvoiceLine', [
            euTag('cbc:ID', (string) ($i + 1)),
            euTag('cbc:InvoicedQuantity', euAmount($line['quantity']), ['unitCode' => 'C62']),
            $amount('LineExtensionAmount', $line['net']),
            euTag('cac:Item', [euTag('cbc:Description', $line['description']), euTag('cbc:Name', $line['name']), $category('ClassifiedTaxCategory', $line)]),
            euTag('cac:Price', [$amount('PriceAmount', $line['price'])]),
        ]);
    }
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . euTag('Invoice', [
        euTag('cbc:CustomizationID', 'urn:cen.eu:en16931:2017#compliant#' . ($xrechnung ? 'urn:xeinkauf.de:kosit:xrechnung_3.0' : 'urn:fdc:peppol.eu:2017:poacc:billing:3.0')),
        euTag('cbc:ProfileID', 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0'),
        euTag('cbc:ID', $doc['number']),
        euTag('cbc:IssueDate', $doc['date']),
        euTag('cbc:DueDate', $doc['due']),
        euTag('cbc:InvoiceTypeCode', '380'),
        euTag('cbc:Note', $note),
        euTag('cbc:DocumentCurrencyCode', $doc['currency']),
        euTag('cbc:BuyerReference', $doc['reference']),
        $party('AccountingSupplierParty', $seller),
        $party('AccountingCustomerParty', $buyer),
        euTag('cac:Delivery', [
            euTag('cbc:ActualDeliveryDate', $doc['delivered']),
            in_array('K', array_column($doc['vat'], 'category'), true)
                ? euTag('cac:DeliveryLocation', [euTag('cac:Address', [euTag('cbc:CityName', $buyer['city']), euTag('cbc:PostalZone', $buyer['zip']), euTag('cac:Country', [euTag('cbc:IdentificationCode', $buyer['country'])])])]) : '',
        ]),
        $iban === '' ? '' : euTag('cac:PaymentMeans', [
            euTag('cbc:PaymentMeansCode', $means),
            euTag('cbc:PaymentID', $doc['number']),
            euTag('cac:PayeeFinancialAccount', [
                euTag('cbc:ID', $danish ? substr($iban, 8) : $iban), euTag('cbc:Name', $doc['bank']['holder']),
                euTag('cac:FinancialInstitutionBranch', [euTag('cbc:ID', $danish ? substr($iban, 4, 4) : $doc['bank']['bic'])]),
            ]),
        ]),
        ...$discounts,
        euTag('cac:TaxTotal', [$amount('TaxAmount', $doc['tax']), ...$taxes]),
        euTag('cac:LegalMonetaryTotal', [
            $amount('LineExtensionAmount', $doc['lines_total']),
            $amount('TaxExclusiveAmount', $doc['base']),
            $amount('TaxInclusiveAmount', $doc['total']),
            $doc['discount'] > 0 ? $amount('AllowanceTotalAmount', $doc['discount']) : '',
            $doc['discount'] < 0 ? $amount('ChargeTotalAmount', -$doc['discount']) : '',
            $doc['paid'] != 0 ? $amount('PrepaidAmount', $doc['paid']) : '',
            $amount('PayableAmount', $doc['to_pay']),
        ]),
        ...$lines,
    ], [
        'xmlns' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
        'xmlns:cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        'xmlns:cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
    ]);
}
