<?php

/*
 * European invoices - every invoice with its files, and every setting there is: your own details
 * (admins only), how each client wants theirs, and sending one in the client's language.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';
require_once __DIR__ . '/parts/pdf.php';

enforceUserPermission('module_sales');

const EU_INVOICE_PAGE = '/agent/custom/european-invoices/';
const EU_INVOICE_ROWS = 20;

$eu_can_edit = lookupUserPermission('module_sales') >= 2;
$eu_settings = euInvoiceSettings();

/** What was typed, at most that long, ready for SQL. */
function euTyped(string $name, int $length): string
{
    return escapeSql(mb_substr(trim((string) ($_POST[$name] ?? '')), 0, $length));
}

/** An IBAN, a BIC or a Peppol ID without the spaces it was typed with. */
function euSquashed(string $name): string
{
    return (string) preg_replace('/\s+/', '', (string) ($_POST[$name] ?? ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCSRFToken();
    $what = (string) ($_POST['do'] ?? '');
    $language = isset(EU_INVOICE_LANGUAGES[$_POST['language'] ?? '']) ? $_POST['language'] : '';
    $no_vat = isset(EU_INVOICE_NO_VAT[$_POST['no_vat'] ?? '']) ? $_POST['no_vat'] : '';
    $peppol = euSquashed('peppol_id');
    $wrong = $peppol !== '' && !euPeppolId($peppol) ? 'That isn\'t a Peppol ID. It is four digits, a colon and a number, like 0088:5412345000013.' : '';

    if ($what === 'yours') {
        enforceAdminPermission();
        $iban = strtoupper(euSquashed('iban'));
        $bic = strtoupper(euSquashed('bic'));
        if ($iban !== '' && !euIbanValid($iban)) {
            $wrong = 'That isn\'t a valid IBAN. Check it against your bank statement.';
        } elseif ($bic !== '' && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic)) {
            $wrong = 'That isn\'t a BIC. It has 8 or 11 letters and digits.';
        } elseif (trim((string) ($_POST['email'] ?? '')) !== '' && !filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL)) {
            $wrong = 'That isn\'t an email address.';
        }
        if ($wrong === '') {
            $fields = "settings_language = '" . ($language ?: 'en') . "', settings_holder = '" . euTyped('holder', 70) . "', settings_iban = '$iban', settings_bic = '$bic', settings_company_number = '" . euTyped('company_number', 50)
                . "', settings_peppol_id = '" . escapeSql($peppol) . "', settings_contact = '" . euTyped('contact', 100) . "', settings_phone = '" . euTyped('phone', 50) . "', settings_email = '" . euTyped('email', 200)
                . "', settings_no_vat = '$no_vat', settings_no_vat_text = '" . euTyped('no_vat_text', 250) . "', settings_delivered = " . (empty($_POST['delivered']) ? 0 : 1);
            mysqli_query($mysqli, "INSERT INTO mod_european_invoices__settings SET settings_id = 1, $fields ON DUPLICATE KEY UPDATE $fields");
            logAudit('European invoices', 'Edit', "$session_name changed your details on European invoices" . ($iban !== $eu_settings['settings_iban'] ? ' - the IBAN is now ' . ($iban ?: 'empty') : ''));
            flashAlert('Saved');
        }
    } elseif ($what === 'client') {
        enforceUserPermission('module_sales', 2);
        $client_id = intval($_POST['client_id'] ?? 0);
        enforceClientAccess($client_id);
        $client = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT client_name FROM clients WHERE client_id = $client_id"));
        if (!$client) {
            $wrong = 'That client no longer exists.';
        }
        if ($wrong === '') {
            $format = isset(EU_INVOICE_FORMATS[$_POST['format'] ?? '']) ? $_POST['format'] : 'pdf';
            $fields = "client_language = '$language', client_format = '$format', client_reference = '" . euTyped('reference', 100) . "', client_company_number = '" . euTyped('company_number', 50)
                . "', client_peppol_id = '" . escapeSql($peppol) . "', client_no_vat = '$no_vat', client_no_vat_text = '" . euTyped('no_vat_text', 250) . "'";
            mysqli_query($mysqli, "INSERT INTO mod_european_invoices__clients SET client_id = $client_id, $fields ON DUPLICATE KEY UPDATE $fields");
            logAudit('European invoices', 'Edit', "$session_name changed how " . escapeSql($client['client_name']) . ' gets invoices', $client_id);
            flashAlert('Saved for ' . escapeHtml($client['client_name']));
        }
    } elseif ($what === 'send') {
        enforceUserPermission('module_sales', 2);
        $row = billingRow('invoice', intval($_POST['invoice_id'] ?? 0));
        if (!$row || in_array($row['invoice_status'], ['Cancelled', 'Non-Billable'], true)) {
            flashAlert('That invoice can\'t be sent', 'error');
            redirect(EU_INVOICE_PAGE);
        }
        enforceClientAccess(intval($row['client_id']));
        $was_draft = $row['invoice_status'] === 'Draft';
        $doc = euInvoice(['invoice_status' => $was_draft ? 'Sent' : $row['invoice_status']] + $row);
        $extra = billingEmailExtraRecipients($_POST['extra_emails'] ?? '', $bad);
        $recipients = billingEmailMergeRecipients(empty($_POST['contacts']) ? [] : billingEmailRecipients($doc['client_id'], (array) $_POST['contacts']), $extra);
        if ($bad) {
            $wrong = 'Not an email address: ' . escapeHtml(implode(', ', $bad));
        } elseif (!$recipients) {
            $wrong = 'Tick a contact or type an address to send it to.';
        } elseif (!billingEmailReady()) {
            $wrong = 'ITFlow can\'t send email yet. Set it up in Admin > Settings > Mail.';
        } elseif (!$doc['lines'] || ($doc['format'] === 'xrechnung' && !euReady($doc))) {
            $wrong = 'Something is still missing for this one, as it says under it.';
        }
        if ($wrong === '') {
            $with_xml = $doc['format'] === 'xrechnung';
            $files = array_filter([billingEmailPdf(euPdf($doc)), $with_xml ? billingEmailPdf(euXmlFile($doc)) : null]);
            if (count($files) !== ($with_xml ? 2 : 1)) {
                $wrong = 'The files couldn\'t be saved for the email, so nothing was sent.';
            }
        }
        if ($wrong === '') {
            $word = fn(string $key, array $fill = []) => euWord($doc['language'], $key, $fill);
            $sent = [];
            foreach ($recipients as $recipient) {
                $sent = array_merge($sent, billingEmailQueue([['greet' => null] + $recipient], $word('subject', ['number' => $doc['number'], 'company' => $doc['seller']['name']]), [
                    'kind' => $word('invoice'), 'title' => $word('invoice') . ' ' . $doc['number'],
                    'intro' => array_filter([$recipient['name'] !== '' ? $word('hello', ['name' => $recipient['name']]) : '', $word($with_xml ? 'attached_xml' : 'attached', ['number' => $doc['number']])]),
                    'note' => trim(mb_substr((string) ($_POST['note'] ?? ''), 0, 2000)),
                    'summary' => [$word('date') => euDate($doc['language'], $doc['date']), $word('due') => euDate($doc['language'], $doc['due']), $word('to_pay') => euMoney($doc['language'], $doc['to_pay'], $doc['currency'])],
                    'strong' => $word('to_pay'), 'after' => [$word('questions')],
                ], ['attach' => array_values($files), 'about' => "invoice:{$doc['id']}"]));
            }
            if (!$sent) {
                flashAlert('It couldn\'t be put in the mail queue, so nothing was sent', 'error');
                redirect(EU_INVOICE_PAGE . '?send=' . $doc['id']);
            }
            if ($was_draft) {
                mysqli_query($mysqli, "UPDATE invoices SET invoice_status = 'Sent' WHERE invoice_id = {$doc['id']} AND invoice_status = 'Draft'");
            }
            billingLog('invoice', $doc['id'], $was_draft ? 'Sent' : $row['invoice_status'], 'Emailed in ' . EU_INVOICE_LANGUAGES[$doc['language']] . ' by ' . stripslashes($session_name) . ' to ' . implode(', ', $sent));
            logAudit('Invoice', 'Email', "$session_name emailed invoice " . escapeSql($doc['number']) . ' from European invoices to ' . escapeSql(implode(', ', $sent)), $doc['client_id'], $doc['id']);
            flashAlert('Invoice ' . escapeHtml($doc['number']) . ' is on its way to ' . count($sent) . (count($sent) === 1 ? ' recipient' : ' recipients'));
        }
    }
    if ($wrong !== '') {
        flashAlert($wrong, 'error');
        redirect(EU_INVOICE_PAGE . ['yours' => '?yours=1', 'client' => '?client=' . intval($_POST['client_id'] ?? 0), 'send' => '?send=' . intval($_POST['invoice_id'] ?? 0)][$what]);
    }
    redirect(EU_INVOICE_PAGE);
}

