<?php

/*
 * European invoices - one ITFlow invoice as the European standard (EN 16931) sees it, and what is still
 * missing before it can be an e-invoice. Amounts are the ones ITFlow has stored, never worked out anew,
 * so the files, ITFlow and the payment always agree.
 */

require_once __DIR__ . '/words.php';

const EU_INVOICE_FORMATS = ['pdf' => 'PDF with the e-invoice inside', 'xrechnung' => 'XRechnung (German public sector)', 'peppol' => 'Peppol'];

// Why there is no VAT: the standard's category, and how it is asked for
const EU_INVOICE_NO_VAT = [
    'AE' => 'Reverse charge - services to a business in another EU country',
    'K' => 'Goods delivered to a business in another EU country',
    'G' => 'Goods exported out of the EU',
    'O' => 'Services to a business outside the EU',
    'Z' => 'Zero rate',
    'E' => 'Exempt - in your own words',
];

// The register a company number is from, where a country has one (ISO 6523), and how its numbers look
const EU_INVOICE_REGISTERS = [
    'BE' => ['0208', '/^[01]\d{9}$/', 'a Belgian enterprise number has 10 digits'],
    'DK' => ['0184', '/^\d{8}$/', 'a CVR number has 8 digits'],
    'FI' => ['0212', '/^\d{7}-\d$/', 'a Finnish Y-tunnus looks like 1234567-8'],
    'FR' => ['0002', '/^\d{9}$/', 'a SIREN has 9 digits'],
    'IS' => ['0196', '/^\d{10}$/', 'a kennitala has 10 digits'],
    'NL' => ['0106', '/^\d{8}$/', 'a KVK number has 8 digits'],
    'NO' => ['0192', '/^\d{9}$/', 'an organisasjonsnummer has 9 digits'],
    'SE' => ['0007', '/^\d{10}$/', 'an organisationsnummer has 10 digits'],
];

function euInvoiceSettings(): array
{
    global $mysqli;
    return mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT * FROM mod_european_invoices__settings WHERE settings_id = 1'))
        ?: ['settings_id' => 0, 'settings_language' => 'en', 'settings_holder' => '', 'settings_iban' => '', 'settings_bic' => '', 'settings_company_number' => '', 'settings_peppol_id' => '',
            'settings_contact' => '', 'settings_phone' => '', 'settings_email' => '', 'settings_no_vat' => '', 'settings_no_vat_text' => '', 'settings_delivered' => 1];
}

function euInvoiceClient(int $client_id): array
{
    global $mysqli;
    return mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM mod_european_invoices__clients WHERE client_id = $client_id"))
        ?: ['client_id' => $client_id, 'client_language' => '', 'client_format' => 'pdf', 'client_reference' => '', 'client_company_number' => '', 'client_peppol_id' => '', 'client_no_vat' => '', 'client_no_vat_text' => ''];
}

/** A country's two letters, from its name as ITFlow keeps it - '' when there is none. */
function euCountry(?string $name): string
{
    static $codes = null;
    if ($codes === null) {
        require $_SERVER['DOCUMENT_ROOT'] . '/includes/settings_localization_array.php';
        $codes = array_change_key_case($country_iso2_array);
    }
    return strtoupper($codes[strtolower(trim((string) $name))] ?? '');
}

/** Is it an IBAN, with the right check digits? */
function euIbanValid(string $iban): bool
{
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
        return false;
    }
    $rest = 0;
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $sign) {
        $value = ctype_digit($sign) ? intval($sign) : ord($sign) - 55;
        $rest = ($rest * ($value > 9 ? 100 : 10) + $value) % 97;
    }
    return $rest === 1;
}

/** A Peppol ID as its scheme and number - null when it isn't one. */
function euPeppolId(string $id): ?array
{
    return preg_match('/^(\d{4}):([A-Za-z0-9][A-Za-z0-9.:_-]*)$/', $id, $m) ? [$m[1], $m[2]] : null;
}

