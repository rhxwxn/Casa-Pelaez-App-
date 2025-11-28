-- Create the new bookings table aligned with your uppercase-only flow
-- Run this in your MySQL client (e.g., phpMyAdmin) after dropping the old table

CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_name` VARCHAR(255) NOT NULL,
  `event_type` VARCHAR(100) NULL,
  `date` DATE NOT NULL,
  `time` VARCHAR(40) NOT NULL,
  `status` ENUM('PENDING','ACCEPTED','OVER THE COUNTER PAYMENT','PENDING PAYMENT','PARTIALLY PAID','FULLY PAID') NOT NULL DEFAULT 'PENDING',
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `proof_file` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `paid_at` DATETIME NULL,
  `payment_confirmed_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bookings_service_date_time` (`service_name`, `date`, `time`),
  KEY `idx_bookings_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;