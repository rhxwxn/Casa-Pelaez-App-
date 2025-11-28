-- Add booking_category to classify bookings as EVENT, ROOM, or PHOTOSHOOT
-- Run this after previous bookings migrations are applied

ALTER TABLE `bookings`
  ADD COLUMN `booking_category` ENUM('EVENT','ROOM','PHOTOSHOOT') NULL AFTER `event_type`,
  ADD KEY `idx_bookings_category` (`booking_category`);

-- Optional: if you want to enforce uniqueness per slot including category
-- CREATE UNIQUE INDEX `uniq_slot_with_category`
--   ON `bookings` (`service_name`, `booking_category`, `date`, `time`);