/** A tax number is a VAT ID when it starts with its country's letters. ['vat' => ..., 'tax' => ...], one of them '' */
function euTaxNumber(?string $number, string $country): array
{
    $short = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $number));
    $letters = ['GR' => 'EL', 'GB' => '(?:GB|XI)'][$country] ?? ($country === '' ? '[A-Z]{2}' : $country);
    $vat = preg_match("/^{$letters}[A-Z0-9]{4,}$/", $short) || preg_match('/^(AT|BE|BG|CY|CZ|DE|DK|EE|EL|ES|FI|FR|HR|HU|IE|IT|LT|LU|LV|MT|NL|PL|PT|RO|SE|SI|SK|XI)[A-Z0-9]*\d{2}[A-Z0-9]*$/', $short);
    return ['vat' => $vat ? $short : '', 'tax' => $vat ? '' : trim((string) $number)];
}

/** A company number as its register writes it. [number, the register's code or ''] */
function euCompanyNumber(string $number, string $country): array
{
    if (trim($number) === '' || !isset(EU_INVOICE_REGISTERS[$country])) {
        return [trim($number), ''];
    }
    $number = $country === 'FI' ? (string) preg_replace('/[^\d-]/', '', $number) : (string) preg_replace('/\D/', '', $number);
    return [$number, EU_INVOICE_REGISTERS[$country][0]];
}

/**
 * Everything about one invoice that goes in a file. $row is billingRow('invoice', id). Amounts are
 * rounded to the cent; 'problems' is what keeps it from being an e-invoice, see euProblems().
 */
