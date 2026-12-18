<?php

/* European invoices: amounts, what is missing, the files, who may do what. Run by tests/pages.php, signed in as an admin. */

$_SERVER['DOCUMENT_ROOT'] = $itflow;
require_once __DIR__ . '/agent/parts/words.php';
$eu = '/agent/custom/european-invoices/';
require "$itflow/config.php";
$sql = fn(string $query) => $mysqli->query($query) ? $mysqli->insert_id : check("the test's own SQL", false, $mysqli->error . " $query");
$one = fn(string $query) => $mysqli->query($query)->fetch_row()[0] ?? null;
$plain = fn(string $html) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));

// ---------- the wording is whole in every language ----------
foreach (EU_INVOICE_WORDS as $language => $words) {
    $holes = fn(string $text) => preg_match_all('/\{\w+\}/', $text, $m) ? array_unique($m[0]) : [];
    $off = array_filter(array_keys(EU_INVOICE_WORDS['en']), fn($key) => empty($words[$key]) || array_diff($holes(EU_INVOICE_WORDS['en'][$key]), $holes($words[$key])) || array_diff($holes($words[$key]), $holes(EU_INVOICE_WORDS['en'][$key])));
    check("words: nothing missing in $language", !$off && count($words) === count(EU_INVOICE_WORDS['en']), implode(', ', $off));
}

// ---------- your details ----------
[$status, $page] = ask($eu);
$token = preg_match('/name="csrf_token" value="([^"]+)"/', $page, $m) ? $m[1] : '';
$send = fn(array $fields) => ask($eu, $fields + ['csrf_token' => $token]);
check('details: asked for first', $status === 200 && str_contains($page, 'id="yours"'), $plain($page));
check('not without signing in', askSignedOut($eu)[0] === 302 && askSignedOut("{$eu}file.php?invoice=1&as=pdf")[0] === 302);
$send(['do' => 'yours', 'iban' => 'DE89 3704 0044 0532 0130 01']);
check('details: a mistyped IBAN is refused', $one('SELECT COUNT(*) FROM mod_european_invoices__settings') == 0);
$send(['do' => 'yours', 'iban' => 'DE89370400440532013000', 'peppol_id' => 'hello']);
check('details: a mistyped Peppol ID is refused', $one('SELECT COUNT(*) FROM mod_european_invoices__settings') == 0);
ask($eu, ['do' => 'yours', 'iban' => 'DE89370400440532013000', 'csrf_token' => 'wrong']);
check('details: nothing changes without a valid token', $one('SELECT COUNT(*) FROM mod_european_invoices__settings') == 0);
$company = $mysqli->query('SELECT * FROM companies WHERE company_id = 1')->fetch_assoc();
$sql("UPDATE companies SET company_name = 'Muster & Söhne GmbH', company_address = 'Hauptstraße 12', company_city = 'Berlin', company_zip = '10115', company_country = 'Germany', company_tax_id = 'DE123456788', company_email = 'rechnung@example.com', company_phone = '3012345678', company_phone_country_code = '49' WHERE company_id = 1");
$send(['do' => 'yours', 'iban' => ' de89 3704 0044 0532 0130 00 ', 'bic' => 'cobadeffxxx', 'language' => 'de', 'peppol_id' => '9930:DE123456788', 'delivered' => '1']);
check('details: kept without spaces', $one('SELECT settings_iban FROM mod_european_invoices__settings') === 'DE89370400440532013000');

