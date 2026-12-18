CREATE TABLE IF NOT EXISTS mod_on_call__settings (
    settings_id int(11) NOT NULL DEFAULT 1,
    settings_start date NOT NULL,
    settings_days int(11) NOT NULL DEFAULT 7,
    settings_handover time NOT NULL DEFAULT '09:00:00',
    PRIMARY KEY (settings_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_on_call__people (
    user_id int(11) NOT NULL,
    person_order int(11) NOT NULL DEFAULT 0,
    person_phone varchar(50) NOT NULL DEFAULT '',
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_on_call__swaps (
    swap_id int(11) NOT NULL AUTO_INCREMENT,
    swap_from datetime NOT NULL,
    swap_until datetime NOT NULL,
    user_id int(11) NOT NULL,
    swap_note varchar(200) NOT NULL DEFAULT '',
    swap_created_by int(11) NOT NULL DEFAULT 0,
    swap_created_at datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (swap_id),
    KEY swap_until (swap_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
