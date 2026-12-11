-- ROLLBACK for migration_20261211_identity_fraud.sql
-- Run ONLY if the forward migration was applied and must be reversed.
-- phpMyAdmin -> pastil_db -> Import -> this file -> Go.
--
-- WARNING: Reversing the status ENUM collapses the new statuses. Any order row
-- currently 'awaiting_confirmation', 'confirmed', 'ready_for_pickup',
-- 'customer_cancelled', 'expired' or 'no_show' CANNOT be stored in the old enum
-- and the UPDATE below maps them to the closest old value:
--   awaiting_confirmation/confirmed -> new
--   ready_for_pickup                -> ready
--   customer_cancelled              -> cancelled
--   expired/no_show                 -> cancelled
-- Order rows themselves are preserved; only status labels are mapped.
--
-- DATA LOSS: The new tracking columns (no-show timestamps, reliability counters,
-- audit log, thresholds) are dropped. Copy any data you need first, e.g.:
--   SELECT * FROM admin_audit_log;  SELECT * FROM order_thresholds;

SET NAMES utf8mb4;
USE `pastil_db`;

-- 1. Map new statuses back onto the original enum values
UPDATE `orders` SET `status` = 'new'       WHERE `status` IN ('awaiting_confirmation', 'confirmed');
UPDATE `orders` SET `status` = 'ready'     WHERE `status` = 'ready_for_pickup';
UPDATE `orders` SET `status` = 'cancelled' WHERE `status` IN ('customer_cancelled', 'expired', 'no_show');

-- 2. Restore the original status enum
ALTER TABLE `orders`
  CHANGE COLUMN `status` `status` enum(
    'new',
    'preparing',
    'ready',
    'completed',
    'cancelled'
  ) NOT NULL DEFAULT 'new';

-- 3. Drop the orders columns added by the migration (one by one for resilience)
ALTER TABLE `orders` DROP COLUMN IF EXISTS `payment_method`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `payment_reference`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `payment_completed_at`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `payment_failed_reason`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `server_calculated_total`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `deposit_amount`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `deposit_required_reason`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `customer_cancelled_at`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `admin_no_show_by`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `admin_no_show_at`;
ALTER TABLE `orders` DROP INDEX IF EXISTS `idx_orders_status_user`;

-- 4. Drop the users columns added by the migration (one by one for resilience)
ALTER TABLE `users` DROP INDEX IF EXISTS `idx_users_risk_level`;
ALTER TABLE `users` DROP INDEX IF EXISTS `verification_token`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `email_verified`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `verification_token`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `email_verification_sent_at`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `successful_orders`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `total_cancellations`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `expired_unconfirmed`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `admin_no_shows`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `total_payments`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `risk_level`;
ALTER TABLE `users` DROP COLUMN IF EXISTS `last_order_at`;

-- 5. Drop the order_items columns added by the migration (one by one for resilience)
ALTER TABLE `order_items` DROP COLUMN IF EXISTS `deposit_fraction`;
ALTER TABLE `order_items` DROP COLUMN IF EXISTS `is_deposit_item`;

-- 6. Drop the new tables (copies any needed data out first - see header)
DROP TABLE IF EXISTS `order_thresholds`;
DROP TABLE IF EXISTS `admin_audit_log`;

-- 7. Drop the new orders columns added in step 5 (one by one for resilience)
ALTER TABLE `orders` DROP COLUMN IF EXISTS `order_expires_at`;
ALTER TABLE `orders` DROP COLUMN IF EXISTS `submission_token`;
ALTER TABLE `orders` DROP INDEX IF EXISTS `submission_token`;

-- Verify (run in phpMyAdmin SQL tab):
-- SHOW COLUMNS FROM `orders` LIKE 'status';   -- expect old 5-value enum, default 'new'
-- SHOW COLUMNS FROM `users` LIKE 'email%';    -- expect empty result
-- SHOW TABLES LIKE 'order_thresholds';        -- expect empty result