// The list
$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, intval($_GET['page'] ?? 1));
$like = escapeSql(addcslashes($search, '%_\\'));
$found = mysqli_fetch_all(mysqli_query($mysqli, "SELECT invoice_id FROM invoices LEFT JOIN clients ON client_id = invoice_client_id
    WHERE invoice_archived_at IS NULL AND invoice_status NOT IN ('Cancelled', 'Non-Billable') " . clientScopeSql('invoice_client_id')
    . ($search === '' ? '' : " AND (CONCAT(COALESCE(invoice_prefix, ''), invoice_number) LIKE '%$like%' OR client_name LIKE '%$like%' OR invoice_scope LIKE '%$like%')")
    . ' ORDER BY invoice_date DESC, invoice_number DESC, invoice_id DESC LIMIT ' . (EU_INVOICE_ROWS + 1) . ' OFFSET ' . ($page - 1) * EU_INVOICE_ROWS), MYSQLI_ASSOC);
$more = count($found) > EU_INVOICE_ROWS;
$invoices = [];
$yours_missing = [];
foreach (array_slice($found, 0, EU_INVOICE_ROWS) as $one) {
    if ($row = billingRow('invoice', $one['invoice_id'])) {
        $doc = euInvoice($row);
        $invoices[] = [$row, $doc];
        $yours_missing += $doc['problems']['you'];
    }
}
if (!$eu_settings['settings_id']) {
    $yours_missing = [];
}

