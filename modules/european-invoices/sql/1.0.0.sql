CREATE TABLE IF NOT EXISTS mod_european_invoices__settings (
    settings_id int(11) NOT NULL DEFAULT 1,
    settings_language varchar(2) NOT NULL DEFAULT 'en',
    settings_holder varchar(70) NOT NULL DEFAULT '',
    settings_iban varchar(34) NOT NULL DEFAULT '',
    settings_bic varchar(11) NOT NULL DEFAULT '',
    settings_company_number varchar(50) NOT NULL DEFAULT '',
    settings_peppol_id varchar(60) NOT NULL DEFAULT '',
    settings_contact varchar(100) NOT NULL DEFAULT '',
    settings_phone varchar(50) NOT NULL DEFAULT '',
    settings_email varchar(200) NOT NULL DEFAULT '',
    settings_no_vat varchar(2) NOT NULL DEFAULT '',
    settings_no_vat_text varchar(250) NOT NULL DEFAULT '',
    settings_delivered tinyint(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (settings_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_european_invoices__clients (
    client_id int(11) NOT NULL,
    client_language varchar(2) NOT NULL DEFAULT '',
    client_format varchar(10) NOT NULL DEFAULT 'pdf',
    client_reference varchar(100) NOT NULL DEFAULT '',
    client_company_number varchar(50) NOT NULL DEFAULT '',
    client_peppol_id varchar(60) NOT NULL DEFAULT '',
    client_no_vat varchar(2) NOT NULL DEFAULT '',
    client_no_vat_text varchar(250) NOT NULL DEFAULT '',
    PRIMARY KEY (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
