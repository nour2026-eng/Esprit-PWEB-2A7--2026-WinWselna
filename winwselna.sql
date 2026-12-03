-- ==================================================================================
-- Win Wselna? — THE WHOLE DATABASE IN ONE FILE (structure + data + Win Event demo)
--
-- How to use it:
--   phpMyAdmin → Import → choose winwselna.sql → Go
--   or:  C:\xampp\mysql\bin\mysql.exe -u root < winwselna.sql
--
-- It creates the database `winwselna` if needed, then RE-CREATES every table:
-- ⚠ the existing tables of `winwselna` are dropped (export your own data first if you need it).
--
-- Content:
--   PART 1  structure of the 17 tables (6 modules + users), indexes, foreign keys
--   PART 2  accounts of the team
--   PART 3  Win Event demo data (every date is relative to NOW(): the scenarios always stay valid)
--
-- Demo accounts — password for all: Demo1234
--   admin@demo.tn   ADMIN   back office: Events, Participations, Check-in, Statistics
--   agent@demo.tn   AGENT   (gets 403 on Win Event pages: admin only)
--   sarra@demo.tn   CLIENT  Tunis  ← main test citizen
--   amira@demo.tn · youssef@demo.tn · mehdi@demo.tn · ines@demo.tn · karim@demo.tn   CLIENT
--
-- Tickets with a FIXED number, to test the check-in (back office → Check-in, type the number):
--   DE30-E600-0000-0000-0000-0001  Mehdi, "Information meeting: RN1 roadworks" (started 1 h ago) → OK
--   DE30-E600-0000-0000-0000-0002  Ines, same event                                             → OK
--   DE30-E500-0000-0000-0000-0005  Sarra, event of last week (already checked in)             → "event is over"
--   DE30-E100-0000-0000-0000-0003  Sarra, "Public consultation: Sfax tramway route" (in 3 days) → "too early"
--   DE30-E200-0000-0000-0000-0004  Sarra, waiting list                                         → "not valid"
-- ==================================================================================

-- the file is written in UTF-8 (accents, arrows in the comments of the columns)
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `winwselna` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `winwselna`;

-- start from empty tables (foreign keys checked again just after)
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `applications`, `articles`, `categories`, `events`, `job_offers`, `milestones`, `participations`, `password_resets`, `projects`, `reclamations`, `responses`, `tickets`, `transport_lines`, `users`, `participation_guests`, `event_invitations`, `notifications`;
SET FOREIGN_KEY_CHECKS = 1;

-- ==================================================================================
-- PART 1 + 2 — STRUCTURE OF THE TABLES + ACCOUNTS OF THE TEAM
-- ==================================================================================
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `winwselna`
--

-- --------------------------------------------------------

--
-- Structure de la table `applications`
--