function euInvoice(array $row): array
{
    global $mysqli;
    $settings = euInvoiceSettings();
    $client = euInvoiceClient(intval($row['invoice_client_id']));
    $company = billingCompany();
    $to = billingBillTo($row['invoice_client_id']);
    $items = billingItems('invoice', $row['invoice_id']);
    $language = isset(EU_INVOICE_WORDS[$client['client_language']]) ? $client['client_language'] : $settings['settings_language'];
    $no_vat = $client['client_no_vat'] !== '' ? [$client['client_no_vat'], $client['client_no_vat_text']] : [$settings['settings_no_vat'], $settings['settings_no_vat_text']];

    $seller_country = euCountry($company['company_country'] ?? '');
    $buyer_country = euCountry($to['location_country'] ?? '');
    $seller_tax = euTaxNumber($company['company_tax_id'] ?? '', $seller_country);
    $buyer_tax = euTaxNumber($to['client_tax_id_number'] ?? '', $buyer_country);
    [$seller_number, $seller_register] = euCompanyNumber($settings['settings_company_number'], $seller_country);
    [$buyer_number, $buyer_register] = euCompanyNumber($client['client_company_number'], $buyer_country);

    $doc = [
        'id' => intval($row['invoice_id']), 'client_id' => intval($row['invoice_client_id']), 'number' => billingNumber('invoice', $row), 'draft' => $row['invoice_status'] === 'Draft',
        'date' => $row['invoice_date'], 'due' => $row['invoice_due'], 'currency' => strtoupper((string) $row['invoice_currency_code']), 'language' => $language, 'format' => $client['client_format'],
        'scope' => trim((string) $row['invoice_scope']), 'note' => trim((string) $row['invoice_note']), 'reference' => $client['client_reference'],
        'delivered' => $settings['settings_delivered'] == 1 || $no_vat[0] === 'K' ? $row['invoice_date'] : '',
        'seller' => ['name' => trim((string) ($company['company_name'] ?? '')), 'address' => trim((string) ($company['company_address'] ?? '')), 'city' => trim((string) ($company['company_city'] ?? '')),
            'state' => trim((string) ($company['company_state'] ?? '')), 'zip' => trim((string) ($company['company_zip'] ?? '')), 'country' => $seller_country, 'vat' => $seller_tax['vat'], 'tax' => $seller_tax['tax'],
            'number' => $seller_number, 'register' => $seller_register, 'peppol' => euPeppolId($settings['settings_peppol_id']),
            'contact' => $settings['settings_contact'] ?: trim((string) ($company['company_name'] ?? '')), 'phone' => $settings['settings_phone'] ?: (string) ($company['phone_display'] ?? ''),
            'email' => $settings['settings_email'] ?: trim((string) ($company['company_email'] ?? '')), 'website' => trim((string) ($company['company_website'] ?? '')), 'logo' => (string) ($company['logo_path'] ?? '')],
        'buyer' => ['name' => trim((string) ($to['client_name'] ?? '')), 'address' => trim((string) ($to['location_address'] ?? '')), 'city' => trim((string) ($to['location_city'] ?? '')),
            'state' => trim((string) ($to['location_state'] ?? '')), 'zip' => trim((string) ($to['location_zip'] ?? '')), 'country' => $buyer_country, 'vat' => $buyer_tax['vat'], 'tax' => $buyer_tax['tax'],
            'number' => $buyer_number, 'register' => $buyer_register, 'peppol' => euPeppolId($client['client_peppol_id']),
            'contact' => trim((string) $to['contact_name']), 'phone' => '', 'email' => trim((string) $to['contact_email'])],
        'bank' => ['holder' => $settings['settings_holder'] ?: trim((string) ($company['company_name'] ?? '')), 'iban' => $settings['settings_iban'], 'bic' => $settings['settings_bic']],
        'lines' => [], 'vat' => [],
    ];

    // The discount, shared over the lines the way ITFlow does it
    $discount = round(floatval($row['invoice_discount_amount']), 2);
    $percent = isset($row['invoice_discount_percent']) ? floatval($row['invoice_discount_percent']) : null;
    $shares = billingDiscountShares($percent === null ? $items : array_filter($items, 'billingLineDiscountable'), $discount);

    $odd = [];
    foreach ($items as $item) {
        $net = round(floatval($item['item_subtotal']), 2);
        $tax = round(floatval($item['item_tax']), 2);
        $quantity = round(floatval($item['item_quantity']), 2);
        $price = round(floatval($item['item_price']), 2);
        $rate = round(floatval($item['tax_percent'] ?? 0), 4);
        $category = $rate > 0 ? 'S' : $no_vat[0];
        if ($tax != 0 && $rate <= 0) {
            $odd['rate'] = true;
        }
        if (count(taxRow($item['item_tax_id'])['components'] ?? []) > 1) {
            $odd['parts'] = true;
        }
        // A price can't be below zero in the standard, a quantity can
        if ($price < 0) {
            [$quantity, $price] = [-$quantity, -$price];
        }
        $name = trim((string) $item['item_name']);
        $description = trim((string) $item['item_description']);
        if (round($quantity * $price, 2) != $net) {
            $description = trim(euNumber($language, $quantity) . ' x ' . euMoney($language, $price, $doc['currency']) . "\n$description");
            [$quantity, $price] = [$net < 0 ? -1.0 : 1.0, abs($net)];
        }
        $doc['lines'][] = ['name' => $name !== '' ? $name : ($description !== '' ? mb_substr(strtok($description, "\n"), 0, 100) : '-'), 'description' => $name !== '' ? $description : '',
            'quantity' => $quantity, 'price' => $price, 'net' => $net, 'category' => $category, 'rate' => $rate];
        $group = &$doc['vat']["$category $rate"];
        $group ??= ['category' => $category, 'rate' => $rate, 'lines' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'count' => 0];
        $group['lines'] = round($group['lines'] + $net, 2);
        $group['discount'] = round($group['discount'] + ($shares[intval($item['item_id'])] ?? 0), 2);
        $group['tax'] = round($group['tax'] + $tax, 2);
        $group['count']++;
        unset($group);
    }
    krsort($doc['vat'], SORT_NATURAL);
    foreach ($doc['vat'] as &$group) {
        $group['base'] = round($group['lines'] - $group['discount'], 2);
        $group['reason'] = $group['category'] === 'S' || $group['category'] === '' ? '' : ($group['category'] === 'E' ? $no_vat[1] : euWord($language, $group['category']));
        // Each line's VAT is to the cent, so together they may be off by as much as the cents they were rounded by
        if (abs($group['tax'] - $group['base'] * $group['rate'] / 100) > 0.0051 * ($group['count'] + 1)) {
            $odd['tax'] = true;
        }
    }
    unset($group);

    $sum = fn(string $key) => round(array_sum(array_column($doc['vat'], $key)), 2);
    $doc['lines_total'] = $sum('lines');
    $doc['discount'] = $sum('discount');
    $doc['base'] = $sum('base');
    $doc['tax'] = $sum('tax');
    $doc['total'] = round($doc['base'] + $doc['tax'], 2);
    // Only what was paid by the day it was made: an invoice stays the same when it is paid later
    $paid = mysqli_fetch_row(mysqli_query($mysqli, "SELECT COALESCE(SUM(payment_amount), 0) FROM payments WHERE payment_invoice_id = {$doc['id']} AND payment_date <= '" . escapeSql($doc['date']) . "'"));
    $doc['paid'] = round(floatval($paid[0]), 2);
    $doc['to_pay'] = round($doc['total'] - $doc['paid'], 2);
    if ($doc['discount'] != $discount || $doc['total'] != round(floatval($row['invoice_amount']), 2)) {
        $odd['sum'] = true;
    }
    $doc['problems'] = euProblems($doc, $odd, $settings);
    return $doc;
}

