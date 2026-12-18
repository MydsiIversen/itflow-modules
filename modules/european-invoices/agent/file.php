<?php

/* European invoices - one invoice's file: ?invoice=12&as=pdf, or as=xml for the client's own format. */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';
require_once __DIR__ . '/parts/pdf.php';

enforceUserPermission('module_sales');

$row = billingRow('invoice', intval($_GET['invoice'] ?? 0));
if (!$row) {
    flashAlert('That invoice no longer exists', 'error');
    redirect('/agent/custom/european-invoices/');
}
$doc = euInvoice($row);
$xml = ($_GET['as'] ?? '') === 'xml';
if ($xml && ($doc['format'] === 'pdf' || $doc['draft'] || !euReady($doc))) {
    flashAlert($doc['draft'] ? 'A draft has no e-invoice yet. Send it first' : 'Something is still missing for this one, as it says under it', 'error');
    redirect('/agent/custom/european-invoices/?q=' . rawurlencode($doc['number']));
}
$file = $xml ? euXmlFile($doc) : euPdf($doc);
header('Content-Type: ' . ($xml ? 'application/xml; charset=utf-8' : 'application/pdf'));
header('Content-Disposition: ' . ($xml ? 'attachment' : 'inline') . '; filename="' . $file['name'] . '"');
header('Content-Length: ' . strlen($file['data']));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $file['data'];
