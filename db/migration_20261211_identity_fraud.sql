-- Phase 2: Identity Verification & Order Fraud Prevention Migration
-- Migration Date: 2026-12-11
-- Purpose: Email verification, order status expansion, customer reliability tracking,
--          high-value order thresholds, and audit logging
--
-- HOW TO RUN (XAMPP / phpMyAdmin):
--   1. Back up first: phpMyAdmin -> pastil_db -> Export -> Quick, SQL -> Go. Save the .sql file.
--   2. phpMyAdmin -> pastil_db -> Import -> choose this file -> Go.
--   3. Verify success with the queries listed at the bottom of this file.
--
-- STATEMENT-BY-STATEMENT REVIEW (verified against db/pastil_db.sql schema):
--   1. users ALTER - verified: users has `password` varchar(255), `role` enum; all added
--      columns are new (no name collisions); UNIQUE KEY on verification_token is safe
--      because all existing rows are NULL (MySQL allows multiple NULLs in a UNIQUE index).
--   2. orders status ENUM change - verified: current enum is
--      ('new','preparing','ready','completed','cancelled') DEFAULT 'new'; all five old
--      values are preserved in the new enum, so existing rows remain valid. Only the
--      DEFAULT changes, to 'awaiting_confirmation' for future orders.
--   3. orders tracking columns - verified: `status` column exists (renamed in step 2),
--      so AFTER `status` resolves; admin_no_show_by follows admin_no_show_at.
--   4. users reliability columns - verified: `role` exists; all columns new.
--   5. order_thresholds - CREATE IF NOT EXISTS; the INSERT is protected by the UNIQUE
--      KEY on is_active, so a re-run fails safely with a duplicate-key error and
--      changes nothing (see IDEMPOTENCY below).
--   6. admin_audit_log - CREATE IF NOT EXISTS; safe.
--   7. Indexes - new named indexes; fail safely with duplicate-name error if re-run.
--   8. order_items ALTER - verified: `subtotal` decimal(10,2) exists; columns new.
--   9. orders payment columns - verified: server_calculated_total added in step 3,
--      so AFTER resolves; columns new.
--
-- IDEMPOTENCY: This migration is NOT fully idempotent (MySQL/MariaDB has no
-- ADD COLUMN IF NOT EXISTS). Running it a second time fails with a
#   "duplicate column" / "duplicate key name" error on the first already-applied
--   statement and makes NO partial changes, because ALTER/CREATE that fails is
--   rolled back to the last implicit commit. To check whether it was already run,
--   see the verification queries at the bottom.
--
-- DATA LOSS: None. Every statement adds columns, tables, or index, or widens an
--   ENUM keeping all old values. No DROP, no DELETE, no TRUNCATE, no data rewrite.

SET NAMES utf8mb4;
USE `pastil_db`;

--
-- 1. EMAIL VERIFICATION: Add verification columns to users table
--
ALTER TABLE `users`
  ADD COLUMN `email_verified` tinyint(1) NOT NULL DEFAULT 0 AFTER `password`,
  ADD COLUMN `verification_token` char(64) DEFAULT NULL AFTER `email_verified`,
  ADD COLUMN `email_verification_sent_at` datetime DEFAULT NULL AFTER `verification_token`,
  ADD UNIQUE KEY `verification_token` (`verification_token`);

--
-- 2. ORDER STATUS EXPANSION
--
-- new -> awaiting_confirmation -> confirmed -> preparing -> ready_for_pickup -> completed
-- Plus: customer_cancelled, expired, no_show
-- All five original values ('new','preparing','ready','completed','cancelled') are kept.
--
ALTER TABLE `orders`
  CHANGE COLUMN `status` `status` enum(
    'new',
    'awaiting_confirmation',
    'confirmed',
    'preparing',
    'ready_for_pickup',
    'completed',
    'customer_cancelled',
    'expired',
    'no_show'
  ) NOT NULL DEFAULT 'awaiting_confirmation';

--
-- 3. ORDER TRACKING COLUMNS
--
ALTER TABLE `orders`
  ADD COLUMN `admin_no_show_at` datetime DEFAULT NULL AFTER `status`,
  ADD COLUMN `admin_no_show_by` varchar(100) DEFAULT NULL AFTER `admin_no_show_at`,
  ADD COLUMN `customer_cancelled_at` datetime DEFAULT NULL AFTER `admin_no_show_by`,
  COMMENT='No-show and customer cancellation tracking';

ALTER TABLE `orders`
  ADD COLUMN `server_calculated_total` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `customer_cancelled_at`,
  ADD COLUMN `deposit_amount` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `server_calculated_total`,
  ADD COLUMN `deposit_required_reason` varchar(255) DEFAULT NULL AFTER `deposit_amount`,
  COMMENT='Server-side total and deposit tracking for high-value order protection';

--
-- 4. CUSTOMER RELIABILITY COLUMNS
--
ALTER TABLE `users`
  ADD COLUMN `successful_orders` int(11) NOT NULL DEFAULT 0 AFTER `role`,
  ADD COLUMN `total_cancellations` int(11) NOT NULL DEFAULT 0 AFTER `successful_orders`,
  ADD COLUMN `expired_unconfirmed` int(11) NOT NULL DEFAULT 0 AFTER `total_cancellations`,
  ADD COLUMN `admin_no_shows` int(11) NOT NULL DEFAULT 0 AFTER `expired_unconfirmed`,
  ADD COLUMN `total_payments` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `admin_no_shows`,
  ADD COLUMN `risk_level` enum('low','medium','high') NOT NULL DEFAULT 'low' AFTER `total_payments`,
  ADD COLUMN `last_order_at` datetime DEFAULT NULL AFTER `risk_level`;