/**
 * What is missing or wrong, by whose it is: 'you' (the same for every invoice), 'client' or 'invoice'.
 * Each is [what to do, where]. Empty means the file passes the standard's own rules.
 */
function euProblems(array $doc, array $odd, array $settings): array
{
    $out = ['you' => [], 'client' => [], 'invoice' => []];
    $seller = $doc['seller'];
    $buyer = $doc['buyer'];
    $company = '/admin/settings_company.php';
    $yours = '/agent/custom/european-invoices/?yours=1#yours';
    $theirs = "/agent/custom/european-invoices/?client={$doc['client_id']}#client";
    $client = "/agent/client_overview.php?client_id={$doc['client_id']}";
    $places = "/agent/locations.php?client_id={$doc['client_id']}";
    $xrechnung = $doc['format'] === 'xrechnung';
    $peppol = $doc['format'] === 'peppol';
    $categories = array_column($doc['vat'], 'category');
    $german = $seller['country'] === 'DE' && $buyer['country'] === 'DE';

    if (!$settings['settings_id']) {
        $out['you']['setup'] = ['Fill in Your details once', $yours];
    }
    // Who it is from
    if ($seller['country'] === '') {
        $out['you']['country'] = ['Choose your country', $company];
    }
    if ($seller['name'] === '') {
        $out['you']['name'] = ['Write your company\'s name', $company];
    }
    if (($xrechnung || $peppol) && ($seller['address'] === '' || $seller['city'] === '' || $seller['zip'] === '')) {
        $out['you']['address'] = ['Fill in your whole address', $company];
    }
    if ($seller['vat'] === '' && ($seller['tax'] === '' || array_intersect($categories, ['AE', 'K', 'G']) || (in_array('S', $categories, true) && $seller['country'] !== 'DE'))) {
        $out['you']['vat'] = ['Write your VAT ID as the tax ID, with the country\'s letters first, like ' . ($seller['country'] === 'GR' ? 'EL' : ($seller['country'] ?: 'DE')) . '123456789', $company];
    }
    if (isset(EU_INVOICE_REGISTERS[$seller['country']])) {
        [, $looks, $hint] = EU_INVOICE_REGISTERS[$seller['country']];
        if ($seller['number'] !== '' && !preg_match($looks, $seller['number'])) {
            $out['you']['number'] = ["Check your company number: $hint", $yours];
        } elseif ($seller['number'] === '' && in_array($seller['country'], ['DK', 'NL', 'IS'], true)) {
            $out['you']['number'] = ["Write your company number: $hint", $yours];
        }
    }
    if ($xrechnung && $doc['bank']['iban'] === '' || $peppol && $doc['bank']['iban'] === '' && ($german || $seller['country'] === 'NL')) {
        $out['you']['iban'] = ['Write your IBAN', $yours];
    }
    if (($xrechnung || $peppol && $german) && ($seller['phone'] === '' || $seller['email'] === '')) {
        $out['you']['contact'] = ['Write a phone number and an email address to reach you on', $yours];
    }
    if ($peppol && !$seller['peppol']) {
        $out['you']['peppol'] = ['Write your Peppol ID', $yours];
    }
    if ($xrechnung && !$seller['peppol'] && $seller['email'] === '') {
        $out['you']['contact'] = ['Write an email address to reach you on', $yours];
    }
    if ($peppol && $seller['country'] === 'NO' && !preg_match('/^NO\d{9}MVA$/', $seller['vat']) || $peppol && $seller['country'] === 'SE' && !preg_match('/^SE\d{12}$/', $seller['vat'])
        || $peppol && $seller['country'] === 'NL' && $seller['vat'] !== '' && !preg_match('/^NL\d{9}B\d{2}$/', $seller['vat'])) {
        $out['you']['vat'] = ['Check your VAT ID. It looks like ' . ['NO' => 'NO123456789MVA', 'SE' => 'SE123456789001', 'NL' => 'NL123456789B01'][$seller['country']], $company];
    }

    // Who it is for
    if ($buyer['country'] === '') {
        $out['client']['country'] = ['Choose the country of the client\'s primary location', $places];
    }
    if (($xrechnung || $peppol && ($german || $seller['country'] === 'NL' && $buyer['country'] === 'NL')) && ($buyer['city'] === '' || $buyer['zip'] === '' || $buyer['address'] === '')) {
        $out['client']['address'] = ['Fill in the whole address of the client\'s primary location', $places];
    }
    if (in_array('AE', $categories, true) && $buyer['vat'] === '' && $buyer['number'] === '' || in_array('K', $categories, true) && $buyer['vat'] === '') {
        $out['client']['vat'] = ['Write the client\'s VAT ID as their tax ID, with the country\'s letters first', $client];
    }
    if ($buyer['number'] !== '' && isset(EU_INVOICE_REGISTERS[$buyer['country']]) && !preg_match(EU_INVOICE_REGISTERS[$buyer['country']][1], $buyer['number'])) {
        $out['client']['number'] = ['Check the client\'s company number: ' . EU_INVOICE_REGISTERS[$buyer['country']][2], $theirs];
    }
    if ($peppol && $seller['country'] === 'NL' && $buyer['country'] === 'NL' && $buyer['number'] === '') {
        $out['client']['number'] = ['Write the client\'s KVK number', $theirs];
    }
    if (($xrechnung || $peppol) && $doc['reference'] === '') {
        $out['client']['reference'] = [$xrechnung ? 'Write the Leitweg-ID the client gave you as their reference' : 'Write the reference the client gave you', $theirs];
    }
    if ($peppol && !$buyer['peppol']) {
        $out['client']['peppol'] = ['Write the client\'s Peppol ID', $theirs];
    }
    if ($xrechnung && !$buyer['peppol'] && $buyer['email'] === '') {
        $out['client']['email'] = ['Give the client a billing contact with an email address', "/agent/contacts.php?client_id={$doc['client_id']}"];
    }

    // What is on it
    if (!$doc['lines']) {
        $out['invoice']['lines'] = ['There is nothing on it yet', "/agent/invoice.php?invoice_id={$doc['id']}"];
    }
    if (in_array('', $categories, true)) {
        $out['client']['no_vat'] = ['Say why there is no VAT', $theirs];
    }
    if (in_array('O', $categories, true) && count($doc['vat']) > 1) {
        $out['invoice']['mixed'] = ['Put what is outside the scope of VAT on an invoice of its own', "/agent/invoice.php?invoice_id={$doc['id']}"];
    }
    if (in_array('O', $categories, true) && $seller['number'] === '') {
        $out['you']['number'] = ['Write your company number', $yours];
    }
    if (in_array('E', $categories, true) && $doc['vat']['E 0']['reason'] === '') {
        $out['client']['no_vat'] = ['Write why it is exempt from VAT', $theirs];
    }
    if (isset($odd['parts'])) {
        $out['invoice']['parts'] = ['Use a tax rate that is one VAT rate, not several taxes together', '/admin/tax_rates.php'];
    } elseif (isset($odd['rate'])) {
        $out['invoice']['rate'] = ['Choose the tax rate again on lines whose rate no longer exists', "/agent/invoice.php?invoice_id={$doc['id']}"];
    } elseif (isset($odd['tax'])) {
        $out['invoice']['tax'] = [$doc['discount'] != 0 ? 'Take discounts off before tax. ITFlow took this one off after, which an e-invoice can\'t say' : 'The VAT on it doesn\'t match its rate',
            $doc['discount'] != 0 ? '/admin/settings_invoice.php' : "/agent/invoice.php?invoice_id={$doc['id']}"];
    } elseif (isset($odd['sum'])) {
        $out['invoice']['sum'] = ['Its lines don\'t add up to its total. Open it and save a line', "/agent/invoice.php?invoice_id={$doc['id']}"];
    }
    return $out;
}

/** Nothing missing - it can be an e-invoice. */
function euReady(array $doc): bool
{
    return !array_filter($doc['problems']);
}
