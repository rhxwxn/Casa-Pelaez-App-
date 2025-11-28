-- Casa Pelaez DB Migration: Update status flow and payment support
-- Target DB: u987478351_casadb

USE `u987478351_casadb`;

-- 1) Normalize legacy statuses to new canonical values BEFORE enum change
UPDATE `bookings` SET `status` = 'fully_paid'  WHERE `status` = 'paid';
UPDATE `bookings` SET `status` = 'partially_paid' WHERE `status` = 'confirm_payment';

-- 2) Expand statuses and set default to 'pending'
ALTER TABLE `bookings`
  MODIFY COLUMN `status` ENUM(
    'pending',
    'accepted',
    'confirmed',
    'cancelled',
    'over_the_counter_payment',
    'pending_payment',
    'partially_paid',
    'fully_paid'
  ) NOT NULL DEFAULT 'pending';

-- 3) Add updated_at column used by app endpoints
ALTER TABLE `bookings`
  ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;

-- 4) Create payment_proofs table used by upload_proof.php
CREATE TABLE IF NOT EXISTS `payment_proofs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT NOT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_payment_proofs_booking` (`booking_id`),
  CONSTRAINT `fk_payment_proofs_booking` FOREIGN KEY (`booking_id`)
    REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5) Helpful composite index for frequent lookups
-- If this index already exists you may ignore duplicate errors.
CREATE INDEX `idx_booking_lookup` ON `bookings` (`service_name`, `event_type`, `date`, `time`);

-- 6) Optional: DB-level enforcement of price adjustments based on status
--    The app already applies these rules; the trigger adds defense-in-depth.
DELIMITER //
CREATE TRIGGER `trg_bookings_price_on_status`
BEFORE UPDATE ON `bookings`
FOR EACH ROW
BEGIN
  -- When downpayment is confirmed
  IF NEW.status = 'partially_paid' AND (OLD.status <> 'partially_paid') THEN
    SET NEW.price = ROUND(NEW.price * 0.5, 2);
    SET NEW.payment_confirmed_at = IFNULL(NEW.payment_confirmed_at, NOW());
  END IF;

  -- When fully paid
  IF NEW.status = 'fully_paid' AND (OLD.status <> 'fully_paid') THEN
    SET NEW.price = 0.00;
    SET NEW.paid_at = IFNULL(NEW.paid_at, NOW());
  END IF;
END//
DELIMITER ;