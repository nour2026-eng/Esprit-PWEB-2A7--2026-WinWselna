-- Win Projects AI tables: project_ai_texts (Groq texts cache) + project_predictions (Python model results).
-- A text is reused while the project data it was written from has not changed (same data_hash),
-- so the free Groq quota is not spent again for nothing. Import this AFTER winwselna.sql.
CREATE TABLE IF NOT EXISTS `project_ai_texts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL COMMENT 'FK → projects',
  `kind`       ENUM('SUMMARY','REPORT') NOT NULL,
  `lang`       VARCHAR(5)   NOT NULL COMMENT 'en, fr, ar',
  `content`    TEXT         NOT NULL,
  `model`      VARCHAR(80)  NOT NULL COMMENT 'Groq model that wrote it',
  `data_hash`  CHAR(40)     NOT NULL COMMENT 'sha1 of the project data sent to the AI',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_text` (`project_id`, `kind`, `lang`),
  CONSTRAINT `fk_ai_texts_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Win Projects AI: the LAST prediction of our Python model for each project, kept up to date in the background
-- (recalculated when the project or its milestones change, or when time has passed). Shown only when a user clicks,
-- and always given to Groq so the AI reports contain the model's risk of delay.
CREATE TABLE IF NOT EXISTS `project_predictions` (
  `project_id`    INT UNSIGNED NOT NULL COMMENT 'FK → projects (one prediction per project)',
  `state`         ENUM('RISK','DONE','NO_DATES') NOT NULL DEFAULT 'RISK',
  `risk`          DECIMAL(5,4) DEFAULT NULL COMMENT '0..1',
  `level`         ENUM('low','medium','high') DEFAULT NULL,
  `delay_days`    INT UNSIGNED NOT NULL DEFAULT 0,
  `estimated_end` DATE DEFAULT NULL,
  `factors`       TEXT DEFAULT NULL COMMENT 'JSON [{label, impact}]',
  `features_hash` CHAR(40) NOT NULL COMMENT 'sha1 of the model inputs: a different hash = recalculate',
  `computed_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`project_id`),
  CONSTRAINT `fk_predictions_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
