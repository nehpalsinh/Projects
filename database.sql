CREATE DATABASE IF NOT EXISTS `test`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `test`;

CREATE TABLE IF NOT EXISTS `reservations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(254) NOT NULL,
    `phone` VARCHAR(10) NOT NULL,
    `members` INT UNSIGNED NOT NULL,
    `time` TIME NOT NULL,
    `type` VARCHAR(30) NOT NULL,
    `requests` VARCHAR(1000) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(100) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(150) NOT NULL DEFAULT '',
    `email` VARCHAR(254) NOT NULL DEFAULT '',
    `phone` VARCHAR(30) NOT NULL DEFAULT '',
    `address` VARCHAR(1000) NOT NULL DEFAULT '',
    `profile_photo` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `active_login` (
    `id` TINYINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `session_id` VARCHAR(128) NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_active_login_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `active_login` (`id`, `user_id`, `session_id`) VALUES (1, NULL, NULL);

CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(100) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE DATABASE IF NOT EXISTS `restaurant`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `restaurant`;

CREATE TABLE IF NOT EXISTS `menu_categories` (
    `id` VARCHAR(100) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `is_custom` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_menu_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `menu_items` (
    `id` VARCHAR(100) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `category_id` VARCHAR(100) NOT NULL,
    `image` LONGTEXT NULL,
    `is_available` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_menu_items_category` (`category_id`),
    KEY `idx_menu_items_available` (`is_available`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `menu_categories` (`id`, `name`, `is_custom`) VALUES
    ('pizza', 'Pizza', 0),
    ('pasta', 'Pasta', 0),
    ('burger', 'Burger & Sandwich', 0),
    ('thali', 'Thali', 0);

INSERT IGNORE INTO `menu_items` (`id`, `name`, `price`, `category_id`, `image`) VALUES
    ('veg-pizza', 'Veg-Pizza', 8.99, 'pizza', 'veg-pizza.jpg'),
    ('margharita', 'Margharita', 9.99, 'pizza', 'margharita-pizza.jpg'),
    ('italian-pizza', 'Italian Pizza', 10.99, 'pizza', 'italian-pizza.jpg'),
    ('meat-pizza', 'Meat Pizza', 11.99, 'pizza', 'meat-pizza.jpg'),
    ('Penne', 'Penne – Tube-shaped pasta', 7.50, 'pasta', 'P1.jpg'),
    ('Macaroni', 'Macaroni – Small curved tubes', 6.50, 'pasta', 'P2.jpg'),
    ('Fusilli', 'Fusilli – Spiral-shaped pasta', 7.00, 'pasta', 'P3.jpg'),
    ('Rigatoni', 'Rigatoni (Large tube pasta)', 8.00, 'pasta', 'P4.jpg'),
    ('Aloo Tikki Burger', 'Aloo Tikki Burger', 4.50, 'burger', 'B1.jpg'),
    ('Veg Burger', 'Veg Burger', 4.00, 'burger', 'B2.jpg'),
    ('Cheese Sandwich', 'Cheese Sandwich', 3.50, 'burger', 'S1.jpg'),
    ('Paneer Sandwich', 'Paneer Sandwich', 4.50, 'burger', 'S2.jpg'),
    ('Gujarati Thali', 'Gujarati Thali', 12.00, 'thali', 'T1.jpg'),
    ('Rajasthani Thali', 'Rajasthani Thali', 13.00, 'thali', 'T2.jpg'),
    ('South Indian Thali', 'South Indian Thali', 11.00, 'thali', 'T3.jpg'),
    ('Punjabi Thali', 'Punjabi Thali', 12.50, 'thali', 'T4.jpg');
