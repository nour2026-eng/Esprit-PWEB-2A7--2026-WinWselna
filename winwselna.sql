-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1
-- Généré le : mer. 02 déc. 2026 à 13:03
-- Version du serveur : 10.4.32-MariaDB
-- Version de PHP : 8.2.12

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
  `type` enum('CONSULTATION','MEETING','OPENING') NOT NULL DEFAULT 'MEETING',
  `event_date` datetime NOT NULL,
  `place` varchar(150) NOT NULL,
  `capacity` int(10) UNSIGNED NOT NULL DEFAULT 50,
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
  `status` enum('ACTIVE','CANCELED') NOT NULL DEFAULT 'ACTIVE',
  `attended` tinyint(1) NOT NULL DEFAULT 0,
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
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
