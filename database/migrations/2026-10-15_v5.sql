-- ============================================================
-- Gaming Hub — Migration v4 → v5 (Wordle du jour évalué par le serveur)
-- À exécuter UNE fois sur une base v4 existante (phpMyAdmin → SQL).
-- Une installation neuve n'en a pas besoin : schema.sql contient déjà tout.
--
-- Pense aussi à ajouter APP_KEY dans le .env (voir .env.example) : c'est la clé
-- secrète qui choisit le mot du jour. Sans elle, une clé de repli est dérivée des
-- identifiants de la base.
-- ============================================================

SET NAMES utf8mb4;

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
