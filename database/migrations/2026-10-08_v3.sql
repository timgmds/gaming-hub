-- ============================================================
-- Migration v2 → v3 (base déjà en ligne chez l'hébergeur)
-- À exécuter UNE fois dans phpMyAdmin, onglet SQL.
--
-- ⚠️ Les tables du poker sont recréées : les tables/parties de
--    poker en cours sont perdues (de toute façon la création de
--    table plantait en v2). Utilisateurs, scores et chat sont conservés.
-- ============================================================

SET NAMES utf8mb4;

-- 1. Objets SQL remplacés par du PHP
--    (le trigger empêchait carrément d'écrire dans le chat : erreur 1442)
DROP TRIGGER IF EXISTS `cleanup_old_messages`;
DROP PROCEDURE IF EXISTS `update_game_stats`;
DROP FUNCTION IF EXISTS `get_user_rank`;
DROP VIEW IF EXISTS `leaderboard_view`;

-- 2. Puissance 4 en ligne : statut explicite + matchs nuls
ALTER TABLE `multiplayer_rooms`
  ADD COLUMN `status` ENUM('waiting','playing','finished') NOT NULL DEFAULT 'waiting' AFTER `is_public`,
  ADD COLUMN `is_draw` TINYINT(1) NOT NULL DEFAULT 0 AFTER `winner_id`;

UPDATE `multiplayer_rooms` SET `status` = CASE
  WHEN `winner_id` IS NOT NULL THEN 'finished'
  WHEN `player2_id` IS NOT NULL THEN 'playing'
  ELSE 'waiting' END;

-- 3. Index utiles
ALTER TABLE `user_activity` ADD KEY `idx_last_seen` (`last_seen`);
ALTER TABLE `score_history` ADD KEY `idx_created` (`created_at`);
ALTER TABLE `game_stats` ADD KEY `idx_game_score` (`game_type`,`best_score`);

-- 4. Poker : nouvelles tables (bots sans faux user_id, side pots, timer…)
DROP TABLE IF EXISTS `poker_chat`;
DROP TABLE IF EXISTS `poker_players`;
DROP TABLE IF EXISTS `poker_tables`;

CREATE TABLE `poker_tables` (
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
  `min_raise` INT NOT NULL DEFAULT 20,
  `dealer_pos` TINYINT NOT NULL DEFAULT -1,
  `turn_pos` TINYINT NOT NULL DEFAULT -1,
  `turn_started_ms` BIGINT NOT NULL DEFAULT 0,
  `hand_ended_ms` BIGINT NOT NULL DEFAULT 0,
  `winner_msg` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_poker_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `poker_players` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `table_id` INT NOT NULL,
  `user_id` INT DEFAULT NULL,
  `bot_name` VARCHAR(30) DEFAULT NULL,
  `is_bot` TINYINT(1) NOT NULL DEFAULT 0,
  `position` TINYINT NOT NULL,
  `chips` INT NOT NULL DEFAULT 0,
  `bet` INT NOT NULL DEFAULT 0,
  `total_bet` INT NOT NULL DEFAULT 0,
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

CREATE TABLE `poker_chat` (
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