// One panel at a time above it
$panel = '';
if (!empty($_GET['send']) && $eu_can_edit && ($row = billingRow('invoice', intval($_GET['send']))) && !in_array($row['invoice_status'], ['Cancelled', 'Non-Billable'], true)) {
    $panel = 'send';
    $doc = euInvoice($row);
    $contacts = billingEmailRecipients($doc['client_id']);
    $ticked = array_column($contacts, 'id');
    $all_ids = array_column(mysqli_fetch_all(mysqli_query($mysqli, "SELECT contact_id FROM contacts WHERE contact_client_id = {$doc['client_id']} AND contact_archived_at IS NULL"), MYSQLI_ASSOC), 'contact_id');
    $contacts = $all_ids ? billingEmailRecipients($doc['client_id'], $all_ids) : [];
} elseif (!empty($_GET['client']) && $eu_can_edit && hasClientAccess(intval($_GET['client']))
    && ($client_row = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT client_id, client_name FROM clients WHERE client_id = ' . intval($_GET['client']))))) {
    $panel = 'client';
    $client = euInvoiceClient(intval($client_row['client_id']));
} elseif ($session_is_admin && (!empty($_GET['yours']) || !$eu_settings['settings_id'])) {
    $panel = 'yours';
}
$company = billingCompany();

/** What to do about something missing, each with the place to do it. */
function euMissing(array $problems): string
{
    return implode(' · ', array_map(fn($problem) => '<a href="' . escapeHtml($problem[1]) . '">' . escapeHtml($problem[0]) . '</a>', array_values($problems)));
}

/** One field: its label, the box, and a line of help. */
function euField(string $name, string $label, string $value, string $help = '', string $placeholder = '', int $length = 100, string $width = 'col-sm-6 col-lg-4'): void
{
    ?>
    <div class="<?= $width ?>">
        <label class="form-label" for="eu-<?= $name ?>"><?= $label ?></label>
        <input type="text" class="form-control" id="eu-<?= $name ?>" name="<?= $name ?>" value="<?= escapeHtml($value) ?>" maxlength="<?= $length ?>" placeholder="<?= escapeHtml($placeholder) ?>">
        <?php if ($help !== '') { ?><div class="form-text"><?= $help ?></div><?php } ?>
    </div>
    <?php
}

/** The choice of one out of a list. $none is what choosing nothing says, null when one has to be chosen. */
function euChoice(string $name, string $label, array $choices, string $chosen, ?string $none = null, string $help = '', string $width = 'col-sm-6 col-lg-4'): void
{
    ?>
    <div class="<?= $width ?>">
        <label class="form-label" for="eu-<?= $name ?>"><?= $label ?></label>
        <select class="form-select" id="eu-<?= $name ?>" name="<?= $name ?>">
            <?php if ($none !== null) { ?><option value=""><?= escapeHtml($none) ?></option><?php } ?>
            <?php foreach ($choices as $value => $text) { ?><option value="<?= $value ?>" <?= $chosen === $value ? 'selected' : '' ?>><?= escapeHtml($text) ?></option><?php } ?>
        </select>
        <?php if ($help !== '') { ?><div class="form-text"><?= $help ?></div><?php } ?>
    </div>
    <?php
}

chdir($_SERVER['DOCUMENT_ROOT'] . '/agent');
require_once 'includes/inc_all.php';

?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0 me-auto">European invoices</h1>
    <form method="get" action="<?= EU_INVOICE_PAGE ?>" class="d-flex" role="search">
        <input type="search" class="form-control" name="q" value="<?= escapeHtml($search) ?>" placeholder="Number or client" aria-label="Find an invoice">
    </form>
    <?php if ($session_is_admin) { ?><a class="btn btn-outline-secondary" href="?yours=1#yours"><i class="fas fa-fw fa-building me-1"></i>Your details</a><?php } ?>
    <?php if ($eu_can_edit) { ?><a class="btn btn-primary" href="/agent/invoices.php"><i class="fas fa-fw fa-plus me-1"></i>Make an invoice</a><?php } ?>
</div>
<?php if ($panel === '') { ?><p class="text-body-secondary">Make and send invoices in ITFlow as usual, and they show up here. A green tick means the e-invoice is ready: press PDF and it's inside, or XML where the client takes a separate file.</p><?php } ?>

<?php if ($panel === 'yours') { ?>
<form method="post" action="<?= EU_INVOICE_PAGE ?>" autocomplete="off" class="card card-dark mb-3" id="yours">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <div class="card-header py-3"><h2 class="card-title">Your details</h2></div>
    <div class="card-body">
        <p>Your name, address and VAT ID come from <a href="/admin/settings_company.php">Company details</a>. An invoice also needs to say how to pay you.</p>
        <div class="row g-3">
            <?php euField('iban', 'IBAN', trim(chunk_split($eu_settings['settings_iban'], 4, ' ')), 'Invoices in euro get a code that banking apps can scan.', 'DE89 3704 0044 0532 0130 00', 42);
            euField('bic', 'BIC', $eu_settings['settings_bic'], '', 'Optional', 11, 'col-sm-6 col-lg-3');
            euField('holder', 'Account holder', $eu_settings['settings_holder'], '', (string) ($company['company_name'] ?? ''), 70, 'col-sm-6 col-lg-5');
            euChoice('language', 'Language for clients without their own', EU_INVOICE_LANGUAGES, $eu_settings['settings_language']);
            euField('company_number', 'Company number', $eu_settings['settings_company_number'], 'From the trade register: KVK, CVR, SIREN, HRB and so on.', '', 50);
            euField('peppol_id', 'Your Peppol ID', $eu_settings['settings_peppol_id'], 'Only for Peppol. Your Peppol provider gave it to you.', '0088:5412345000013', 60);
            euField('contact', 'Who to ask about an invoice', $eu_settings['settings_contact'], '', (string) ($company['company_name'] ?? ''));
            euField('phone', 'Their phone', $eu_settings['settings_phone'], '', (string) ($company['phone_display'] ?? ''), 50);
            euField('email', 'Their email', $eu_settings['settings_email'], '', (string) ($company['company_email'] ?? ''), 200);
            euChoice('no_vat', 'When there is no VAT, it is because of', EU_INVOICE_NO_VAT, $eu_settings['settings_no_vat'], 'Different for each client');
            euField('no_vat_text', 'In your own words', $eu_settings['settings_no_vat_text'], 'Printed on the invoice.', 'Gemäß § 19 UStG wird keine Umsatzsteuer berechnet.', 250, 'col-sm-6 col-lg-8'); ?>
            <div class="col-12">
                <div class="form-check">
                    <input type="checkbox" class="form-check-input" id="eu-delivered" name="delivered" value="1" <?= $eu_settings['settings_delivered'] == 1 ? 'checked' : '' ?>>
                    <label class="form-check-label" for="eu-delivered">The invoice date is also the delivery date</label>
                    <div class="form-text">Many countries want a delivery date on every invoice. Take this off if yours differs, and write it in the invoice's note.</div>
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer"><button type="submit" class="btn btn-primary" name="do" value="yours">Save</button><?php if ($eu_settings['settings_id']) { ?> <a class="btn btn-light" href="<?= EU_INVOICE_PAGE ?>">Cancel</a><?php } ?></div>
</form>
<?php } elseif ($panel === 'client') { ?>
<form method="post" action="<?= EU_INVOICE_PAGE ?>" autocomplete="off" class="card card-dark mb-3" id="client">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="client_id" value="<?= intval($client['client_id']) ?>">
    <div class="card-header py-3"><h2 class="card-title">How <?= escapeHtml($client_row['client_name']) ?> gets invoices</h2></div>
    <div class="card-body">
        <div class="row g-3">
            <?php euChoice('language', 'Language', EU_INVOICE_LANGUAGES, $client['client_language'], 'Same as yours (' . EU_INVOICE_LANGUAGES[$eu_settings['settings_language']] . ')');
            euChoice('format', 'E-invoice', EU_INVOICE_FORMATS, $client['client_format'], null, 'The PDF suits most companies. The other two also make a separate XML file.');
            euField('reference', 'Their reference', $client['client_reference'], 'For the German public sector, the Leitweg-ID.');
            euField('peppol_id', 'Their Peppol ID', $client['client_peppol_id'], 'Only for Peppol.', '0088:5412345000013', 60);
            euField('company_number', 'Their company number', $client['client_company_number'], 'KVK, CVR, SIREN and so on. Needed by some countries.', '', 50);
            euChoice('no_vat', 'When there is no VAT, it is because of', EU_INVOICE_NO_VAT, $client['client_no_vat'],
                $eu_settings['settings_no_vat'] !== '' ? 'Same as yours' : 'Not chosen');
            euField('no_vat_text', 'In your own words', $client['client_no_vat_text'], 'Printed on the invoice, in the client\'s language.', '', 250, 'col-12'); ?>
        </div>
    </div>
    <div class="card-footer"><button type="submit" class="btn btn-primary" name="do" value="client">Save</button> <a class="btn btn-light" href="<?= EU_INVOICE_PAGE ?>">Cancel</a></div>
</form>
<?php } elseif ($panel === 'send') {
    $open = $doc['problems']['you'] + $doc['problems']['client'] + $doc['problems']['invoice']; ?>
<form method="post" action="<?= EU_INVOICE_PAGE ?>" autocomplete="off" class="card card-dark mb-3" id="send">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="invoice_id" value="<?= $doc['id'] ?>">
    <div class="card-header py-3"><h2 class="card-title">Send <?= escapeHtml($doc['number']) ?> to <?= escapeHtml($doc['buyer']['name']) ?></h2></div>
    <div class="card-body">
        <?php if (!billingEmailReady()) { ?><div class="alert alert-warning">ITFlow can't send email yet. <a href="/admin/settings_mail.php">Set it up</a>, or download the PDF and send it yourself.</div><?php } ?>
        <?php if ($open) { ?><div class="alert alert-warning">This goes out as a plain PDF, without an e-invoice. Still missing: <?= euMissing($open) ?></div><?php } ?>
        <p>An email in <?= EU_INVOICE_LANGUAGES[$doc['language']] ?> with the <?= $doc['format'] === 'xrechnung' ? 'PDF and the XRechnung file' : 'PDF' ?>.<?= $doc['format'] === 'peppol' ? ' The Peppol file is not sent from here: give it to your Peppol provider.' : '' ?><?= $doc['draft'] ? ' The draft becomes Sent.' : '' ?></p>
        <div class="row g-3">
            <div class="col-lg-6">
                <?php foreach ($contacts as $contact) { ?>
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="eu-contact-<?= $contact['id'] ?>" name="contacts[]" value="<?= $contact['id'] ?>" <?= in_array($contact['id'], $ticked, true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="eu-contact-<?= $contact['id'] ?>"><?= escapeHtml($contact['name']) ?> <span class="text-body-secondary"><?= escapeHtml($contact['email']) ?></span></label>
                    </div>
                <?php } ?>
                <label class="form-label mt-2" for="eu-extra"><?= $contacts ? 'Also send to' : 'Send to' ?></label>
                <input type="text" class="form-control" id="eu-extra" name="extra_emails" maxlength="500" placeholder="accounts@example.com">
            </div>
            <div class="col-lg-6">
                <label class="form-label" for="eu-note">A word of your own</label>
                <textarea class="form-control" id="eu-note" name="note" rows="3" maxlength="2000" placeholder="Optional"></textarea>
            </div>
        </div>
    </div>
    <div class="card-footer"><button type="submit" class="btn btn-primary" name="do" value="send" <?= billingEmailReady() ? '' : 'disabled' ?>>Send</button> <a class="btn btn-light" href="<?= EU_INVOICE_PAGE ?>">Cancel</a></div>
</form>
<?php } ?>
<?php if ($panel === 'yours' || $panel === 'client') { ?>
<script>
    // Your own words are only for Exempt
    (function () {
        const why = document.getElementById('eu-no_vat'), words = document.getElementById('eu-no_vat_text').parentElement;
        const show = () => { words.hidden = why.value !== 'E'; };
        why.addEventListener('change', show);
        show();
    })();
</script>
<?php } ?>

<?php if (!$eu_settings['settings_id'] && !$session_is_admin) { ?>
    <div class="alert alert-info">An admin has to fill in your company's details here first. Until then you get plain PDFs.</div>
<?php } elseif ($yours_missing) { ?>
    <div class="alert alert-warning">These are plain PDFs until this is in place: <?= euMissing($yours_missing) ?></div>
<?php } ?>

<div class="card card-dark" id="invoices">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Invoice</th><th>Client</th><th class="text-end">Amount</th><th>E-invoice</th><th class="text-end">Files</th></tr></thead>
            <tbody>
            <?php foreach ($invoices as [$row, $doc]) {
                $missing = $doc['problems']['client'] + $doc['problems']['invoice'];
                $ready = euReady($doc);
                $state = invoiceState($row, invoicePaid($doc['id']));
                $file = "file.php?invoice={$doc['id']}"; ?>
                <tr>
                    <td class="text-nowrap"><a class="fw-semibold" href="/agent/invoice.php?invoice_id=<?= $doc['id'] ?>"><?= escapeHtml($doc['number']) ?></a><div class="small text-body-secondary"><?= escapeHtml(formatDate($doc['date'])) ?></div></td>
                    <td><?= escapeHtml($doc['buyer']['name']) ?>
                        <div class="small"><?php if ($eu_can_edit) { ?><a href="?client=<?= $doc['client_id'] ?>#client"><?= EU_INVOICE_LANGUAGES[$doc['language']] ?></a><?php } else { ?><?= EU_INVOICE_LANGUAGES[$doc['language']] ?><?php } ?></div></td>
                    <td class="text-end text-nowrap"><?= escapeHtml(billingMoney($doc['total'], $doc['currency'])) ?><div class="small"><?= invoiceStatusBadge($row['invoice_status'], $state['state'] === 'overdue') ?></div></td>
                    <td><?php if ($missing) { ?><span class="small">Missing: <?= euMissing($missing) ?></span>
                        <?php } elseif (!$ready) { ?><span class="small text-body-secondary">Waiting for your details</span>
                        <?php } elseif ($doc['draft']) { ?><span class="small text-body-secondary">Ready once you send it</span>
                        <?php } else { ?><span class="text-success-emphasis"><i class="fas fa-fw fa-check me-1"></i><?= ['pdf' => 'In the PDF', 'xrechnung' => 'XRechnung', 'peppol' => 'Peppol'][$doc['format']] ?></span><?php } ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary" href="<?= $file ?>&amp;as=pdf" target="_blank"><?= $doc['draft'] ? 'Preview' : 'PDF' ?></a>
                        <?php if ($doc['format'] !== 'pdf' && $ready && !$doc['draft']) { ?><a class="btn btn-sm btn-outline-primary" href="<?= $file ?>&amp;as=xml">XML</a><?php } ?>
                        <?php if ($eu_can_edit) { ?><a class="btn btn-sm btn-outline-secondary" href="?send=<?= $doc['id'] ?>#send">Send</a><?php } ?>
                    </td>
                </tr>
            <?php } ?>
            <?php if (!$invoices) { ?><tr><td colspan="5" class="text-center text-body-secondary py-4"><?= $search !== '' ? 'Nothing found for "' . escapeHtml($search) . '".' : 'No invoices yet. Make one in ITFlow, and it shows up here.' ?></td></tr><?php } ?>
            </tbody>
        </table>
    </div>
    <?php if ($page > 1 || $more) { ?>
    <div class="card-footer d-flex justify-content-between">
        <?php $link = fn(int $to) => '?' . http_build_query(array_filter(['q' => $search, 'page' => $to])); ?>
        <span><?php if ($page > 1) { ?><a href="<?= escapeHtml($link($page - 1)) ?>">Newer</a><?php } ?></span>
        <span><?php if ($more) { ?><a href="<?= escapeHtml($link($page + 1)) ?>">Older</a><?php } ?></span>
    </div>
    <?php } ?>
</div>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