// ---------- an invoice with two rates and a discount ----------
$vat19 = $sql("INSERT INTO taxes SET tax_name = 'USt', tax_percent = 19");
$vat7 = $sql("INSERT INTO taxes SET tax_name = 'USt', tax_percent = 7");
$client = $sql("INSERT INTO clients SET client_name = 'Café <b>Grün</b>', client_currency_code = 'EUR'");
$sql("INSERT INTO locations SET location_name = 'HQ', location_address = 'Markt 1', location_city = 'Köln', location_zip = '50667', location_country = 'Germany', location_primary = 1, location_client_id = $client");
$sql("INSERT INTO contacts SET contact_name = 'Kim', contact_email = 'kim@example.com', contact_billing = 1, contact_client_id = $client");
$make = function (int $number, int $client, array $lines, float $discount = 0, string $status = 'Sent') use ($sql): int {
    $id = $sql("INSERT INTO invoices SET invoice_prefix = 'EU-', invoice_number = $number, invoice_status = '$status', invoice_date = '2026-12-18', invoice_due = '2027-01-17', invoice_currency_code = 'EUR',
        invoice_url_key = 'x', invoice_client_id = $client, invoice_category_id = 0, invoice_discount_amount = $discount");
    $total = -$discount;
    foreach ($lines as [$name, $quantity, $price, $tax_id, $tax]) {
        $net = round($quantity * $price, 2);
        $sql("INSERT INTO invoice_items SET item_name = '$name', item_quantity = $quantity, item_price = $price, item_subtotal = $net, item_tax = $tax, item_total = " . ($net + $tax) . ", item_tax_id = $tax_id, item_invoice_id = $id");
        $total += $net + $tax;
    }
    $sql("UPDATE invoices SET invoice_amount = $total WHERE invoice_id = $id");
    return $id;
};
// 1000.00 and 100.00 less 110.00: 100.00 off the first, 10.00 off the second
$mixed = $make(1, $client, [['Service', 4, 250, $vat19, 171], ['Book', 2, 50, $vat7, 6.3]], 110);
$file = fn(int $id, string $as) => ask("{$eu}file.php?invoice=$id&as=$as");
$inside = function (string $pdf): string {
    // The attached file is the one stream that is XML once unpacked
    preg_match_all('/\/EmbeddedFile.*?stream\n(.*?)\nendstream/s', $pdf, $m);
    return $m[1] ? (string) @gzuncompress($m[1][0]) : '';
};
$read = function (string $xml): ?SimpleXMLElement {
    $read = @simplexml_load_string($xml);
    if ($read !== false) {
        foreach (['cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2', 'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
            'ram' => 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100'] as $short => $space) {
            $read->registerXPathNamespace($short, $space);
        }
    }
    return $read === false ? null : $read;
};
$at = fn(?SimpleXMLElement $xml, string $path) => implode('|', array_map('strval', $xml === null ? [] : ($xml->xpath($path) ?: [])));
[$status, $pdf] = $file($mixed, 'pdf');
$cii = $read($inside($pdf));
check('PDF: opens, and has the e-invoice inside', $status === 200 && str_starts_with($pdf, '%PDF-') && $cii !== null && str_contains($pdf, '/AFRelationship /Alternative'), substr($pdf, 0, 300));
check('e-invoice: the discount is shared over the rates', $at($cii, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:BasisAmount') === '900.00|90.00', $at($cii, '//ram:BasisAmount'));
check('e-invoice: adds up to what ITFlow says', $at($cii, '//ram:DuePayableAmount') === '1167.30' && $at($cii, '//ram:TaxTotalAmount') === '177.30' && $one("SELECT invoice_amount FROM invoices WHERE invoice_id = $mixed") == 1167.30, $at($cii, '//ram:DuePayableAmount'));
check('e-invoice: names are kept as they are', $at($cii, '//ram:BuyerTradeParty/ram:Name') === 'Café <b>Grün</b>', $at($cii, '//ram:BuyerTradeParty/ram:Name'));
[, $page] = ask($eu);
check('list: shows it as ready, and the name as text', str_contains($page, 'In the PDF') && str_contains($page, 'Café &lt;b&gt;Grün') && !str_contains($page, '<b>Grün'), $plain($page));
check('list: says how to make one', str_contains($page, 'href="/agent/invoices.php"') && str_contains($page, 'A green tick means'), $plain($page));
check('list: no errors', !preg_match('/(Fatal error|Warning|Notice|Deprecated):/', strip_tags($page)), $plain($page));
$sql("INSERT INTO payments SET payment_date = '2027-01-10', payment_amount = 1167.30, payment_currency_code = 'EUR', payment_account_id = 0, payment_invoice_id = $mixed");
check('e-invoice: stays the same when it is paid later', $at($read($inside($file($mixed, 'pdf')[1])), '//ram:DuePayableAmount') === '1167.30');
$sql("UPDATE payments SET payment_date = '2026-12-01', payment_amount = 100 WHERE payment_invoice_id = $mixed");
$paid = $read($inside($file($mixed, 'pdf')[1]));
check('e-invoice: takes off what was paid before', $at($paid, '//ram:DuePayableAmount') === '1067.30' && $at($paid, '//ram:TotalPrepaidAmount') === '100.00');

// ---------- XRechnung and Peppol ----------
[$status, , $to] = $file($mixed, 'xml');
check('XML: only for a client who takes it', $status === 302, $to);
$choose = fn(int $client, array $fields) => $send(['do' => 'client', 'client_id' => $client] + $fields);
$choose($client, ['format' => 'xrechnung', 'language' => 'de']);
check('XRechnung: waits for the Leitweg-ID', $file($mixed, 'xml')[0] === 302 && str_contains(ask($eu)[1], 'Leitweg-ID'));
$choose($client, ['format' => 'xrechnung', 'language' => 'de', 'reference' => '04011000-12345-34']);
[$status, $xml] = $file($mixed, 'xml');
$ubl = $read($xml);
check('XRechnung: says it is one, for the right buyer', $status === 200 && str_ends_with($at($ubl, '//cbc:CustomizationID'), 'xrechnung_3.0') && $at($ubl, '//cbc:BuyerReference') === '04011000-12345-34', substr($xml, 0, 400));
check('XRechnung: same amounts', $at($ubl, '//cbc:TaxableAmount') === '900.00|90.00' && $at($ubl, '//cbc:PayableAmount') === '1067.30', $at($ubl, '//cbc:TaxableAmount'));
$choose($client, ['format' => 'peppol', 'language' => 'de', 'reference' => 'PO-1']);
check('Peppol: waits for the client\'s Peppol ID', $file($mixed, 'xml')[0] === 302);
$choose($client, ['format' => 'peppol', 'language' => 'de', 'reference' => 'PO-1', 'peppol_id' => '0088: 5412345000013']);
check('Peppol: goes to that ID', $at($read($file($mixed, 'xml')[1]), '//cac:AccountingCustomerParty//cbc:EndpointID') === '5412345000013');

// ---------- no VAT needs a reason ----------
$french = $sql("INSERT INTO clients SET client_name = 'Lyon SARL', client_currency_code = 'EUR', client_tax_id_number = 'FR 40 303 265 045'");
$sql("INSERT INTO locations SET location_name = 'HQ', location_address = '12 rue', location_city = 'Lyon', location_zip = '69002', location_country = 'France', location_primary = 1, location_client_id = $french");
$without = $make(2, $french, [['Support', 2, 100, 0, 0]]);
[, $pdf] = $file($without, 'pdf');
check('no VAT: without a reason it is a plain PDF, and the list asks for it', str_starts_with($pdf, '%PDF-') && $inside($pdf) === '' && str_contains(ask($eu)[1], 'Say why there is no VAT'));
$choose($french, ['language' => 'fr', 'no_vat' => 'AE']);
$cii = $read($inside($file($without, 'pdf')[1]));
check('no VAT: reverse charge in the client\'s language', $at($cii, '//ram:ExemptionReason') === 'Autoliquidation' && $at($cii, '//ram:ExemptionReasonCode') === 'VATEX-EU-AE' && str_contains((string) $cii?->asXML(), 'FR40303265045'), (string) $cii?->asXML());

// ---------- what can't be one ----------
$after = $make(3, $client, [['Service', 1, 1000, $vat19, 190]], 100);
check('discount after tax: a plain PDF, and the list says why', $inside($file($after, 'pdf')[1]) === '' && str_contains(ask($eu)[1], 'Take discounts off before tax'));
$draft = $make(4, $client, [['Service', 1, 100, $vat19, 19]], 0, 'Draft');
check('draft: a preview without an e-invoice', str_starts_with($file($draft, 'pdf')[1], '%PDF-') && $inside($file($draft, 'pdf')[1]) === '' && $file($draft, 'xml')[0] === 302);
check('an invoice that isn\'t there', $file(999999, 'pdf')[0] === 302);
$negative = $make(5, $client, [['Laptop', 2, 500, $vat19, 190], ['Old laptop', 1, -100, $vat19, -19]]);
$ubl = $read($file($negative, 'xml')[1]);
check('a line below zero: the quantity is, not the price', $at($ubl, '//cbc:PriceAmount') === '500.00|100.00' && $at($ubl, '//cbc:InvoicedQuantity') === '2.00|-1.00', $at($ubl, '//cbc:PriceAmount'));

// ---------- sending ----------
$sql("UPDATE settings SET config_smtp_provider = 'standard_smtp', config_smtp_host = 'mail.example.com', config_smtp_port = 587, config_mail_from_email = 'itflow@example.com', config_mail_from_name = 'Test', config_invoice_from_email = 'itflow@example.com', config_invoice_from_name = 'Test' WHERE company_id = 1");
$sql("DELETE FROM email_queue");
[, $page] = ask("$eu?send=$draft");
check('sending: offers the billing contact', str_contains($page, 'id="send"') && str_contains($page, 'kim@example.com'), $plain($page));
$kim = $one("SELECT contact_id FROM contacts WHERE contact_email = 'kim@example.com'");
$send(['do' => 'send', 'invoice_id' => $draft]);
check('sending: not to nobody', $one('SELECT COUNT(*) FROM email_queue') == 0 && $one("SELECT invoice_status FROM invoices WHERE invoice_id = $draft") === 'Draft');
$choose($client, ['format' => 'xrechnung', 'language' => 'de', 'reference' => '04011000-12345-34']);
$send(['do' => 'send', 'invoice_id' => $draft, 'contacts' => [$kim], 'note' => 'Danke!']);
$mail = $mysqli->query('SELECT * FROM email_queue')->fetch_all(MYSQLI_ASSOC);
if (count($mail) === 1) {
    $files = json_decode($mail[0]['email_attachments'], true);
    check('sending: in the client\'s language, with both files', $mail[0]['email_recipient'] === 'kim@example.com' && str_starts_with($mail[0]['email_subject'], 'Rechnung EU-4 von') && str_contains($mail[0]['email_content'], 'Guten Tag Kim')
        && !str_contains($mail[0]['email_content'], 'Hello') && count($files) === 2 && str_starts_with((string) file_get_contents("$itflow/{$files[0]['path']}"), '%PDF-') && str_contains((string) file_get_contents("$itflow/{$files[1]['path']}"), 'xrechnung_3.0'), json_encode($mail[0]));
    check('sending: the draft is sent, and its PDF is no draft', $one("SELECT invoice_status FROM invoices WHERE invoice_id = $draft") === 'Sent' && $inside((string) file_get_contents("$itflow/{$files[0]['path']}")) !== '');
} else {
    check('sending: one email in the queue', false, count($mail) . ' emails. ' . $plain(ask($eu)[1]));
}

// ---------- who may do what ----------
$role = $one('SELECT user_role_id FROM users WHERE user_id = 1');
$other = $sql("INSERT INTO user_roles SET role_name = 'Viewer', role_is_admin = 0");
$sales = $one("SELECT module_id FROM modules WHERE module_name = 'module_sales'");
$sql("INSERT INTO user_role_permissions SET user_role_id = $other, module_id = $sales, user_role_permission_level = 1");
$sql("UPDATE users SET user_role_id = $other WHERE user_id = 1");
[$status, $page] = ask($eu);
check('somebody who may only look: sees the list, and no way to change or send', $status === 200 && str_contains($page, 'EU-1') && !str_contains($page, '?send=') && !str_contains($page, '?yours=') && !str_contains($page, '?client='), $plain($page));
$before = $one('SELECT CONCAT((SELECT COUNT(*) FROM email_queue), (SELECT settings_iban FROM mod_european_invoices__settings), (SELECT GROUP_CONCAT(client_language) FROM mod_european_invoices__clients))');
$send(['do' => 'yours', 'iban' => 'NL91ABNA0417164300']);
$choose($client, ['language' => 'pl']);
$send(['do' => 'send', 'invoice_id' => $mixed, 'contacts' => [$kim]]);
check('somebody who may only look: can\'t do it by hand either', $before === $one('SELECT CONCAT((SELECT COUNT(*) FROM email_queue), (SELECT settings_iban FROM mod_european_invoices__settings), (SELECT GROUP_CONCAT(client_language) FROM mod_european_invoices__clients))'));
$sql("UPDATE user_role_permissions SET user_role_permission_level = 2 WHERE user_role_id = $other");
$sql("INSERT INTO user_client_permissions SET user_id = 1, client_id = $client, permission_type = 'deny'");
[, $page] = ask($eu);
check('a client they may not see: not in the list, and no files', !str_contains($page, 'EU-1') && str_contains($page, 'EU-2') && $file($mixed, 'pdf')[0] === 302 && !str_contains(ask("$eu?client=$client")[1], 'id="client"'), $plain($page));
$sql('DELETE FROM user_client_permissions WHERE user_id = 1');
$sql("UPDATE users SET user_role_id = $role WHERE user_id = 1");
$sql("UPDATE companies SET company_name = '" . $mysqli->real_escape_string($company['company_name']) . "', company_country = '" . $mysqli->real_escape_string($company['company_country']) . "' WHERE company_id = 1");
foreach (['invoice', 'pdf', 'words', 'xml'] as $part) {
    [$status, $body] = askSignedOut("{$eu}parts/$part.php");
    check("parts/$part.php shows nothing on its own", trim(strip_tags($body)) === '' || $status !== 200, $body);
}
