<?php

/*
 * European invoices - the PDF, in the client's language: the address where a window envelope has its
 * window, VAT by rate, and how to pay with a code for banking apps. With the e-invoice inside it is a
 * PDF/A-3, which is what ZUGFeRD and Factur-X are.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/libs/TCPDF/tcpdf.php';
require_once __DIR__ . '/xml.php';

class EuInvoicePdf extends TCPDF
{
    public array $foot = [];

    public function Header()
    {
        $this->SetFillColor(13, 110, 253);
        $this->Rect(0, 0, $this->getPageWidth(), 2.5, 'F');
    }

    public function Footer()
    {
        $this->SetY(-9 - 3.4 * count($this->foot));
        $this->SetDrawColor(222, 226, 230);
        $this->SetLineWidth(0.2);
        $this->Line(20, $this->GetY() - 1.5, 190, $this->GetY() - 1.5);
        $this->SetFont('dejavusans', '', 6.5);
        $this->SetTextColor(108, 117, 125);
        foreach ($this->foot as $line) {
            $this->Cell(140, 3.4, $line, 0, 1, 'L', false, '', 1);
        }
    }

    /** The e-invoice says the same as the page, which the library has no setting for. */
    protected function _out($s)
    {
        parent::_out($this->state === 2 ? $s : str_replace('/AFRelationship /Source', '/AFRelationship /Alternative', $s));
    }
}

/** What a banking app reads from the code (EPC069-12) - '' when it can't pay this one. */
function euBankCode(array $doc): string
{
    if ($doc['currency'] !== 'EUR' || $doc['bank']['iban'] === '' || $doc['to_pay'] < 0.01 || $doc['to_pay'] > 999999999.99) {
        return '';
    }
    return implode("\n", ['BCD', '002', '1', 'SCT', $doc['bank']['bic'], mb_substr($doc['bank']['holder'], 0, 70), $doc['bank']['iban'], 'EUR' . euAmount($doc['to_pay']), '', '', mb_substr($doc['number'], 0, 140)]);
}

