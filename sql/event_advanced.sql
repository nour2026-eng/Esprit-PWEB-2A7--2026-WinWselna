-- =========================================================
-- Win Event, advanced features: map, agenda, proposals + votes, weather, points + badges, 3am Win history.
-- Run automatically on first use (Config/schema-event.php). Safe to run again.
-- =========================================================
ALTER TABLE events
  ADD COLUMN IF NOT EXISTS latitude DECIMAL(9,6) DEFAULT NULL AFTER place,
  ADD COLUMN IF NOT EXISTS longitude DECIMAL(9,6) DEFAULT NULL AFTER latitude,
  ADD COLUMN IF NOT EXISTS governorate VARCHAR(50) DEFAULT NULL AFTER longitude,
  ADD COLUMN IF NOT EXISTS duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 120 AFTER event_date,
  ADD COLUMN IF NOT EXISTS is_outdoor TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS weather_status ENUM('OK','RISK') DEFAULT NULL COMMENT 'forecast of Open-Meteo, outdoor events only',
  ADD COLUMN IF NOT EXISTS weather_details VARCHAR(500) DEFAULT NULL COMMENT 'JSON: code, temp, rain, prob, wind, reasons',
  ADD COLUMN IF NOT EXISTS weather_checked_at DATETIME DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS weather_kept TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'the admin chose to maintain the event',
  ADD COLUMN IF NOT EXISTS ics_sequence SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'version of the event in the calendars';

-- events created before the map: the governorate of their project
UPDATE events e JOIN projects p ON p.id = e.project_id SET e.governorate = p.governorate WHERE e.governorate IS NULL;

CREATE TABLE IF NOT EXISTS event_proposals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL COMMENT 'FK users (author)',
  title VARCHAR(150) NOT NULL,
  description TEXT DEFAULT NULL,
  type ENUM('CONSULTATION','MEETING','OPENING') NOT NULL,
  place VARCHAR(150) NOT NULL,
  latitude DECIMAL(9,6) NOT NULL,
  longitude DECIMAL(9,6) NOT NULL,
  governorate VARCHAR(50) NOT NULL,
  wanted_date DATE NOT NULL,
  is_outdoor TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('VOTING','PENDING','ACCEPTED','REFUSED','EXPIRED') NOT NULL DEFAULT 'VOTING',
  refusal_reason VARCHAR(300) DEFAULT NULL,
  fingerprint CHAR(40) NOT NULL COMMENT 'title + description without accents, spaces, signs',
  event_id INT UNSIGNED DEFAULT NULL COMMENT 'FK events (created when accepted)',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_proposals_status (status, created_at),
  KEY idx_proposals_fingerprint (fingerprint),
  CONSTRAINT fk_proposals_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_proposals_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proposal_votes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proposal_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vote (proposal_id, user_id),
  CONSTRAINT fk_votes_proposal FOREIGN KEY (proposal_id) REFERENCES event_proposals (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_votes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS point_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  action ENUM('PROPOSAL_ACCEPTED','ATTENDED','VOTE_ACCEPTED','NO_SHOW','LATE_CANCEL') NOT NULL,
  reference_id INT UNSIGNED NOT NULL COMMENT 'id of the event or of the proposal',
  points SMALLINT NOT NULL,
  label VARCHAR(150) NOT NULL DEFAULT '' COMMENT 'title of the event / proposal at that moment',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_points_once (user_id, action, reference_id),
  KEY idx_points_month (created_at),
  CONSTRAINT fk_points_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS badges (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(30) NOT NULL,
  name VARCHAR(60) NOT NULL,
  description VARCHAR(150) NOT NULL,
  icon VARCHAR(8) NOT NULL,
  metric ENUM('ATTENDANCES','PROPOSALS','GOVERNORATES') NOT NULL,
  threshold SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_badge_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO badges (code, name, description, icon, metric, threshold) VALUES
  ('FIRST_STEP', 'First step', 'Attend 1 event', '👣', 'ATTENDANCES', 1),
  ('ACTIVE_CITIZEN', 'Active citizen', 'Attend 5 events', '🔥', 'ATTENDANCES', 5),
  ('PILLAR', 'Pillar of the neighbourhood', 'Attend 20 events', '🏛️', 'ATTENDANCES', 20),
  ('CITIZEN_VOICE', 'Citizen voice', 'Have 1 proposal accepted', '📣', 'PROPOSALS', 1),
  ('EXPLORER', 'Explorer', 'Attend events in 3 governorates', '🧭', 'GOVERNORATES', 3);

CREATE TABLE IF NOT EXISTS user_badges (
  user_id INT UNSIGNED NOT NULL,
  badge_id INT UNSIGNED NOT NULL,
  earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, badge_id),
  CONSTRAINT fk_ubadges_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ubadges_badge FOREIGN KEY (badge_id) REFERENCES badges (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_conversations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL COMMENT 'empty for a visitor',
  language CHAR(2) NOT NULL DEFAULT 'en',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_chat_created (created_at),
  CONSTRAINT fk_chat_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id INT UNSIGNED NOT NULL,
  role ENUM('CITIZEN','BOT') NOT NULL,
  content TEXT NOT NULL,
  intent VARCHAR(20) DEFAULT NULL,
  answered TINYINT(1) NOT NULL DEFAULT 1,
  source ENUM('AI','FAQ') DEFAULT NULL COMMENT 'FAQ = automatic answer, the AI did not reply',
  feedback TINYINT DEFAULT NULL COMMENT '1 or -1',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_chat_messages (conversation_id, id),
  KEY idx_chat_date (created_at),
  CONSTRAINT fk_chat_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
