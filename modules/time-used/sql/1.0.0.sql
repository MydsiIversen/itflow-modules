CREATE TABLE IF NOT EXISTS mod_time_used__settings (
    settings_id int(11) NOT NULL DEFAULT 1,
    settings_names tinyint(1) NOT NULL DEFAULT 0,
    settings_billable tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (settings_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_time_used__clients (
    client_id int(11) NOT NULL,
    PRIMARY KEY (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