/** The invoice as a PDF. ['name' => file name, 'data' => the PDF] */
function euPdf(array $doc): array
{
    global $mysqli;
    $footer = (string) (mysqli_fetch_row(mysqli_query($mysqli, 'SELECT config_invoice_footer FROM settings WHERE company_id = 1'))[0] ?? '');
    $seller = $doc['seller'];
    $buyer = $doc['buyer'];
    $language = $doc['language'];
    $inside = !$doc['draft'] && euReady($doc);
    $e = fn($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    $word = fn(string $key, array $fill = []) => euWord($language, $key, $fill);
    $money = fn(float $amount) => euMoney($language, $amount, $doc['currency']);
    $percent = fn(float $rate) => euNumber($language, $rate) . "\u{A0}%";
    $town = fn(array $p) => trim(in_array($p['country'], ['GB', 'IE', 'US', 'CA', 'AU', 'NZ'], true) ? implode(' ', array_filter([$p['city'], $p['state'], $p['zip']])) : "{$p['zip']} {$p['city']}");
    $abroad = $seller['country'] !== $buyer['country'];
    $country = fn(array $p) => $abroad && $p['country'] !== '' ? Locale::getDisplayRegion('-' . $p['country'], $language) : '';

    $pdf = new EuInvoicePdf('P', 'mm', 'A4', true, 'UTF-8', false, $inside ? 3 : false);
    $pdf->setLanguageArray(['a_meta_charset' => 'UTF-8', 'a_meta_dir' => 'ltr', 'a_meta_language' => $language, 'w_page' => '']);
    $pdf->SetCreator('ITFlow');
    $pdf->SetAuthor($seller['name']);
    $pdf->SetTitle($word('invoice') . ' ' . $doc['number']);
    $pdf->foot = array_values(array_filter([
        implode('  ·  ', array_filter([$seller['name'], $seller['vat'] !== '' ? $word('vat_id') . ' ' . $seller['vat'] : ($seller['tax'] !== '' ? $word('tax_number') . ' ' . $seller['tax'] : ''),
            $seller['number'] !== '' ? $word('company_number') . ' ' . $seller['number'] : ''])),
        ...array_slice(array_map('trim', preg_split('/\R/', trim($footer))), 0, 4),
    ]));
    $pdf->SetMargins(20, 14, 20);
    $pdf->SetHeaderMargin(0);
    $pdf->SetAutoPageBreak(true, 13 + 3.4 * count($pdf->foot));
    $pdf->setFontSubsetting(true);
    $pdf->setCellPaddings(0, 0, 0, 0);
    $pdf->AddPage();
    $pdf->SetFont('dejavusans', '', 8.5);
    $pdf->SetTextColor(33, 37, 41);
    $grey = '#6c757d';

    // Who it is from
    $logo = '';
    if ($seller['logo'] !== '' && ($size = @getimagesize($seller['logo']))) {
        $height = min(18, 70 * $size[1] / max(1, $size[0]));
        $logo = '<img src="' . $e($seller['logo']) . '" height="' . round($height * 72 / 25.4) . '">';
    }
    $from = array_filter([...preg_split('/\R/', $seller['address']), $town($seller), $country($seller), $seller['phone'], $seller['email'], $seller['website']]);
    $pdf->writeHTMLCell(90, 0, 20, 12, $logo !== '' ? $logo : '<span style="font-size:15pt; font-weight:bold;">' . $e($seller['name']) . '</span>', 0, 1);
    $pdf->writeHTMLCell(75, 0, 115, 12, '<b>' . $e($seller['name']) . '</b><br><span style="font-size:7.5pt; color:' . $grey . '; line-height:1.4;">' . implode('<br>', array_map($e, $from)) . '</span>', 0, 1, false, true, 'R');

    // Who it is for, where a window envelope shows it
    $pdf->SetFont('dejavusans', '', 5.5);
    $pdf->SetTextColor(108, 117, 125);
    $pdf->SetXY(20, 47);
    $pdf->Cell(85, 3, implode(' · ', array_filter([$seller['name'], strtok($seller['address'], "\r\n") ?: '', $town($seller)])), 0, 0, 'L', false, '', 1);
    $pdf->SetFont('dejavusans', '', 9);
    $pdf->SetTextColor(33, 37, 41);
    $to = array_filter([$buyer['contact'] !== $buyer['name'] ? $buyer['contact'] : '', ...preg_split('/\R/', $buyer['address']), $town($buyer), $country($buyer)]);
    $pdf->writeHTMLCell(85, 0, 20, 52, '<b>' . $e($buyer['name']) . '</b><br>' . implode('<br>', array_map($e, $to)), 0, 1);
    $below = $pdf->GetY();

    $facts = array_filter(['number' => $doc['number'], 'date' => euDate($language, $doc['date']), 'due' => euDate($language, $doc['due']), 'delivered' => $doc['delivered'] !== '' ? euDate($language, $doc['delivered']) : '',
        'reference' => $doc['reference'], 'your_vat' => $buyer['vat']]);
    $rows = '';
    foreach ($facts as $key => $value) {
        $rows .= '<tr><td width="50%" style="color:' . $grey . ';">' . $e($word($key)) . '</td><td width="50%" align="right">' . $e($value) . '</td></tr>';
    }
    $pdf->writeHTMLCell(78, 0, 112, 46.5, '<table cellpadding="1.5" cellspacing="0" width="100%" style="font-size:8pt;">' . $rows . '</table>', 0, 1);

    $pdf->SetXY(20, max(88, $below + 6, $pdf->GetY() + 6));
    $pdf->writeHTML('<span style="font-size:16pt; font-weight:bold;">' . $e($word('invoice') . ' ' . $doc['number']) . '</span>' . ($doc['scope'] !== '' ? '<br><span style="font-size:9pt; color:' . $grey . ';">' . $e($doc['scope']) . '</span>' : ''), true, false, true);
    $pdf->Ln(3);

    // What it is for
    $pdf->SetFont('dejavusans', '', 8.5);
    $head = 'font-size:7pt; color:' . $grey . '; font-weight:bold; border-bottom:0.6px solid #adb5bd;';
    $cell = 'border-bottom:0.3px solid #dee2e6;';
    $html = '<table cellpadding="4" cellspacing="0" width="100%"><thead><tr><td width="46%" style="' . $head . '">' . $e($word('item')) . '</td><td width="11%" align="right" style="' . $head . '">' . $e($word('quantity'))
        . '</td><td width="17%" align="right" style="' . $head . '">' . $e($word('price')) . '</td><td width="9%" align="right" style="' . $head . '">' . $e($word('vat')) . '</td><td width="17%" align="right" style="' . $head . '">' . $e($word('amount')) . '</td></tr></thead>';
    foreach ($doc['lines'] as $line) {
        $html .= '<tr nobr="true"><td width="46%" style="' . $cell . '"><b>' . $e($line['name']) . '</b>' . ($line['description'] !== '' ? '<br><span style="font-size:7.5pt; color:' . $grey . ';">' . nl2br($e($line['description'])) . '</span>' : '')
            . '</td><td width="11%" align="right" style="' . $cell . '">' . $e(euNumber($language, $line['quantity'])) . '</td><td width="17%" align="right" style="' . $cell . '">' . $e($money($line['price']))
            . '</td><td width="9%" align="right" style="' . $cell . '">' . ($line['category'] === 'S' ? $e($percent($line['rate'])) : '–') . '</td><td width="17%" align="right" style="' . $cell . '">' . $e($money($line['net'])) . '</td></tr>';
    }
    $pdf->writeHTML($html . '</table>', true, false, true);
    $pdf->Ln(1);

    // What it comes to
    $sum = fn(string $label, float $amount, string $style = '') => '<tr><td width="62%" style="' . $style . '">' . $e($label) . '</td><td width="38%" align="right" style="' . $style . '">' . $e($money($amount)) . '</td></tr>';
    $strong = 'border-top:0.6px solid #adb5bd; font-size:10pt; font-weight:bold;';
    $rows = $sum($word('subtotal'), $doc['lines_total'], "color:$grey;");
    if ($doc['discount'] != 0) {
        $rows .= $sum($word('discount'), -$doc['discount'], "color:$grey;");
    }
    foreach ($doc['vat'] as $vat) {
        $rows .= $vat['category'] === 'S' ? $sum($word('vat_on', ['rate' => $percent($vat['rate']), 'base' => $money($vat['base'])]), $vat['tax'], "color:$grey;")
            : ($vat['reason'] !== '' ? '<tr><td colspan="2" style="color:' . $grey . ';">' . $e($vat['reason'] . (count($doc['vat']) > 1 ? ' (' . $money($vat['base']) . ')' : '')) . '</td></tr>' : '');
    }
    $rows .= $sum($word('total'), $doc['total'], $strong);
    if ($doc['paid'] != 0) {
        $rows .= $sum($word('paid'), -$doc['paid'], "color:$grey;") . $sum($word('to_pay'), $doc['to_pay'], $strong);
    }
    $pdf->writeHTML('<table cellpadding="0" cellspacing="0" width="100%"><tr nobr="true"><td width="42%"></td><td width="58%"><table cellpadding="2.5" cellspacing="0" width="100%">' . $rows . '</table></td></tr></table>', true, false, true);

    // How to pay
    if ($doc['to_pay'] > 0) {
        $code = euBankCode($doc);
        $iban = $doc['bank']['iban'];
        $tall = $code !== '' ? 34 : ($iban !== '' ? 27 : 11);
        if ($pdf->GetY() + $tall + 4 > $pdf->getPageHeight() - $pdf->getBreakMargin()) {
            $pdf->AddPage();
        }
        $pdf->Ln(2);
        $y = $pdf->GetY();
        $pdf->SetFillColor(241, 243, 245);
        $pdf->RoundedRect(20, $y, 170, $tall, 2, '1111', 'F');
        $rows = '';
        foreach ($iban === '' ? [] : array_filter([$word('holder') => $doc['bank']['holder'], 'IBAN' => trim(chunk_split($iban, 4, ' ')), 'BIC' => $doc['bank']['bic']]) as $label => $value) {
            $rows .= '<tr><td width="30%" style="color:' . $grey . ';">' . $e($label) . '</td><td width="70%"><b>' . $e($value) . '</b></td></tr>';
        }
        $pdf->writeHTMLCell($code !== '' ? 128 : 162, 0, 24, $y + 3.5, $e($word('pay_by', ['date' => euDate($language, $doc['due']), 'number' => $doc['number']])), 0, 1);
        if ($rows !== '') {
            $pdf->writeHTMLCell($code !== '' ? 128 : 162, 0, 24, $y + 10, '<table cellpadding="1.2" cellspacing="0" width="100%">' . $rows . '</table>', 0, 1);
        }
        if ($code !== '') {
            $pdf->write2DBarcode($code, 'QRCODE,M', 161, $y + 2, 25, 25, ['border' => false, 'padding' => 0, 'fgcolor' => [33, 37, 41], 'bgcolor' => false], 'N');
            $pdf->SetFont('dejavusans', '', 5.5);
            $pdf->SetTextColor(108, 117, 125);
            $pdf->MultiCell(34, 5, $word('scan'), 0, 'C', false, 1, 156.5, $y + 28);
            $pdf->SetTextColor(33, 37, 41);
        }
        $pdf->SetXY(20, $y + $tall + 3);
    }
    if ($doc['note'] !== '') {
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->writeHTML(nl2br($e($doc['note'])), true, false, true);
    }
    $pdf->SetAutoPageBreak(false);
    for ($page = 1, $pages = $pdf->getNumPages(); $page <= $pages; $page++) {
        $pdf->setPage($page);
        $pdf->SetFont('dejavusans', '', 6.5);
        $pdf->SetTextColor(108, 117, 125);
        $pdf->SetXY(160, $pdf->getPageHeight() - 9 - 3.4 * count($pdf->foot));
        $pdf->Cell(30, 3.4, $word('page', ['page' => $page, 'pages' => $pages]), 0, 0, 'R');
    }
    if ($doc['draft']) {
        $pdf->setPage(1);
        $pdf->SetAlpha(0.12);
        $pdf->StartTransform();
        $pdf->Rotate(35, 105, 150);
        $pdf->SetFont('dejavusans', 'B', 80);
        $pdf->SetXY(0, 130);
        $pdf->Cell(210, 40, $word('draft'), 0, 0, 'C');
        $pdf->StopTransform();
        $pdf->SetAlpha(1);
        $pdf->lastPage();
    }

    if ($inside) {
        $pdf->EmbedFileFromString('factur-x.xml', euCii($doc));
        $space = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';
        $about = '';
        foreach (['DocumentFileName' => 'The name of the embedded XML document', 'DocumentType' => 'The type of the hybrid document in capital letters, e.g. INVOICE or ORDER',
            'Version' => 'The actual version of the standard applying to the embedded XML document', 'ConformanceLevel' => 'The conformance level of the embedded XML document'] as $name => $text) {
            $about .= "<rdf:li rdf:parseType=\"Resource\"><pdfaProperty:name>$name</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>$text</pdfaProperty:description></rdf:li>";
        }
        $pdf->setExtraXMPPdfaextension("<rdf:li rdf:parseType=\"Resource\"><pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema><pdfaSchema:namespaceURI>$space</pdfaSchema:namespaceURI><pdfaSchema:prefix>fx</pdfaSchema:prefix><pdfaSchema:property><rdf:Seq>$about</rdf:Seq></pdfaSchema:property></rdf:li>");
        $pdf->setExtraXMPRDF("<rdf:Description rdf:about=\"\" xmlns:fx=\"$space\"><fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>factur-x.xml</fx:DocumentFileName><fx:Version>1.0</fx:Version><fx:ConformanceLevel>EN 16931</fx:ConformanceLevel></rdf:Description>");
    }
    $name = euFileName($word('invoice') . '-' . $doc['number']) . '.pdf';
    return ['name' => $name, 'data' => $pdf->Output($name, 'S')];
}

/** The separate XML file. ['name' => file name, 'data' => the XML] */
function euXmlFile(array $doc): array
{
    return ['name' => euFileName(euWord($doc['language'], 'invoice') . '-' . $doc['number']) . "-{$doc['format']}.xml", 'data' => euUbl($doc)];
}

function euFileName(string $name): string
{
    return trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $name), '-.');
}
