-- =====================================================================
-- Win News advanced: live headlines, community space, automatic translation.
-- The site creates these tables itself the first time they are needed (Config/schema-news.php runs this file);
-- import it by hand only if you prefer (phpMyAdmin → winwselna → Import).
-- =====================================================================

-- Headlines read from the RSS feeds of the newspapers (title + link: the article itself stays on their website)
CREATE TABLE IF NOT EXISTS news_headlines (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  scope        ENUM('LOCAL','GLOBAL') NOT NULL COMMENT 'LOCAL = Tunisia',
  source       VARCHAR(30)  NOT NULL COMMENT 'key of NewsFeedController::SOURCES',
  lang         CHAR(2)      NOT NULL COMMENT 'language of the original: en, fr, ar',
  title        VARCHAR(300) NOT NULL,
  excerpt      VARCHAR(400) NOT NULL DEFAULT '',
  url          VARCHAR(1000) NOT NULL,
  url_hash     CHAR(40)     NOT NULL COMMENT 'sha1(url): one row per article',
  image_url    VARCHAR(600) DEFAULT NULL,
  published_at DATETIME     NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_headline_url (url_hash),
  KEY idx_headline_list (scope, lang, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Last reading of each feed (15 minutes between two readings)
CREATE TABLE IF NOT EXISTS news_feeds (
  source     VARCHAR(30) NOT NULL PRIMARY KEY,
  fetched_at DATETIME    NOT NULL,
  items      SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = the feed did not answer'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Community posts: written by citizens, visible only once an agent or an administrator approved them
CREATE TABLE IF NOT EXISTS community_posts (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL COMMENT 'FK users (author)',
  topic         ENUM('NEIGHBOURHOOD','IDEA','QUESTION','GOOD_NEWS','MUTUAL_AID') NOT NULL,
  content       TEXT NOT NULL,
  image         VARCHAR(100) DEFAULT NULL COMMENT 'file in uploads/community/',
  lang          CHAR(2) NOT NULL DEFAULT 'fr',
  status        ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  flag          VARCHAR(30) DEFAULT NULL COMMENT 'result of the bad-word check: clean, unchecked',
  reject_reason VARCHAR(300) DEFAULT NULL,
  reviewed_by   INT UNSIGNED DEFAULT NULL COMMENT 'FK users (agent or administrator)',
  reviewed_at   DATETIME DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_post_feed (status, reviewed_at),
  KEY idx_post_user (user_id, created_at),
  CONSTRAINT fk_cpost_user   FOREIGN KEY (user_id)     REFERENCES users (id) ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_cpost_review FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comments (and replies: parent_id). Refused comments are never stored; PENDING = the automatic check could not run
CREATE TABLE IF NOT EXISTS community_comments (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  post_id    INT UNSIGNED NOT NULL COMMENT 'FK community_posts',
  user_id    INT UNSIGNED NOT NULL COMMENT 'FK users',
  parent_id  INT UNSIGNED DEFAULT NULL COMMENT 'FK community_comments: the comment answered',
  content    VARCHAR(600) NOT NULL,
  lang       CHAR(2) NOT NULL DEFAULT 'fr',
  status     ENUM('PUBLISHED','PENDING') NOT NULL DEFAULT 'PUBLISHED',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_comment_post (post_id, status, created_at),
  CONSTRAINT fk_ccom_post   FOREIGN KEY (post_id)   REFERENCES community_posts (id)    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ccom_user   FOREIGN KEY (user_id)   REFERENCES users (id)              ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ccom_parent FOREIGN KEY (parent_id) REFERENCES community_comments (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One reaction per person and per post
CREATE TABLE IF NOT EXISTS community_reactions (
  post_id    INT UNSIGNED NOT NULL COMMENT 'FK community_posts',
  user_id    INT UNSIGNED NOT NULL COMMENT 'FK users',
  type       ENUM('LIKE','LOVE','BRAVO','WOW','SAD') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, user_id),
  CONSTRAINT fk_creact_post FOREIGN KEY (post_id) REFERENCES community_posts (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_creact_user FOREIGN KEY (user_id) REFERENCES users (id)           ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Automatic translations of PUBLIC content (headlines, articles, projects, posts…): each text is translated once per language
CREATE TABLE IF NOT EXISTS translations (
  hash        CHAR(40) NOT NULL COMMENT 'sha1(target language + text)',
  target      CHAR(2)  NOT NULL,
  source      CHAR(2)  NOT NULL,
  original    TEXT     NOT NULL,
  translated  TEXT     DEFAULT NULL COMMENT 'NULL = waiting to be translated',
  engine      VARCHAR(40) DEFAULT NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  used_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (hash),
  KEY idx_translation_todo (target, attempts, used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
