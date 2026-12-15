-- Resend rate-limit tracking for email verification links
-- Migration Date: 2026-12-15
-- Purpose: customer-auth.php 'resend-verification' action records one row per
--          resend here and refuses a new email within 60 seconds of the last.
--
-- HOW TO RUN (XAMPP / phpMyAdmin):
--   1. Back up first: phpMyAdmin -> pastil_db -> Export -> Quick, SQL -> Go.
--   2. phpMyAdmin -> pastil_db -> Import -> choose this file -> Go.
--
-- IDEMPOTENT: safe to re-run (CREATE TABLE IF NOT EXISTS).
-- DATA LOSS: None. Creates one new table; no ALTER, no DROP, no DELETE.

SET NAMES utf8mb4;
USE `pastil_db`;

CREATE TABLE IF NOT EXISTS `verification_resends` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_verification_resends_user` (`user_id`, `created_at`),
  CONSTRAINT `fk_verification_resends_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- VERIFY (should return the table with 3 columns and the FK/index above):
--   SHOW CREATE TABLE verification_resends;
