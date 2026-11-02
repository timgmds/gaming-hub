-- ============================================================
-- Gaming Hub — Schéma complet (v5)
-- Installation neuve uniquement. Pour une base existante, exécuter
-- les migrations de database/migrations/ dans l'ordre (v3, v4 puis v5).
--
-- Docker l'exécute automatiquement au premier démarrage.
-- Sinon : importe-le dans phpMyAdmin sur une base vide.
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- 1. Utilisateurs & social
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `avatar_url` VARCHAR(255) DEFAULT NULL,
  `preferences` JSON DEFAULT NULL COMMENT 'Réglages : thème, son, etc.',
  `remember_token` VARCHAR(255) DEFAULT NULL,
  `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
  `banned_until` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_activity` (
  `user_id` INT NOT NULL,
  `last_seen` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  KEY `idx_last_seen` (`last_seen`),
  CONSTRAINT `fk_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `friendships` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id1` INT NOT NULL,
  `user_id2` INT NOT NULL,
  `status` ENUM('pending','accepted','blocked') DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_friendship` (`user_id1`,`user_id2`),
  KEY `idx_user2` (`user_id2`, `status`),
  CONSTRAINT `fk_friend1` FOREIGN KEY (`user_id1`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_friend2` FOREIGN KEY (`user_id2`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Le nettoyage (500 derniers messages) est fait en PHP :
-- un trigger ne peut pas supprimer dans la table qui l'a déclenché.
CREATE TABLE IF NOT EXISTS `chat_messages` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_chat_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. Statistiques, historique, succès
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `game_stats` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `game_type` VARCHAR(50) NOT NULL,
  `played` INT NOT NULL DEFAULT 0,
  `won` INT NOT NULL DEFAULT 0,
  `best_score` INT NOT NULL DEFAULT 0,
  `total_time` INT NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_game` (`user_id`,`game_type`),
  KEY `idx_game_score` (`game_type`,`best_score`),
  CONSTRAINT `fk_stats_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `score_history` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `game_type` VARCHAR(50) NOT NULL,
  `score` INT NOT NULL DEFAULT 0,
  `won` TINYINT(1) NOT NULL DEFAULT 0,
  `duration` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_game` (`user_id`,`game_type`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `fk_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `achievements` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) DEFAULT NULL COMMENT 'Identifiant stable (définitions dans src/achievements.php)',
  `name` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `game_type` VARCHAR(50) DEFAULT 'global',
  `icon_url` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_achievements` (
  `user_id` INT NOT NULL,
  `achievement_id` INT NOT NULL,
  `unlocked_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`,`achievement_id`),
  CONSTRAINT `fk_ua_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ua_achiev` FOREIGN KEY (`achievement_id`) REFERENCES `achievements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. Multijoueur (Puissance 4 en ligne)
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `multiplayer_rooms` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `game_type` VARCHAR(50) NOT NULL,
  `room_code` VARCHAR(10) DEFAULT NULL,
  `is_public` TINYINT(1) NOT NULL DEFAULT 1,
  `status` ENUM('waiting','playing','finished') NOT NULL DEFAULT 'waiting',
  `player1_id` INT NOT NULL,
  `player2_id` INT DEFAULT NULL,
  `current_turn` INT DEFAULT NULL,
  `winner_id` INT DEFAULT NULL,
  `is_draw` TINYINT(1) NOT NULL DEFAULT 0,
  `game_state` JSON DEFAULT NULL,
  `last_move` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `room_code` (`room_code`),
  KEY `idx_matchmaking` (`game_type`,`status`,`is_public`),
  CONSTRAINT `fk_room_p1` FOREIGN KEY (`player1_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_room_p2` FOREIGN KEY (`player2_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `match_history_multi` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `game_type` VARCHAR(50) NOT NULL,
  `player1_id` INT DEFAULT NULL,
  `player2_id` INT DEFAULT NULL,
  `winner_id` INT DEFAULT NULL,
  `ended_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_mh_p1` FOREIGN KEY (`player1_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mh_p2` FOREIGN KEY (`player2_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. Poker Texas Hold'em
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `poker_tables` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(40) NOT NULL,
  `host_id` INT NOT NULL,
  `max_players` TINYINT NOT NULL DEFAULT 6,
  `starting_chips` INT NOT NULL DEFAULT 1000,
  `small_blind` INT NOT NULL DEFAULT 10,
  `big_blind` INT NOT NULL DEFAULT 20,
  `current_state` ENUM('waiting','preflop','flop','turn','river','showdown') NOT NULL DEFAULT 'waiting',
  `hand_number` INT NOT NULL DEFAULT 0,
  `board_cards` JSON DEFAULT NULL,
  `deck` JSON DEFAULT NULL,
  `current_bet` INT NOT NULL DEFAULT 0,
  `min_raise` INT NOT NULL DEFAULT 20 COMMENT 'Taille minimale d''une relance',
  `dealer_pos` TINYINT NOT NULL DEFAULT -1,
  `turn_pos` TINYINT NOT NULL DEFAULT -1,
  `turn_started_ms` BIGINT NOT NULL DEFAULT 0,
  `hand_ended_ms` BIGINT NOT NULL DEFAULT 0,
  `winner_msg` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_poker_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Statuts : waiting = assis mais pas dans la main en cours,
--           playing / allin / folded = dans la main, out = plus de jetons
CREATE TABLE IF NOT EXISTS `poker_players` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `table_id` INT NOT NULL,
  `user_id` INT DEFAULT NULL COMMENT 'NULL pour les bots',
  `bot_name` VARCHAR(30) DEFAULT NULL,
  `is_bot` TINYINT(1) NOT NULL DEFAULT 0,
  `position` TINYINT NOT NULL,
  `chips` INT NOT NULL DEFAULT 0,
  `bet` INT NOT NULL DEFAULT 0 COMMENT 'Mise sur le tour d''enchères en cours',
  `total_bet` INT NOT NULL DEFAULT 0 COMMENT 'Mise totale sur la main (side pots)',
  `hand` JSON DEFAULT NULL,
  `status` ENUM('waiting','playing','allin','folded','out') NOT NULL DEFAULT 'waiting',
  `has_acted` TINYINT(1) NOT NULL DEFAULT 0,
  `last_action` VARCHAR(30) NOT NULL DEFAULT '',
  `won_amount` INT NOT NULL DEFAULT 0,
  `left_table` TINYINT(1) NOT NULL DEFAULT 0,
  `last_ping` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `table_seat` (`table_id`,`position`),
  UNIQUE KEY `table_user` (`table_id`,`user_id`),
  CONSTRAINT `fk_pp_table` FOREIGN KEY (`table_id`) REFERENCES `poker_tables` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `poker_chat` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `table_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `message` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_table` (`table_id`,`id`),
  CONSTRAINT `fk_pc_table` FOREIGN KEY (`table_id`) REFERENCES `poker_tables` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. Sécurité, social, défis (v4 ; daily_progress en v5)
-- ------------------------------------------------------------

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

-- Défi du jour évalué par le serveur (Wordle) : partie en cours, le mot ne quitte jamais le serveur avant la fin.
-- state = JSON {"answer": mot, "guesses": [essais]} ; le chrono part de started_at (ouverture du défi).
CREATE TABLE IF NOT EXISTS `daily_progress` (
  `user_id` INT NOT NULL,
  `day` DATE NOT NULL,
  `game` VARCHAR(20) NOT NULL,
  `state` TEXT NOT NULL,
  `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`, `day`, `game`),
  CONSTRAINT `fk_progress_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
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

SET FOREIGN_KEY_CHECKS = 1;
