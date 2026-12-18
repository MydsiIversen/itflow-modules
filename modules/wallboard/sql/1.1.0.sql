CREATE TABLE IF NOT EXISTS mod_wallboard__tvs (
    tv_id int(11) NOT NULL AUTO_INCREMENT,
    tv_name varchar(100) NOT NULL,
    tv_key varchar(64) NOT NULL,
    tv_view varchar(10) NOT NULL DEFAULT 'all',
    tv_details tinyint(1) NOT NULL DEFAULT 0,
    tv_motion varchar(10) NOT NULL DEFAULT 'calm',
    tv_seen_at datetime DEFAULT NULL,
    tv_created_at datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (tv_id),
    UNIQUE KEY tv_key (tv_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
