CREATE TABLE IF NOT EXISTS mod_status_page__settings (
    settings_id int(11) NOT NULL DEFAULT 1,
    settings_public tinyint(1) NOT NULL DEFAULT 0,
    settings_intro varchar(300) NOT NULL DEFAULT '',
    PRIMARY KEY (settings_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_status_page__services (
    service_id int(11) NOT NULL AUTO_INCREMENT,
    service_name varchar(100) NOT NULL,
    service_note varchar(200) NOT NULL DEFAULT '',
    service_order int(11) NOT NULL DEFAULT 0,
    service_created_at datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_status_page__events (
    event_id int(11) NOT NULL AUTO_INCREMENT,
    event_level tinyint(1) NOT NULL,
    event_title varchar(150) NOT NULL,
    event_from datetime NOT NULL,
    event_until datetime DEFAULT NULL,
    PRIMARY KEY (event_id),
    KEY event_from (event_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_status_page__event_services (
    event_id int(11) NOT NULL,
    service_id int(11) NOT NULL,
    PRIMARY KEY (event_id, service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS mod_status_page__updates (
    update_id int(11) NOT NULL AUTO_INCREMENT,
    event_id int(11) NOT NULL,
    update_text varchar(2000) NOT NULL,
    update_created_at datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (update_id),
    KEY event_id (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
