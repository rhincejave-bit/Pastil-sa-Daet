-- Phone verification columns for pastil_db.users
-- Idempotent: safe to re-run. MariaDB 10.5+ supports ADD COLUMN IF NOT EXISTS.
-- Run with: mysql -u root pastil_db < db/migrate_phone_verification.sql

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS phone_verified tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS phone_verification_token_hash char(64) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone_verification_expires_at datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone_verification_sent_at datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone_verification_send_count int(11) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS phone_verification_attempts int(11) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS phone_verified_at datetime DEFAULT NULL;

-- Note: phone_verification_sent_at doubles as both the cooldown clock (60s)
-- and the hourly-rate window anchor (send_count resets when the last send is
-- older than 1 hour).
