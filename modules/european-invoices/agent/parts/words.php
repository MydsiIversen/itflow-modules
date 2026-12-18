<?php

/*
 * European invoices - what an invoice says, in each language. {name} is filled in. The wording for
 * reverse charge is the one each country's law asks for.
 */

const EU_INVOICE_LANGUAGES = ['en' => 'English', 'cs' => 'Czech', 'da' => 'Danish', 'nl' => 'Dutch', 'fr' => 'French', 'de' => 'German', 'it' => 'Italian', 'pl' => 'Polish', 'pt' => 'Portuguese', 'es' => 'Spanish'];

// How dates and amounts are written
const EU_INVOICE_LOCALES = ['en' => 'en_GB', 'cs' => 'cs_CZ', 'da' => 'da_DK', 'nl' => 'nl_NL', 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'pl' => 'pl_PL', 'pt' => 'pt_PT', 'es' => 'es_ES'];

const EU_INVOICE_WORDS = [
    'en' => [
        'invoice' => 'Invoice', 'number' => 'Invoice number', 'date' => 'Invoice date', 'due' => 'Due date', 'delivered' => 'Delivery date', 'reference' => 'Your reference', 'your_vat' => 'Your VAT ID',
        'vat_id' => 'VAT ID', 'tax_number' => 'Tax number', 'company_number' => 'Company number', 'item' => 'Item', 'quantity' => 'Quantity', 'price' => 'Price', 'vat' => 'VAT', 'amount' => 'Amount',
        'subtotal' => 'Subtotal', 'discount' => 'Discount', 'vat_on' => '{rate} VAT on {base}', 'total' => 'Total', 'paid' => 'Already paid', 'to_pay' => 'To pay',
        'pay_by' => 'Please pay by {date} and quote {number}.', 'holder' => 'Account holder', 'scan' => 'Scan with your banking app', 'page' => 'Page {page} of {pages}', 'draft' => 'DRAFT',
        'AE' => 'Reverse charge', 'K' => 'Intra-Community supply, exempt from VAT', 'G' => 'Export, exempt from VAT', 'O' => 'Outside the scope of VAT', 'Z' => 'Zero-rated',
        'subject' => 'Invoice {number} from {company}', 'hello' => 'Hello {name},', 'attached' => 'Here is invoice {number}. You will find it attached as a PDF.',
        'attached_xml' => 'Here is invoice {number}. You will find it attached as a PDF and as an e-invoice (XML).', 'questions' => 'Any questions? Just reply to this email.',
    ],
    'cs' => [
        'invoice' => 'Faktura', 'number' => 'Číslo faktury', 'date' => 'Datum vystavení', 'due' => 'Datum splatnosti', 'delivered' => 'Datum uskutečnění plnění', 'reference' => 'Vaše reference', 'your_vat' => 'Vaše DIČ',
        'vat_id' => 'DIČ', 'tax_number' => 'Daňové číslo', 'company_number' => 'Registrační číslo', 'item' => 'Položka', 'quantity' => 'Množství', 'price' => 'Cena', 'vat' => 'DPH', 'amount' => 'Částka',
        'subtotal' => 'Mezisoučet', 'discount' => 'Sleva', 'vat_on' => 'DPH {rate} ze základu {base}', 'total' => 'Celkem', 'paid' => 'Již uhrazeno', 'to_pay' => 'K úhradě',
        'pay_by' => 'Uhraďte prosím do {date} a uveďte {number}.', 'holder' => 'Majitel účtu', 'scan' => 'Naskenujte bankovní aplikací', 'page' => 'Strana {page} z {pages}', 'draft' => 'NÁVRH',
        'AE' => 'Daň odvede zákazník', 'K' => 'Dodání zboží do jiného členského státu EU, osvobozeno od DPH', 'G' => 'Vývoz zboží, osvobozeno od DPH', 'O' => 'Není předmětem DPH', 'Z' => 'Nulová sazba DPH',
        'subject' => 'Faktura {number} od {company}', 'hello' => 'Dobrý den, {name},', 'attached' => 'zasíláme Vám fakturu {number}. Najdete ji v příloze ve formátu PDF.',
        'attached_xml' => 'zasíláme Vám fakturu {number}. Najdete ji v příloze ve formátu PDF a jako elektronickou fakturu (XML).', 'questions' => 'Máte dotazy? Stačí odpovědět na tento e-mail.',
    ],
    'da' => [
        'invoice' => 'Faktura', 'number' => 'Fakturanummer', 'date' => 'Fakturadato', 'due' => 'Forfaldsdato', 'delivered' => 'Leveringsdato', 'reference' => 'Jeres reference', 'your_vat' => 'Jeres momsnummer',
        'vat_id' => 'Momsnummer', 'tax_number' => 'Skattenummer', 'company_number' => 'Registreringsnummer', 'item' => 'Vare', 'quantity' => 'Antal', 'price' => 'Pris', 'vat' => 'Moms', 'amount' => 'Beløb',
        'subtotal' => 'Subtotal', 'discount' => 'Rabat', 'vat_on' => '{rate} moms af {base}', 'total' => 'I alt', 'paid' => 'Allerede betalt', 'to_pay' => 'At betale',
        'pay_by' => 'Betal venligst senest {date} og angiv {number}.', 'holder' => 'Kontohaver', 'scan' => 'Scan med din bank-app', 'page' => 'Side {page} af {pages}', 'draft' => 'KLADDE',
        'AE' => 'Omvendt betalingspligt', 'K' => 'Momsfri levering til et andet EU-land', 'G' => 'Eksport, momsfri', 'O' => 'Ikke omfattet af moms', 'Z' => 'Momssats 0 %',
        'subject' => 'Faktura {number} fra {company}', 'hello' => 'Hej {name}', 'attached' => 'Her er faktura {number}. Den er vedhæftet som PDF.',
        'attached_xml' => 'Her er faktura {number}. Den er vedhæftet som PDF og som e-faktura (XML).', 'questions' => 'Spørgsmål? Svar blot på denne mail.',
    ],
    'nl' => [
        'invoice' => 'Factuur', 'number' => 'Factuurnummer', 'date' => 'Factuurdatum', 'due' => 'Vervaldatum', 'delivered' => 'Leverdatum', 'reference' => 'Uw referentie', 'your_vat' => 'Uw btw-nummer',
        'vat_id' => 'Btw-nummer', 'tax_number' => 'Belastingnummer', 'company_number' => 'Ondernemingsnummer', 'item' => 'Omschrijving', 'quantity' => 'Aantal', 'price' => 'Prijs', 'vat' => 'Btw', 'amount' => 'Bedrag',
        'subtotal' => 'Subtotaal', 'discount' => 'Korting', 'vat_on' => '{rate} btw over {base}', 'total' => 'Totaal', 'paid' => 'Al betaald', 'to_pay' => 'Te betalen',
        'pay_by' => 'Betaal a.u.b. uiterlijk op {date} onder vermelding van {number}.', 'holder' => 'Rekeninghouder', 'scan' => 'Scan met uw bank-app', 'page' => 'Pagina {page} van {pages}', 'draft' => 'CONCEPT',
        'AE' => 'Btw verlegd', 'K' => 'Intracommunautaire levering, vrijgesteld van btw', 'G' => 'Uitvoer, vrijgesteld van btw', 'O' => 'Niet onderworpen aan btw', 'Z' => 'Nultarief',
        'subject' => 'Factuur {number} van {company}', 'hello' => 'Beste {name},', 'attached' => 'Hierbij ontvangt u factuur {number}. U vindt deze als pdf in de bijlage.',
        'attached_xml' => 'Hierbij ontvangt u factuur {number}. U vindt deze als pdf en als e-factuur (XML) in de bijlage.', 'questions' => 'Vragen? Beantwoord dan gewoon deze e-mail.',
    ],
    'fr' => [
        'invoice' => 'Facture', 'number' => 'Numéro de facture', 'date' => 'Date de facture', 'due' => 'Date d\'échéance', 'delivered' => 'Date de livraison', 'reference' => 'Votre référence', 'your_vat' => 'Votre n° de TVA',
        'vat_id' => 'N° de TVA', 'tax_number' => 'Numéro fiscal', 'company_number' => 'N° d\'entreprise', 'item' => 'Désignation', 'quantity' => 'Quantité', 'price' => 'Prix', 'vat' => 'TVA', 'amount' => 'Montant',
        'subtotal' => 'Sous-total', 'discount' => 'Remise', 'vat_on' => 'TVA {rate} sur {base}', 'total' => 'Total', 'paid' => 'Déjà payé', 'to_pay' => 'À payer',
        'pay_by' => 'Merci de payer avant le {date} en indiquant {number}.', 'holder' => 'Titulaire du compte', 'scan' => 'À scanner avec votre application bancaire', 'page' => 'Page {page} sur {pages}', 'draft' => 'BROUILLON',
        'AE' => 'Autoliquidation', 'K' => 'Livraison intracommunautaire, exonérée de TVA', 'G' => 'Exportation, exonérée de TVA', 'O' => 'Hors champ d\'application de la TVA', 'Z' => 'Taux zéro',
        'subject' => 'Facture {number} de {company}', 'hello' => 'Bonjour {name},', 'attached' => 'Voici la facture {number}, jointe à cet e-mail au format PDF.',
        'attached_xml' => 'Voici la facture {number}, jointe à cet e-mail au format PDF et en facture électronique (XML).', 'questions' => 'Des questions ? Répondez simplement à cet e-mail.',
    ],
    'de' => [
        'invoice' => 'Rechnung', 'number' => 'Rechnungsnummer', 'date' => 'Rechnungsdatum', 'due' => 'Fällig am', 'delivered' => 'Leistungsdatum', 'reference' => 'Ihre Referenz', 'your_vat' => 'Ihre USt-IdNr.',
        'vat_id' => 'USt-IdNr.', 'tax_number' => 'Steuernummer', 'company_number' => 'Registernummer', 'item' => 'Bezeichnung', 'quantity' => 'Menge', 'price' => 'Einzelpreis', 'vat' => 'USt.', 'amount' => 'Betrag',
        'subtotal' => 'Zwischensumme', 'discount' => 'Rabatt', 'vat_on' => '{rate} USt. auf {base}', 'total' => 'Gesamtbetrag', 'paid' => 'Bereits bezahlt', 'to_pay' => 'Zu zahlen',
        'pay_by' => 'Bitte zahlen Sie bis zum {date} unter Angabe von {number}.', 'holder' => 'Kontoinhaber', 'scan' => 'Mit der Banking-App scannen', 'page' => 'Seite {page} von {pages}', 'draft' => 'ENTWURF',
        'AE' => 'Steuerschuldnerschaft des Leistungsempfängers', 'K' => 'Steuerfreie innergemeinschaftliche Lieferung', 'G' => 'Steuerfreie Ausfuhrlieferung', 'O' => 'Nicht steuerbare Leistung', 'Z' => 'Nullsteuersatz',
        'subject' => 'Rechnung {number} von {company}', 'hello' => 'Guten Tag {name},', 'attached' => 'anbei erhalten Sie die Rechnung {number} als PDF.',
        'attached_xml' => 'anbei erhalten Sie die Rechnung {number} als PDF und als E-Rechnung (XML).', 'questions' => 'Haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.',
    ],
    'it' => [
        'invoice' => 'Fattura', 'number' => 'Numero fattura', 'date' => 'Data fattura', 'due' => 'Scadenza', 'delivered' => 'Data di consegna', 'reference' => 'Vostro riferimento', 'your_vat' => 'Vostra partita IVA',
        'vat_id' => 'Partita IVA', 'tax_number' => 'Numero fiscale', 'company_number' => 'Numero di registrazione', 'item' => 'Descrizione', 'quantity' => 'Quantità', 'price' => 'Prezzo', 'vat' => 'IVA', 'amount' => 'Importo',
        'subtotal' => 'Subtotale', 'discount' => 'Sconto', 'vat_on' => 'IVA {rate} su {base}', 'total' => 'Totale', 'paid' => 'Già pagato', 'to_pay' => 'Da pagare',
        'pay_by' => 'Si prega di pagare entro il {date} indicando {number}.', 'holder' => 'Intestatario del conto', 'scan' => 'Scansiona con l\'app della tua banca', 'page' => 'Pagina {page} di {pages}', 'draft' => 'BOZZA',
        'AE' => 'Inversione contabile', 'K' => 'Cessione intracomunitaria, non imponibile IVA', 'G' => 'Cessione all\'esportazione, non imponibile IVA', 'O' => 'Fuori campo IVA', 'Z' => 'Aliquota zero',
        'subject' => 'Fattura {number} da {company}', 'hello' => 'Buongiorno {name},', 'attached' => 'ecco la fattura {number}, allegata in formato PDF.',
        'attached_xml' => 'ecco la fattura {number}, allegata in formato PDF e come fattura elettronica (XML).', 'questions' => 'Domande? Basta rispondere a questa e-mail.',
    ],
    'pl' => [
        'invoice' => 'Faktura', 'number' => 'Numer faktury', 'date' => 'Data wystawienia', 'due' => 'Termin płatności', 'delivered' => 'Data dostawy lub wykonania usługi', 'reference' => 'Państwa numer referencyjny', 'your_vat' => 'Państwa numer VAT',
        'vat_id' => 'Numer VAT', 'tax_number' => 'Numer podatkowy', 'company_number' => 'Numer rejestrowy', 'item' => 'Nazwa', 'quantity' => 'Ilość', 'price' => 'Cena', 'vat' => 'VAT', 'amount' => 'Kwota',
        'subtotal' => 'Suma częściowa', 'discount' => 'Rabat', 'vat_on' => 'VAT {rate} od {base}', 'total' => 'Razem', 'paid' => 'Już zapłacono', 'to_pay' => 'Do zapłaty',
        'pay_by' => 'Prosimy o zapłatę do {date} z podaniem {number}.', 'holder' => 'Właściciel rachunku', 'scan' => 'Zeskanuj aplikacją bankową', 'page' => 'Strona {page} z {pages}', 'draft' => 'PROJEKT',
        'AE' => 'Odwrotne obciążenie', 'K' => 'Wewnątrzwspólnotowa dostawa towarów, zwolniona z VAT', 'G' => 'Eksport towarów, zwolniony z VAT', 'O' => 'Nie podlega VAT', 'Z' => 'Stawka 0%',
        'subject' => 'Faktura {number} od {company}', 'hello' => 'Dzień dobry {name},', 'attached' => 'przesyłamy fakturę {number}. Znajdą ją Państwo w załączniku w formacie PDF.',
        'attached_xml' => 'przesyłamy fakturę {number}. Znajdą ją Państwo w załączniku w formacie PDF oraz jako e-fakturę (XML).', 'questions' => 'Pytania? Wystarczy odpowiedzieć na tę wiadomość.',
    ],
    'pt' => [
        'invoice' => 'Fatura', 'number' => 'Número da fatura', 'date' => 'Data da fatura', 'due' => 'Data de vencimento', 'delivered' => 'Data de entrega', 'reference' => 'A sua referência', 'your_vat' => 'O seu número de IVA',
        'vat_id' => 'Número de IVA', 'tax_number' => 'Número fiscal', 'company_number' => 'Número de registo', 'item' => 'Descrição', 'quantity' => 'Quantidade', 'price' => 'Preço', 'vat' => 'IVA', 'amount' => 'Valor',
        'subtotal' => 'Subtotal', 'discount' => 'Desconto', 'vat_on' => 'IVA {rate} sobre {base}', 'total' => 'Total', 'paid' => 'Já pago', 'to_pay' => 'A pagar',
        'pay_by' => 'Pague até {date}, indicando {number}.', 'holder' => 'Titular da conta', 'scan' => 'Digitalize com a app do seu banco', 'page' => 'Página {page} de {pages}', 'draft' => 'RASCUNHO',
        'AE' => 'Autoliquidação', 'K' => 'Transmissão intracomunitária, isenta de IVA', 'G' => 'Exportação, isenta de IVA', 'O' => 'Não sujeito a IVA', 'Z' => 'Taxa zero',
        'subject' => 'Fatura {number} de {company}', 'hello' => 'Olá {name},', 'attached' => 'Segue a fatura {number}, em anexo em formato PDF.',
        'attached_xml' => 'Segue a fatura {number}, em anexo em formato PDF e como fatura eletrónica (XML).', 'questions' => 'Dúvidas? Basta responder a este e-mail.',
    ],
    'es' => [
        'invoice' => 'Factura', 'number' => 'Número de factura', 'date' => 'Fecha de factura', 'due' => 'Fecha de vencimiento', 'delivered' => 'Fecha de entrega', 'reference' => 'Su referencia', 'your_vat' => 'Su NIF-IVA',
        'vat_id' => 'NIF-IVA', 'tax_number' => 'Número fiscal', 'company_number' => 'Número de registro', 'item' => 'Descripción', 'quantity' => 'Cantidad', 'price' => 'Precio', 'vat' => 'IVA', 'amount' => 'Importe',
        'subtotal' => 'Subtotal', 'discount' => 'Descuento', 'vat_on' => 'IVA {rate} sobre {base}', 'total' => 'Total', 'paid' => 'Ya pagado', 'to_pay' => 'A pagar',
        'pay_by' => 'Por favor, pague antes del {date} indicando {number}.', 'holder' => 'Titular de la cuenta', 'scan' => 'Escanee con la app de su banco', 'page' => 'Página {page} de {pages}', 'draft' => 'BORRADOR',
        'AE' => 'Inversión del sujeto pasivo', 'K' => 'Entrega intracomunitaria, exenta de IVA', 'G' => 'Exportación, exenta de IVA', 'O' => 'No sujeto a IVA', 'Z' => 'Tipo cero',
        'subject' => 'Factura {number} de {company}', 'hello' => 'Hola, {name}:', 'attached' => 'Aquí tiene la factura {number}, adjunta en PDF.',
        'attached_xml' => 'Aquí tiene la factura {number}, adjunta en PDF y como factura electrónica (XML).', 'questions' => '¿Preguntas? Responda a este correo.',
    ],
];

