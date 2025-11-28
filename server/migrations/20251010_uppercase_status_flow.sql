-- Migration: enforce uppercase-only booking statuses and add balance
-- This script rebuilds `bookings` with the new status set,
-- migrates existing data, and drops the old table.

START TRANSACTION;

-- Rename existing bookings to a backup table
DROP TABLE IF EXISTS `bookings_old`;
RENAME TABLE `bookings` TO `bookings_old`;

-- Recreate bookings with uppercase statuses and balance column
CREATE TABLE `bookings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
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
  KEY `idx_bookings_service_date_time` (`service_name`, `date`, `time`)
);

-- Migrate data from bookings_old to new bookings, normalizing status and computing balance
INSERT INTO `bookings` (`service_name`, `event_type`, `date`, `time`, `status`, `price`, `balance`, `proof_file`, `created_at`, `updated_at`)
SELECT
  COALESCE(`service_name`, `service`) AS `service_name`,
  COALESCE(`event_type`, `type`) AS `event_type`,
  `date`,
  `time`,
  CASE
    WHEN UPPER(`status`) = 'PENDING' THEN 'PENDING'
    WHEN UPPER(`status`) = 'ACCEPTED' THEN 'ACCEPTED'
    WHEN UPPER(`status`) IN ('OVER THE COUNTER PAYMENT','OVER_THE_COUNTER_PAYMENT') THEN 'OVER THE COUNTER PAYMENT'
    WHEN UPPER(`status`) IN ('PENDING PAYMENT','PENDING_PAYMENT','CONFIRM_PAYMENT') THEN 'PENDING PAYMENT'
    WHEN UPPER(`status`) IN ('PARTIALLY PAID','PARTIALLY_PAID') THEN 'PARTIALLY PAID'
    WHEN UPPER(`status`) IN ('FULLY PAID','FULLY_PAID','PAID') THEN 'FULLY PAID'
    ELSE 'PENDING'
  END AS `status`,
  COALESCE(`price`, 0.00) AS `price`,
  CASE
    WHEN UPPER(`status`) IN ('FULLY PAID','FULLY_PAID','PAID') THEN 0.00
    WHEN UPPER(`status`) IN ('PARTIALLY PAID','PARTIALLY_PAID') THEN ROUND(COALESCE(`price`,0.00) * 0.5, 2)
    ELSE COALESCE(`price`, 0.00)
  END AS `balance`,
  `proof_file`,
  COALESCE(`created_at`, NOW()) AS `created_at`,
  `updated_at`
FROM `bookings_old`;

-- Create payment_proofs table for online uploads (if not already present)
CREATE TABLE IF NOT EXISTS `payment_proofs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT NOT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_payment_proofs_booking` (`booking_id`)
);

COMMIT;

-- Drop the old backup table as requested
DROP TABLE IF EXISTS `bookings_old`;