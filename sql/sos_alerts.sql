-- Win Safe · SOS alerts (Controller/SosController.php)
-- The table is also created automatically the first time the SOS feature is used; run this file in phpMyAdmin
-- (database winwselna) only if you prefer to create it by hand. Needs the tables reclamations and users.
CREATE TABLE IF NOT EXISTS sos_alerts (
id INT UNSIGNED NOT NULL AUTO_INCREMENT,
reclamation_id INT UNSIGNED NOT NULL COMMENT 'FK → reclamations (type SOS)',
user_id INT UNSIGNED NOT NULL COMMENT 'FK → users (client who asked for help)',
category ENUM('MEDICAL','DANGER','FIRE','ACCIDENT','OTHER') NOT NULL,
message VARCHAR(500) DEFAULT NULL,
phone VARCHAR(20) NOT NULL COMMENT 'number to call the client back',
lat DECIMAL(9,6) NOT NULL, lon DECIMAL(9,6) NOT NULL,
accuracy INT UNSIGNED DEFAULT NULL COMMENT 'metres (GPS), NULL = placed by hand',
address VARCHAR(255) DEFAULT NULL COMMENT 'OpenStreetMap Nominatim',
ai_source ENUM('AI','RULES') DEFAULT NULL,
ai_severity TINYINT UNSIGNED DEFAULT NULL COMMENT '1 (minor) … 5 (life-threatening)',
ai_call VARCHAR(3) DEFAULT NULL COMMENT 'number to call first',
ai_steps TEXT DEFAULT NULL COMMENT 'JSON list, in the citizen language',
ai_brief VARCHAR(300) DEFAULT NULL COMMENT 'one line for the staff (English)',
handled_by INT UNSIGNED DEFAULT NULL COMMENT 'FK → users (staff who took it)',
handled_at DATETIME DEFAULT NULL,
safe_at DATETIME DEFAULT NULL COMMENT 'the citizen said he is safe',
position_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY (id),
UNIQUE KEY uq_sos_reclamation (reclamation_id),
KEY idx_sos_user (user_id),
CONSTRAINT fk_sos_reclamation FOREIGN KEY (reclamation_id) REFERENCES reclamations (id) ON DELETE CASCADE ON UPDATE CASCADE,
CONSTRAINT fk_sos_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
CONSTRAINT fk_sos_handler FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
