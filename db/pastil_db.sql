SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

CREATE DATABASE IF NOT EXISTS `pastil_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `pastil_db`;

DROP TABLE IF EXISTS `categories`;
CREATE TABLE IF NOT EXISTS `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `slug` varchar(50) NOT NULL,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `categories` (`id`, `name`, `slug`, `display_order`, `created_at`) VALUES
(1, 'Pastil', 'pastil', 1, '2026-11-18 04:51:38'),
(2, 'Bundles', 'bundles', 2, '2026-11-18 04:51:38'),
(3, 'Drinks', 'drinks', 3, '2026-11-18 04:51:38'),
(4, 'Add-ons', 'add-ons', 4, '2026-11-18 04:51:38');

DROP TABLE IF EXISTS `gallery`;
CREATE TABLE IF NOT EXISTS `gallery` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `src` varchar(500) NOT NULL,
  `title` varchar(150) NOT NULL DEFAULT '',
  `caption` varchar(255) NOT NULL DEFAULT '',
  `category` varchar(60) NOT NULL DEFAULT 'Food',
  `show_on_site` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `gallery` (`id`, `src`, `title`, `caption`, `category`, `show_on_site`, `created_at`) VALUES
(2, '../assets/images/gallery/photo_1796040112_b4078fe5.jpg', 'Pastil sa Daet 6 + 1 Forever Promo', '', 'Daily bundle', 1, '2026-11-30 12:01:52');

DROP TABLE IF EXISTS `messages`;
CREATE TABLE IF NOT EXISTS `messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sender_name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `subject` varchar(150) NOT NULL DEFAULT 'Inquiry',
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_resolved` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `orders`;
CREATE TABLE IF NOT EXISTS `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_number` varchar(20) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `customer_name` varchar(100) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `service_type` enum('take-out','dine-in') NOT NULL DEFAULT 'take-out',
  `pickup_time` varchar(50) NOT NULL DEFAULT 'As soon as possible',
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('new','awaiting_confirmation','confirmed','preparing','ready_for_pickup','completed','customer_cancelled','expired','no_show') NOT NULL DEFAULT 'awaiting_confirmation',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `order_items`;
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `item_name` varchar(100) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE IF NOT EXISTS `password_resets` (
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `token_hash` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


DROP TABLE IF EXISTS `products`;
CREATE TABLE IF NOT EXISTS `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `image` varchar(255) NOT NULL DEFAULT '',
  `is_best_seller` tinyint(1) NOT NULL DEFAULT 0,
  `is_daily_promo` tinyint(1) NOT NULL DEFAULT 0,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_favorite` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `products` (`id`, `category_id`, `name`, `description`, `price`, `image`, `is_best_seller`, `is_daily_promo`, `is_available`, `created_at`, `is_favorite`) VALUES
(1, 1, 'Regular Pastil', '1 rice and chicken pastil.', 29.00, '../assets/images/products/prod_1795437563_ce888ae8.jpg', 0, 0, 1, '2026-11-23 12:39:23', 1),
(2, 2, 'Pastil Duo', '2 rice and chicken pastil.', 55.00, '../assets/images/products/prod_1795437748_f6bc38d5.jpg', 0, 0, 1, '2026-11-23 12:42:28', 1),
(6, 2, 'Pastil with Egg', '1 rice, chicken pastil and egg.', 39.00, '../assets/images/products/prod_1795841178_2f7d10f8.jpg', 1, 0, 1, '2026-11-28 04:46:18', 1),
(7, 1, 'Pastil Overload', '1 rice and chicken pastil with salted egg, cucumber salsa, scrambled egg and fried talong.', 69.00, '../assets/images/products/prod_1796038572_9a42dfec.jpg', 0, 0, 1, '2026-11-30 11:33:38', 0),
(8, 4, 'Rice', 'Extra rice.', 10.00, '', 0, 0, 1, '2026-11-30 11:33:38', 0),
(9, 4, 'Egg', 'Extra egg.', 15.00, '../assets/images/products/prod_1796038662_5861b82d.jpg', 0, 0, 1, '2026-11-30 11:33:38', 0),
(10, 4, 'Fried Talong (10 pcs)', '10 pieces of fried talong.', 15.00, '', 0, 0, 1, '2026-11-30 11:33:38', 0),
(11, 4, 'Scrambled Egg', 'Extra scrambled egg.', 15.00, '', 0, 0, 1, '2026-11-30 11:33:38', 0),
(12, 4, 'Salted Egg (half)', 'Half of a salted egg.', 15.00, '', 0, 0, 1, '2026-11-30 11:33:38', 0),
(13, 4, 'Cucumber Salsa', 'Extra cucumber salsa.', 15.00, '', 0, 0, 1, '2026-11-30 11:33:38', 0),
(15, 2, 'Pastil sa Daet 6+1 forever promo', 'Buy 6 of any Variety and Get 1 for FREE', 200.00, '../assets/images/products/prod_1796040739_030fd654.jpg', 0, 1, 1, '2026-11-30 12:12:19', 0);

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `full_name` varchar(100) NOT NULL DEFAULT '',
  `email` varchar(255) DEFAULT NULL,
  `phone_number` varchar(20) NOT NULL DEFAULT '',
  `password` varchar(255) NOT NULL,
  `role` enum('customer','admin') NOT NULL DEFAULT 'customer',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `visits`;
CREATE TABLE IF NOT EXISTS `visits` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `visitor_id` varchar(64) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `device` varchar(20) NOT NULL DEFAULT 'Computer',
  `pages` varchar(255) NOT NULL DEFAULT '',
  `visited_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `visited_at` (`visited_at`),
  KEY `visitor_id` (`visitor_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL;

ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