CREATE TABLE `applications` (
  `id` int(10) UNSIGNED NOT NULL,
  `cv_url` varchar(255) NOT NULL,
  `motivation` text DEFAULT NULL,
  `status` enum('SENT','OK','REFUSED') NOT NULL DEFAULT 'SENT',
  `job_offer_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → job_offers (receives)',
  `user_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → users (applies)',
  `applied_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `articles`
--

CREATE TABLE `articles` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(180) NOT NULL,
  `content` text NOT NULL,
  `image_url` varchar(255) DEFAULT NULL,
  `status` enum('DRAFT','PUBLISHED') NOT NULL DEFAULT 'DRAFT',
  `published_at` datetime DEFAULT NULL,
  `category_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → categories (classifies)',
  `project_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK → projects (covers), optional',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `categories`
--

CREATE TABLE `categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(60) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `events`
--

CREATE TABLE `events` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('CONSULTATION','MEETING','OPENING') NOT NULL DEFAULT 'MEETING',
  `event_date` datetime NOT NULL,
  `place` varchar(150) NOT NULL,
  `capacity` int(10) UNSIGNED NOT NULL DEFAULT 50,
  `status` enum('SCHEDULED','CANCELED') NOT NULL DEFAULT 'SCHEDULED',
  `project_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK → projects (is about), optional',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `job_offers`
--

CREATE TABLE `job_offers` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `contract_type` enum('CDD','CDI') NOT NULL DEFAULT 'CDD',
  `positions` smallint(5) UNSIGNED NOT NULL DEFAULT 1,
  `salary` decimal(10,2) DEFAULT NULL COMMENT 'monthly, TND',
  `deadline` date NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → projects (offers)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `milestones`
--

CREATE TABLE `milestones` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `due_date` date NOT NULL,
  `is_done` tinyint(1) NOT NULL DEFAULT 0,
  `project_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → projects (has)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `participations`
--

CREATE TABLE `participations` (
  `id` int(10) UNSIGNED NOT NULL,
  `status` enum('ACTIVE','WAITLIST','CANCELED') NOT NULL DEFAULT 'ACTIVE',
  `attended` tinyint(1) NOT NULL DEFAULT 0,
  `seats` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `phone` varchar(20) DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `needs_access` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_code` char(24) DEFAULT NULL,
  `checked_in_at` datetime DEFAULT NULL,
  `reminder_sent_at` datetime DEFAULT NULL,
  `canceled_at` datetime DEFAULT NULL,
  `event_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → events (receives)',
  `user_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → users (registers)',
  `registered_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `password_resets`
--

CREATE TABLE `password_resets` (
  `user_id` int(10) UNSIGNED NOT NULL COMMENT 'FK ? users',
  `code_hash` varchar(255) NOT NULL COMMENT 'password_hash() of the 6-digit code',
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'wrong codes typed',
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `projects`
--

CREATE TABLE `projects` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `governorate` varchar(50) NOT NULL,
  `budget` decimal(14,2) NOT NULL DEFAULT 0.00,
  `progress` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 to 100 (%)',
  `status` enum('PLANNED','ACTIVE','DONE') NOT NULL DEFAULT 'PLANNED',
  `start_date` date DEFAULT NULL,
  `planned_end` date DEFAULT NULL,
  `image_url` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Structure de la table `reclamations`
--

CREATE TABLE `reclamations` (
  `id` int(10) UNSIGNED NOT NULL,
  `type` enum('INCIDENT','SOS','DAMAGE') NOT NULL,
  `description` text NOT NULL,
  `location` varchar(200) NOT NULL,
  `photo_url` varchar(255) DEFAULT NULL,
  `status` enum('SENT','ONGOING','DONE') NOT NULL DEFAULT 'SENT',
  `user_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → users (submits)',
  `project_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK → projects (concerns), optional',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `responses`
--

CREATE TABLE `responses` (
  `id` int(10) UNSIGNED NOT NULL,
  `message` text NOT NULL,
  `reclamation_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → reclamations (answered by)',
  `agent_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK → users (agent who answered)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `tickets`
--

CREATE TABLE `tickets` (
  `id` int(10) UNSIGNED NOT NULL,
  `qr_code` varchar(64) NOT NULL COMMENT 'unique code shown to the agent',
  `travel_date` date NOT NULL,
  `quantity` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `total_price` decimal(8,3) NOT NULL DEFAULT 0.000 COMMENT 'fare × quantity, TND',
  `status` enum('VALID','USED','CANCELED') NOT NULL DEFAULT 'VALID',
  `line_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → transport_lines (sells)',
  `user_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → users (buys)',
  `purchased_at` datetime NOT NULL DEFAULT current_timestamp()
) ;

-- --------------------------------------------------------

--
-- Structure de la table `transport_lines`
--

CREATE TABLE `transport_lines` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL COMMENT 'e.g. Bus 28, Metro 4',
  `type` enum('BUS','METRO','TRAIN','LOUAGE') NOT NULL DEFAULT 'BUS',
  `departure` varchar(120) NOT NULL,
  `arrival` varchar(120) NOT NULL,
  `governorate` varchar(50) NOT NULL,
  `fare` decimal(6,3) NOT NULL DEFAULT 0.000 COMMENT 'ticket price, TND',
  `frequency_min` smallint(5) UNSIGNED DEFAULT NULL COMMENT 'minutes between two departures',
  `status` enum('ACTIVE','DISRUPTED','SUSPENDED') NOT NULL DEFAULT 'ACTIVE',
  `project_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'FK → projects (served / improved by), optional',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL COMMENT 'password_hash() result',
  `phone` varchar(20) DEFAULT NULL,
  `governorate` varchar(50) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL COMMENT 'profile photo file name (uploads/users/), used for face login',
  `role` enum('CLIENT','AGENT','ADMIN') NOT NULL DEFAULT 'CLIENT',
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `is_banned` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 = active, 1 = banned by an admin (cannot log in)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `users`
--

INSERT INTO `users` (`id`, `full_name`, `email`, `password`, `phone`, `governorate`, `image`, `role`, `is_verified`, `is_banned`, `created_at`) VALUES
(1, 'Nour Haj mefeth', 'nourhajmefeth@gmail.com', '$2y$10$SI4NhLmXHNrUsZbcHEqEe.OBaXmApbDFr6O9J1mWlR02XTI3lenZu', '26598750', 'Mahdia', NULL, 'ADMIN', 0, 0, '2026-11-23 16:13:44'),
(8, 'jihene jeridi', 'jihen@gmail.com', '$2y$10$CmL0ki8Nx8o33Cs5SdZ.Cu9x3NlhuNvlLOLoBhM.ER2d9W98X3uuW', '26598750', 'Gabès', NULL, 'AGENT', 1, 0, '2026-11-25 18:49:26'),
(9, 'citoyen', 'citoyen@gmail.com', '$2y$10$Qesf4koyubk2OUGcTQ11JeooAa6qq9fG.vD6OZt3ZH/uMpnUGBXba', '26598750', 'Kébili', NULL, 'CLIENT', 0, 0, '2026-11-26 09:47:35'),
(10, 'agent', 'agent@gmail.com', '$2y$10$PtAe.zH.SxlHu8G7DysqIe2Uh0L4sx9ijJqlD8TAXQoD75GUX2/bO', '26598757', 'Monastir', NULL, 'AGENT', 1, 0, '2026-11-26 09:55:44'),
(17, 'Nour Haj mefeth', 'nourmefteh940@gmail.com', '$2y$10$RLaH6iISlB/wdE3m9ve2n.XPASljGLJVDWXPx07bi5TtGtQMD0wQq', '21964418', 'Mahdia', 'u17_9c15ceb4b884f008175ff905.png', 'CLIENT', 0, 0, '2026-12-02 12:24:29');

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `applications`
--
ALTER TABLE `applications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_application_offer_user` (`job_offer_id`,`user_id`),
  ADD KEY `idx_applications_user` (`user_id`);

--
-- Index pour la table `articles`
--
ALTER TABLE `articles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_articles_category` (`category_id`),
  ADD KEY `idx_articles_project` (`project_id`);

--
-- Index pour la table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_categories_name` (`name`);

--
-- Index pour la table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_events_project` (`project_id`),
  ADD KEY `idx_events_date` (`event_date`);

--
-- Index pour la table `job_offers`
--
ALTER TABLE `job_offers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_job_offers_project` (`project_id`);

--
-- Index pour la table `milestones`
--
ALTER TABLE `milestones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_milestones_project` (`project_id`);

--
-- Index pour la table `participations`
--
ALTER TABLE `participations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_participation_event_user` (`event_id`,`user_id`),
  ADD KEY `idx_participations_user` (`user_id`);

--
-- Index pour la table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`user_id`);

--
-- Index pour la table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_projects_status` (`status`),
  ADD KEY `idx_projects_governorate` (`governorate`);

--
-- Index pour la table `reclamations`
--
ALTER TABLE `reclamations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reclamations_user` (`user_id`),
  ADD KEY `idx_reclamations_project` (`project_id`),
  ADD KEY `idx_reclamations_status` (`status`);

--
-- Index pour la table `responses`
--
ALTER TABLE `responses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_responses_reclamation` (`reclamation_id`),
  ADD KEY `idx_responses_agent` (`agent_id`);

--
-- Index pour la table `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_tickets_qr` (`qr_code`),
  ADD KEY `idx_tickets_line` (`line_id`),
  ADD KEY `idx_tickets_user` (`user_id`),
  ADD KEY `idx_tickets_status` (`status`);

--
-- Index pour la table `transport_lines`
--
ALTER TABLE `transport_lines`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_transport_lines_name` (`name`,`governorate`),
  ADD KEY `idx_transport_lines_project` (`project_id`),
  ADD KEY `idx_transport_lines_status` (`status`);

--
-- Index pour la table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD KEY `idx_users_role` (`role`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `applications`
--
ALTER TABLE `applications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `articles`
--
ALTER TABLE `articles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `events`
--
ALTER TABLE `events`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `job_offers`
--
ALTER TABLE `job_offers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `milestones`
--
ALTER TABLE `milestones`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `participations`
--
ALTER TABLE `participations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `projects`
--
ALTER TABLE `projects`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `reclamations`
--
ALTER TABLE `reclamations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `responses`
--
ALTER TABLE `responses`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `tickets`
--
ALTER TABLE `tickets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `transport_lines`
--
ALTER TABLE `transport_lines`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `applications`
--
ALTER TABLE `applications`
  ADD CONSTRAINT `fk_applications_offer` FOREIGN KEY (`job_offer_id`) REFERENCES `job_offers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_applications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `articles`
--
ALTER TABLE `articles`
  ADD CONSTRAINT `fk_articles_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_articles_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Contraintes pour la table `events`
--
ALTER TABLE `events`
  ADD CONSTRAINT `fk_events_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Contraintes pour la table `job_offers`
--
ALTER TABLE `job_offers`
  ADD CONSTRAINT `fk_job_offers_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `milestones`
--
ALTER TABLE `milestones`
  ADD CONSTRAINT `fk_milestones_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `participations`
--
ALTER TABLE `participations`
  ADD CONSTRAINT `fk_participations_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_participations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `reclamations`
--
ALTER TABLE `reclamations`
  ADD CONSTRAINT `fk_reclamations_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reclamations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `responses`
--
ALTER TABLE `responses`
  ADD CONSTRAINT `fk_responses_agent` FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_responses_reclamation` FOREIGN KEY (`reclamation_id`) REFERENCES `reclamations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `fk_tickets_line` FOREIGN KEY (`line_id`) REFERENCES `transport_lines` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tickets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `transport_lines`
--
ALTER TABLE `transport_lines`
  ADD CONSTRAINT `fk_transport_lines_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
-- --------------------------------------------------------
-- Win Event: guests (participation_guests) and invitations (event_invitations)
-- --------------------------------------------------------
-- Guests who come with a citizen (max 3 per registration)
CREATE TABLE `participation_guests` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `participation_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → participations (comes with)',
  `full_name` varchar(100) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_guests_participation` (`participation_id`),
  CONSTRAINT `fk_guests_participation` FOREIGN KEY (`participation_id`) REFERENCES `participations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Invitations: a citizen invites someone (by email) to an event; no place is reserved
CREATE TABLE `event_invitations` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → events',
  `inviter_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → users (who invites)',
  `invitee_email` varchar(150) NOT NULL,
  `message` varchar(300) DEFAULT NULL,
  `status` enum('PENDING','ACCEPTED','DECLINED') NOT NULL DEFAULT 'PENDING',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invitation_event_email` (`event_id`, `invitee_email`),
  KEY `idx_invitations_inviter` (`inviter_id`),
  KEY `idx_invitations_email` (`invitee_email`),
  CONSTRAINT `fk_invitations_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_invitations_inviter` FOREIGN KEY (`inviter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Win Event: QR ticket (unique code), notifications of the citizens
-- --------------------------------------------------------
ALTER TABLE `participations` ADD UNIQUE KEY `uq_participations_ticket` (`ticket_code`);

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED NOT NULL COMMENT 'FK → users (receives)',
  `type` varchar(30) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` varchar(500) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_id`, `is_read`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==================================================================================
-- PART 3 — WIN EVENT DEMO DATA (front office + back office)
-- ==================================================================================
-- ---------- 1. accounts (password: Demo1234, hashed with password_hash) ----------
SET @pw = '$2y$10$HS1.wLVj4aHm2aLWbDcKz.sNZbCqgrgBcbsdgIpXFzzaEe2Qr31Xa';
INSERT INTO users (full_name, email, password, phone, governorate, role, is_verified) VALUES
  ('Demo Admin',      'admin@demo.tn',   @pw, '71000001', 'Tunis',  'ADMIN',  1),
  ('Demo Agent',      'agent@demo.tn',   @pw, '71000002', 'Tunis',  'AGENT',  1),
  ('Sarra Ben Ali',   'sarra@demo.tn',   @pw, '22111111', 'Tunis',  'CLIENT', 1),
  ('Amira Trabelsi',  'amira@demo.tn',   @pw, '22222222', 'Sfax',   'CLIENT', 0),
  ('Youssef Gharbi',  'youssef@demo.tn', @pw, '22333333', 'Ariana', 'CLIENT', 0),
  ('Mehdi Jaziri',    'mehdi@demo.tn',   @pw, '22444444', 'Tunis',  'CLIENT', 1),
  ('Ines Mansour',    'ines@demo.tn',    @pw, '22555555', 'Sousse', 'CLIENT', 0),
  ('Karim Bouazizi',  'karim@demo.tn',   @pw, '22666666', 'Tunis',  'CLIENT', 0);

SET @admin = (SELECT id FROM users WHERE email = 'admin@demo.tn');
SET @sarra = (SELECT id FROM users WHERE email = 'sarra@demo.tn');
SET @amira = (SELECT id FROM users WHERE email = 'amira@demo.tn');
SET @youssef = (SELECT id FROM users WHERE email = 'youssef@demo.tn');
SET @mehdi = (SELECT id FROM users WHERE email = 'mehdi@demo.tn');
SET @ines = (SELECT id FROM users WHERE email = 'ines@demo.tn');
SET @karim = (SELECT id FROM users WHERE email = 'karim@demo.tn');

-- ---------- 2. projects an event can be about (FK events.project_id, badge "Near you") ----------
INSERT INTO projects (title, description, governorate, budget, progress, status, start_date, planned_end) VALUES
  ('Sfax tramway (demo)', 'First tramway line of Sfax, 13 km.', 'Sfax', 450000000, 35, 'ACTIVE', CURDATE() - INTERVAL 300 DAY, CURDATE() + INTERVAL 700 DAY),
  ('Avenue Habib Bourguiba renovation (demo)', 'Pavements, lighting and trees of the main avenue.', 'Tunis', 12000000, 60, 'ACTIVE', CURDATE() - INTERVAL 200 DAY, CURDATE() + INTERVAL 120 DAY),
  ('Ariana urban park (demo)', 'A 12-hectare park with playgrounds and a lake.', 'Ariana', 8000000, 100, 'DONE', CURDATE() - INTERVAL 500 DAY, CURDATE() - INTERVAL 10 DAY);

SET @pSfax = (SELECT id FROM projects WHERE title = 'Sfax tramway (demo)');
SET @pTunis = (SELECT id FROM projects WHERE title = 'Avenue Habib Bourguiba renovation (demo)');
SET @pAriana = (SELECT id FROM projects WHERE title = 'Ariana urban park (demo)');

-- ---------- 3. events: one per scenario ----------
INSERT INTO events (title, description, type, event_date, place, capacity, status, project_id) VALUES
  -- E1 open, Sarra registered (→ conflict test with E8, 1 hour later)
  ('Public consultation: Sfax tramway route',
   'Come and give your opinion on the route and the stations of the first tramway line.\nMaps and engineers will be there to answer your questions.',
   'CONSULTATION', DATE_FORMAT(NOW() + INTERVAL 3 DAY, '%Y-%m-%d 18:00:00'), 'Maison de la culture, Sfax', 30, 'SCHEDULED', @pSfax),
  -- E2 FULL (3/3) + waiting list: Sarra #1, Ines #2 (Tunis project → "Near you" for Sarra)
  ('Neighbourhood meeting: Avenue Habib Bourguiba renovation',
   'Presentation of the works schedule and of the traffic changes during the renovation.',
   'MEETING', DATE_FORMAT(NOW() + INTERVAL 5 DAY, '%Y-%m-%d 10:00:00'), 'Tunis City Hall, meeting room B', 3, 'SCHEDULED', @pTunis),
  -- E3 open, big capacity
  ('Opening of the Ariana urban park',
   'Official opening of the new park: guided tour, music and activities for children.',
   'OPENING', DATE_FORMAT(NOW() + INTERVAL 10 DAY, '%Y-%m-%d 16:00:00'), 'Ariana urban park, main entrance', 200, 'SCHEDULED', @pAriana),
  -- E4 starts in 30 minutes → "Registrations closed" (closes 1 hour before)
  ('Citizen workshop: sorting waste in Tunis',
   'A practical workshop to learn how to sort household waste.',
   'MEETING', NOW() + INTERVAL 30 MINUTE, 'Tunis youth centre', 20, 'SCHEDULED', NULL),
  -- E5 PAST, attendance already confirmed (cannot be edited nor deleted: history)
  ('Participatory budget 2027: public consultation',
   'Vote on the projects financed by the participatory budget of the municipality.',
   'CONSULTATION', NOW() - INTERVAL 7 DAY, 'Tunis City Hall, main hall', 100, 'SCHEDULED', NULL),
  -- E6 started 1 hour ago, attendance NOT confirmed yet → test "Confirm attendance"
  ('Information meeting: RN1 roadworks',
   'Detours and timetable of the roadworks on the RN1.',
   'MEETING', NOW() - INTERVAL 1 HOUR, 'Ben Arous municipal hall', 40, 'SCHEDULED', NULL),
  -- E7 CANCELED by the admin (its registrations canceled)
  ('Open day at the new Sousse bus station',
   'Visit of the new bus station before its opening.',
   'OPENING', DATE_FORMAT(NOW() + INTERVAL 6 DAY, '%Y-%m-%d 09:00:00'), 'Sousse bus station', 80, 'CANCELED', NULL),
  -- E8 one hour after E1 → Sarra gets the schedule-conflict message
  ('Q&A with the tramway engineers',
   'An informal question and answer session about the tramway works.',
   'MEETING', DATE_FORMAT(NOW() + INTERVAL 3 DAY, '%Y-%m-%d 19:00:00'), 'Cultural café, Sfax', 25, 'SCHEDULED', @pSfax),
  -- E9 one place left (3/4) → Sarra takes the last place, the next citizen goes on the waiting list
  ('Youth forum: a greener Tunis',
   'Young citizens propose ideas for more green spaces in the city.',
   'CONSULTATION', DATE_FORMAT(NOW() + INTERVAL 8 DAY, '%Y-%m-%d 14:00:00'), 'Cité de la Culture, Tunis', 4, 'SCHEDULED', @pTunis);

SET @e1 = (SELECT id FROM events WHERE title = 'Public consultation: Sfax tramway route');
SET @e2 = (SELECT id FROM events WHERE title = 'Neighbourhood meeting: Avenue Habib Bourguiba renovation');
SET @e3 = (SELECT id FROM events WHERE title = 'Opening of the Ariana urban park');
SET @e4 = (SELECT id FROM events WHERE title = 'Citizen workshop: sorting waste in Tunis');
SET @e5 = (SELECT id FROM events WHERE title = 'Participatory budget 2027: public consultation');
SET @e6 = (SELECT id FROM events WHERE title = 'Information meeting: RN1 roadworks');
SET @e7 = (SELECT id FROM events WHERE title = 'Open day at the new Sousse bus station');
SET @e9 = (SELECT id FROM events WHERE title = 'Youth forum: a greener Tunis');
SET @e8 = (SELECT id FROM events WHERE title = 'Q&A with the tramway engineers');

-- ---------- 4. participations (registered_at sets the order of the waiting list) ----------
INSERT INTO participations (status, attended, event_id, user_id, registered_at) VALUES
  ('ACTIVE',   0, @e1, @sarra,   NOW() - INTERVAL 2 DAY),
  ('ACTIVE',   0, @e1, @amira,   NOW() - INTERVAL 2 DAY),
  ('ACTIVE',   0, @e1, @youssef, NOW() - INTERVAL 1 DAY),

  ('ACTIVE',   0, @e2, @amira,   NOW() - INTERVAL 50 HOUR),
  ('ACTIVE',   0, @e2, @youssef, NOW() - INTERVAL 49 HOUR),
  ('ACTIVE',   0, @e2, @mehdi,   NOW() - INTERVAL 48 HOUR),
  ('WAITLIST', 0, @e2, @sarra,   NOW() - INTERVAL 20 HOUR),
  ('WAITLIST', 0, @e2, @ines,    NOW() - INTERVAL 10 HOUR),

  ('ACTIVE',   0, @e3, @youssef, NOW() - INTERVAL 3 DAY),
  ('ACTIVE',   0, @e3, @karim,   NOW() - INTERVAL 1 DAY),

  ('ACTIVE',   0, @e4, @amira,   NOW() - INTERVAL 1 DAY),

  ('ACTIVE',   1, @e5, @sarra,   NOW() - INTERVAL 12 DAY),
  ('ACTIVE',   1, @e5, @mehdi,   NOW() - INTERVAL 11 DAY),
  ('ACTIVE',   0, @e5, @karim,   NOW() - INTERVAL 10 DAY),

  ('ACTIVE',   0, @e6, @amira,   NOW() - INTERVAL 4 DAY),
  ('ACTIVE',   0, @e6, @mehdi,   NOW() - INTERVAL 3 DAY),
  ('ACTIVE',   0, @e6, @ines,    NOW() - INTERVAL 2 DAY),

  ('CANCELED', 0, @e7, @ines,    NOW() - INTERVAL 5 DAY),
  ('CANCELED', 0, @e7, @karim,   NOW() - INTERVAL 4 DAY),

  ('ACTIVE',   0, @e9, @youssef, NOW() - INTERVAL 3 DAY),
  ('ACTIVE',   0, @e9, @mehdi,   NOW() - INTERVAL 2 DAY);

-- ---------- 5. registration form data: phone, places (seats = 1 + guests), note, accessibility ----------
UPDATE participations p JOIN users u ON u.id = p.user_id SET p.phone = u.phone, p.seats = 1
 WHERE u.email LIKE '%@demo.tn';

-- E9: Youssef comes with 1 guest (2 places) + Mehdi (1 place) = 3 / 4 → one place left
SET @pYoussefE9 = (SELECT id FROM participations WHERE event_id = @e9 AND user_id = @youssef);
UPDATE participations SET seats = 2, note = 'Will there be a session about bike lanes?' WHERE id = @pYoussefE9;
INSERT INTO participation_guests (participation_id, full_name, email, phone) VALUES
  (@pYoussefE9, 'Rania Gharbi', 'rania.gharbi@example.tn', '23777777');

-- E3: Karim comes with his family (2 guests, 3 places) and needs an accessible access
SET @pKarimE3 = (SELECT id FROM participations WHERE event_id = @e3 AND user_id = @karim);
UPDATE participations SET seats = 3, needs_access = 1, note = 'My father uses a wheelchair.' WHERE id = @pKarimE3;
INSERT INTO participation_guests (participation_id, full_name, email, phone) VALUES
  (@pKarimE3, 'Salah Bouazizi', NULL, '24888888'),
  (@pKarimE3, 'Leila Bouazizi', 'leila.b@example.tn', NULL);

-- E2 waiting list: Ines waits with 1 guest (group of 2 → strict FIFO test)
SET @pInesE2 = (SELECT id FROM participations WHERE event_id = @e2 AND user_id = @ines);
UPDATE participations SET seats = 2 WHERE id = @pInesE2;
INSERT INTO participation_guests (participation_id, full_name, email, phone) VALUES
  (@pInesE2, 'Hela Mansour', 'hela.m@example.tn', NULL);

-- ---------- 6. invitations (they do not reserve a place) ----------
INSERT INTO event_invitations (event_id, inviter_id, invitee_email, message, status, created_at) VALUES
  -- received by Sarra → banner on Win Event + "Accept and register" / "Decline"
  (@e9, @mehdi, 'sarra@demo.tn', 'One place left, come with us!', 'PENDING', NOW() - INTERVAL 5 HOUR),
  (@e3, @amira, 'sarra@demo.tn', '', 'PENDING', NOW() - INTERVAL 1 DAY),
  -- sent by Sarra for E1 → list "sent invitations" with the 3 statuses
  (@e1, @sarra, 'mehdi@demo.tn', 'You should come, it is about the tramway.', 'PENDING', NOW() - INTERVAL 1 DAY),
  (@e1, @sarra, 'youssef@demo.tn', '', 'ACCEPTED', NOW() - INTERVAL 36 HOUR),
  (@e1, @sarra, 'karim@demo.tn', '', 'DECLINED', NOW() - INTERVAL 40 HOUR);

-- ---------- 7. more events: a reminder due now, and past months for the statistics charts ----------
INSERT INTO events (title, description, type, event_date, place, capacity, status, project_id) VALUES
  -- E10 in less than 24 hours, Sarra registered 3 days ago → the REMINDER is sent automatically (site + mail)
  ('Information meeting: new bus line 22',
   'Route, stops and timetable of the new bus line 22 between Ariana and the city centre.',
   'MEETING', DATE_FORMAT(NOW() + INTERVAL 20 HOUR, '%Y-%m-%d %H:00:00'), 'Ariana municipal hall', 50, 'SCHEDULED', @pAriana),
  ('Public consultation: new bike lanes in Tunis', 'Where should the first protected bike lanes go?',
   'CONSULTATION', DATE_FORMAT(NOW() - INTERVAL 5 MONTH, '%Y-%m-%d 17:00:00'), 'Tunis City Hall, main hall', 20, 'SCHEDULED', @pTunis),
  ('Neighbourhood meeting: Menzah 6 market', 'Renovation of the covered market of El Menzah 6.',
   'MEETING', DATE_FORMAT(NOW() - INTERVAL 4 MONTH, '%Y-%m-%d 10:00:00'), 'Menzah 6 youth centre', 15, 'SCHEDULED', NULL),
  ('Opening of the Sfax digital library', 'Discover the new digital library: computers, e-books and workshops.',
   'OPENING', DATE_FORMAT(NOW() - INTERVAL 2 MONTH, '%Y-%m-%d 15:00:00'), 'Sfax city library', 30, 'SCHEDULED', NULL),
  ('Citizen workshop: water saving at home', 'Simple gestures and equipment to save water.',
   'MEETING', DATE_FORMAT(NOW() - INTERVAL 1 MONTH, '%Y-%m-%d 18:00:00'), 'Tunis youth centre', 12, 'SCHEDULED', NULL);

SET @e10 = (SELECT id FROM events WHERE title = 'Information meeting: new bus line 22');
SET @h1 = (SELECT id FROM events WHERE title = 'Public consultation: new bike lanes in Tunis');
SET @h2 = (SELECT id FROM events WHERE title = 'Neighbourhood meeting: Menzah 6 market');
SET @h3 = (SELECT id FROM events WHERE title = 'Opening of the Sfax digital library');
SET @h4 = (SELECT id FROM events WHERE title = 'Citizen workshop: water saving at home');
SET @d1 = (SELECT event_date FROM events WHERE id = @h1);
SET @d2 = (SELECT event_date FROM events WHERE id = @h2);
SET @d3 = (SELECT event_date FROM events WHERE id = @h3);
SET @d4 = (SELECT event_date FROM events WHERE id = @h4);

INSERT INTO participations (status, attended, seats, event_id, user_id, registered_at, checked_in_at, canceled_at) VALUES
  ('ACTIVE',   0, 1, @e10, @sarra,   NOW() - INTERVAL 3 DAY, NULL, NULL),
  ('ACTIVE',   0, 2, @e10, @youssef, NOW() - INTERVAL 2 DAY, NULL, NULL),
  -- 5 months ago: 7 places, 5 present, 1 canceled
  ('ACTIVE',   1, 2, @h1, @sarra,   @d1 - INTERVAL 15 DAY, @d1 - INTERVAL 10 MINUTE, NULL),
  ('ACTIVE',   1, 1, @h1, @mehdi,   @d1 - INTERVAL 12 DAY, @d1 - INTERVAL 5 MINUTE, NULL),
  ('ACTIVE',   0, 2, @h1, @karim,   @d1 - INTERVAL 10 DAY, NULL, NULL),
  ('ACTIVE',   1, 2, @h1, @youssef, @d1 - INTERVAL 9 DAY,  @d1 + INTERVAL 3 MINUTE, NULL),
  ('CANCELED', 0, 1, @h1, @amira,   @d1 - INTERVAL 8 DAY,  NULL, @d1 - INTERVAL 2 DAY),
  -- 4 months ago: full (15) with a waiting list that got places after cancellations
  ('ACTIVE',   1, 4, @h2, @karim,   @d2 - INTERVAL 20 DAY, @d2 - INTERVAL 20 MINUTE, NULL),
  ('ACTIVE',   1, 3, @h2, @ines,    @d2 - INTERVAL 18 DAY, @d2 - INTERVAL 8 MINUTE, NULL),
  ('ACTIVE',   1, 4, @h2, @mehdi,   @d2 - INTERVAL 15 DAY, @d2 - INTERVAL 2 MINUTE, NULL),
  ('ACTIVE',   0, 4, @h2, @youssef, @d2 - INTERVAL 14 DAY, NULL, NULL),
  ('CANCELED', 0, 2, @h2, @sarra,   @d2 - INTERVAL 12 DAY, NULL, @d2 - INTERVAL 5 DAY),
  ('CANCELED', 0, 1, @h2, @amira,   @d2 - INTERVAL 11 DAY, NULL, @d2 - INTERVAL 1 DAY),
  -- 2 months ago
  ('ACTIVE',   1, 3, @h3, @amira,   @d3 - INTERVAL 10 DAY, @d3 - INTERVAL 15 MINUTE, NULL),
  ('ACTIVE',   1, 1, @h3, @sarra,   @d3 - INTERVAL 9 DAY,  @d3 - INTERVAL 4 MINUTE, NULL),
  ('ACTIVE',   1, 2, @h3, @ines,    @d3 - INTERVAL 8 DAY,  @d3 + INTERVAL 6 MINUTE, NULL),
  ('ACTIVE',   0, 1, @h3, @karim,   @d3 - INTERVAL 6 DAY,  NULL, NULL),
  ('CANCELED', 0, 2, @h3, @youssef, @d3 - INTERVAL 5 DAY,  NULL, @d3 - INTERVAL 3 DAY),
  -- 1 month ago
  ('ACTIVE',   1, 2, @h4, @mehdi,   @d4 - INTERVAL 7 DAY, @d4 - INTERVAL 12 MINUTE, NULL),
  ('ACTIVE',   1, 1, @h4, @sarra,   @d4 - INTERVAL 6 DAY, @d4 - INTERVAL 1 MINUTE, NULL),
  ('ACTIVE',   0, 1, @h4, @amira,   @d4 - INTERVAL 6 DAY, NULL, NULL),
  ('CANCELED', 0, 3, @h4, @karim,   @d4 - INTERVAL 5 DAY, NULL, @d4 - INTERVAL 2 DAY);

-- ---------- 8. tickets, check-in, cancellation dates ----------
UPDATE participations p JOIN users u ON u.id = p.user_id
   SET p.phone = COALESCE(p.phone, u.phone),
       p.ticket_code = LEFT(SHA2(CONCAT(p.id, '-', RAND(), '-', NOW(6)), 256), 24)
 WHERE u.email LIKE '%@demo.tn';
UPDATE participations SET ticket_code = 'de30e6000000000000000001' WHERE event_id = @e6 AND user_id = @mehdi;
UPDATE participations SET ticket_code = 'de30e6000000000000000002' WHERE event_id = @e6 AND user_id = @ines;
UPDATE participations SET ticket_code = 'de30e5000000000000000005' WHERE event_id = @e5 AND user_id = @sarra;
UPDATE participations SET ticket_code = 'de30e1000000000000000003' WHERE event_id = @e1 AND user_id = @sarra;
UPDATE participations SET ticket_code = 'de30e2000000000000000004' WHERE event_id = @e2 AND user_id = @sarra;
-- E5 (past): attendance confirmed at the entrance; E6 (started 1 h ago): Amira already scanned
UPDATE participations p JOIN events e ON e.id = p.event_id SET p.checked_in_at = e.event_date - INTERVAL 7 MINUTE
 WHERE p.event_id = @e5 AND p.attended = 1;
UPDATE participations SET attended = 1, checked_in_at = NOW() - INTERVAL 70 MINUTE WHERE event_id = @e6 AND user_id = @amira;
UPDATE participations SET canceled_at = NOW() - INTERVAL 1 DAY WHERE event_id = @e7;
-- E4 starts in 30 minutes: Amira was already reminded (the reminder is sent once)
UPDATE participations SET reminder_sent_at = NOW() - INTERVAL 2 HOUR WHERE event_id = @e4;

-- ---------- 9. notifications already received by Sarra ----------
INSERT INTO notifications (user_id, type, title, message, link, is_read, created_at) VALUES
  (@sarra, 'REGISTERED', 'Registration confirmed', 'You are registered to "Public consultation: Sfax tramway route". Your ticket with its QR code was sent by mail and can be downloaded.',
   CONCAT('index.php?action=event&id=', @e1), 1, NOW() - INTERVAL 2 DAY),
  (@sarra, 'WAITLIST', 'You are on the waiting list (#1)', '"Neighbourhood meeting: Avenue Habib Bourguiba renovation" is full. You will get your place(s) automatically, and be notified, as soon as they are freed.',
   CONCAT('index.php?action=event&id=', @e2), 0, NOW() - INTERVAL 20 HOUR);

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