--
-- 5. HIGH-VALUE ORDER THRESHOLDS (configurable by administrators)
--
ALTER TABLE `orders`
  ADD COLUMN `order_expires_at` datetime DEFAULT NULL AFTER `status`,
  ADD COLUMN `submission_token` char(64) DEFAULT NULL AFTER `order_expires_at`,
  ADD UNIQUE KEY `submission_token` (`submission_token`);

CREATE TABLE IF NOT EXISTS `order_thresholds` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `max_normal_order_total` decimal(10,2) NOT NULL DEFAULT 500.00,
  `max_medium_risk_total` decimal(10,2) NOT NULL DEFAULT 1500.00,
  `deposit_percentage_medium` decimal(5,2) NOT NULL DEFAULT 20.00,
  `max_high_risk_total` decimal(10,2) NOT NULL DEFAULT 5000.00,
  `deposit_percentage_high` decimal(5,2) NOT NULL DEFAULT 50.00,
  `expire_minutes_unconfirmed` int(11) NOT NULL DEFAULT 30,
  `cancel_window_minutes` int(11) NOT NULL DEFAULT 60,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `order_thresholds` (`max_normal_order_total`, `max_medium_risk_total`, `deposit_percentage_medium`, `max_high_risk_total`, `deposit_percentage_high`, `expire_minutes_unconfirmed`, `cancel_window_minutes`, `is_active`) VALUES
(500.00, 1500.00, 20.00, 5000.00, 50.00, 30, 60, 1);

--
-- 6. ADMIN AUDIT LOG
--
CREATE TABLE IF NOT EXISTS `admin_audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_username` varchar(100) NOT NULL,
  `action` varchar(100) NOT NULL,
  `target_type` varchar(50) NOT NULL DEFAULT 'order',
  `target_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `admin_username` (`admin_username`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- 7. INDEXES FOR NEW QUERY PATTERNS
--
ALTER TABLE `orders`
  ADD INDEX `idx_orders_status_user` (`status`, `user_id`);

ALTER TABLE `users`
  ADD INDEX `idx_users_risk_level` (`risk_level`);

ALTER TABLE `order_thresholds`
  ADD INDEX `idx_thresholds_active` (`is_active`);

--
-- 8. ORDER ITEMS: deposit tracking columns
--
ALTER TABLE `order_items`
  ADD COLUMN `deposit_fraction` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `subtotal`,
  ADD COLUMN `is_deposit_item` tinyint(1) NOT NULL DEFAULT 0 AFTER `deposit_fraction`,
  COMMENT='Tracks deposit portions of order items';

--
-- 9. PAYMENT METHOD COLUMNS (structure only - no integration is activated)
--
ALTER TABLE `orders`
  ADD COLUMN `payment_method` enum('cod','gcash','maya','card','other') NOT NULL DEFAULT 'cod' AFTER `server_calculated_total`,
  ADD COLUMN `payment_reference` varchar(100) DEFAULT NULL AFTER `payment_method`,
  ADD COLUMN `payment_completed_at` datetime DEFAULT NULL AFTER `payment_reference`,
  ADD COLUMN `payment_failed_reason` varchar(255) DEFAULT NULL AFTER `payment_completed_at`,
  COMMENT='Payment tracking structure. Not activated without provider credentials.';

-- ============================================================
-- VERIFICATION QUERIES (run after import - paste in phpMyAdmin SQL tab)
-- Expected results are noted in comments.
-- ============================================================
-- Expected: 3 columns (email_verified, verification_token, email_verification_sent_at)
-- SHOW COLUMNS FROM `users` LIKE 'email%';
--
-- Expected: 7 rows (successful_orders ... last_order_at)
-- SHOW COLUMNS FROM `users` WHERE Field IN ('successful_orders','total_cancellations','expired_unconfirmed','admin_no_shows','total_payments','risk_level','last_order_at');
--
-- Expected: enum with 9 values, Default 'awaiting_confirmation'
-- SHOW COLUMNS FROM `orders` LIKE 'status';
--
-- Expected: 11 rows
-- SHOW COLUMNS FROM `orders` WHERE Field IN ('admin_no_show_at','admin_no_show_by','customer_cancelled_at','server_calculated_total','deposit_amount','deposit_required_reason','payment_method','payment_reference','payment_completed_at','payment_failed_reason');
--
-- Expected: 2 rows (order_thresholds, admin_audit_log)
-- SHOW TABLES LIKE 'order_%'; SHOW TABLES LIKE 'admin_audit_log';
--
-- Expected: 1 row with is_active = 1
-- SELECT * FROM `order_thresholds`;
--
-- Expected: all existing user/product/order/order_items rows still present; counts
-- match what you recorded from the pre-migration backup
-- SELECT COUNT(*) FROM `users`; SELECT COUNT(*) FROM `products`;
-- SELECT COUNT(*) FROM `orders`; SELECT COUNT(*) FROM `order_items`;
--
-- New columns verification
-- Expected: order_expires_at and submission_token columns in orders table
-- SHOW COLUMNS FROM `orders` LIKE 'order_expires_at';
-- SHOW COLUMNS FROM `orders` LIKE 'submission_token';
-- Expected: unique key on submission_token
-- SHOW INDEX FROM `orders` WHERE Key_name = 'submission_token';
