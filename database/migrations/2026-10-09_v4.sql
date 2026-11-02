-- ============================================================
-- Gaming Hub — Migration v3 → v4 (« Pavillon noir »)
-- À exécuter UNE fois sur une base v3 existante (phpMyAdmin → SQL).
-- Une installation neuve n'en a pas besoin : schema.sql contient déjà tout.
-- ============================================================

SET NAMES utf8mb4;

-- Anti-bruteforce : tentatives de connexion ratées
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `ip` VARCHAR(45) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ip` (`ip`, `attempted_at`),
  KEY `idx_user` (`username`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Liens de réinitialisation de mot de passe (générés par un admin)
CREATE TABLE IF NOT EXISTS `password_resets` (
  `token_hash` CHAR(64) NOT NULL,
  `user_id` INT NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_by` INT DEFAULT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `idx_user` (`user_id`),
  CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notifications (demandes d'ami, invitations, sceaux…)
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `type` VARCHAR(30) NOT NULL,
  `data` JSON DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_unread` (`user_id`, `is_read`, `id`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Classement ELO (échecs et Puissance 4 en ligne)
CREATE TABLE IF NOT EXISTS `ratings` (
  `user_id` INT NOT NULL,
  `game_type` VARCHAR(50) NOT NULL,
  `rating` INT NOT NULL DEFAULT 1200,
  `peak` INT NOT NULL DEFAULT 1200,
  `games` INT NOT NULL DEFAULT 0,
  `wins` INT NOT NULL DEFAULT 0,
  `losses` INT NOT NULL DEFAULT 0,
  `draws` INT NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `game_type`),
  KEY `idx_game_rating` (`game_type`, `rating`),
  CONSTRAINT `fk_rating_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Défi du jour : un résultat par joueur, par jour et par jeu
CREATE TABLE IF NOT EXISTS `daily_results` (
  `user_id` INT NOT NULL,
  `day` DATE NOT NULL,
  `game` VARCHAR(20) NOT NULL,
  `won` TINYINT(1) NOT NULL DEFAULT 0,
  `score` INT NOT NULL DEFAULT 0,
  `attempts` INT NOT NULL DEFAULT 0,
  `duration` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `day`, `game`),
  KEY `idx_day_game` (`day`, `game`),
  CONSTRAINT `fk_daily_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des actions d'administration
CREATE TABLE IF NOT EXISTS `admin_log` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `admin_id` INT DEFAULT NULL,
  `action` VARCHAR(40) NOT NULL,
  `target_user_id` INT DEFAULT NULL,
  `details` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `fk_log_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_log_target` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sceaux (succès) : identifiant texte stable, définitions dans src/achievements.php
ALTER TABLE `achievements` ADD COLUMN IF NOT EXISTS `code` VARCHAR(50) DEFAULT NULL AFTER `id`;
ALTER TABLE `achievements` ADD UNIQUE KEY IF NOT EXISTS `uniq_code` (`code`);

-- Bannissement
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `banned_until` DATETIME DEFAULT NULL AFTER `is_admin`;

-- Amitiés : index pour retrouver les deux sens rapidement
ALTER TABLE `friendships` ADD KEY IF NOT EXISTS `idx_user2` (`user_id2`, `status`);