/** One of the words above, with its {names} filled in. */
function euWord(string $language, string $word, array $fill = []): string
{
    $text = EU_INVOICE_WORDS[$language][$word] ?? EU_INVOICE_WORDS['en'][$word];
    return strtr($text, array_combine(array_map(fn($name) => '{' . $name . '}', array_keys($fill)), array_values($fill)));
}

/** A date as it is written in that language. */
function euDate(string $language, string $date): string
{
    return (string) (new IntlDateFormatter(EU_INVOICE_LOCALES[$language], IntlDateFormatter::LONG, IntlDateFormatter::NONE, 'UTC'))->format(strtotime("$date 12:00 UTC"));
}

/** An amount of money as it is written in that language. */
function euMoney(string $language, float $amount, string $currency): string
{
    // The font has no narrow space
    return str_replace("\u{202F}", "\u{A0}", (new NumberFormatter(EU_INVOICE_LOCALES[$language], NumberFormatter::CURRENCY))->formatCurrency($amount, $currency));
}

/** A quantity or a percentage, without zeros that say nothing. */
function euNumber(string $language, float $number): string
{
    $format = new NumberFormatter(EU_INVOICE_LOCALES[$language], NumberFormatter::DECIMAL);
    $format->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 4);
    return str_replace("\u{202F}", "\u{A0}", $format->format($number));
}
