-- Add user_id to bookings and index for per-user cart
-- Run this after creating users and user_tokens tables

ALTER TABLE `bookings`
  ADD COLUMN `user_id` INT UNSIGNED NULL AFTER `id`,
  ADD KEY `idx_bookings_user` (`user_id`),
  ADD CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- Optional: enforce per-user uniqueness for slots when event_type is provided
-- Note: MySQL UNIQUE with NULLs allows duplicates when event_type is NULL
-- Uncomment if you want to enforce uniqueness where event_type is NOT NULL
-- CREATE UNIQUE INDEX `uniq_user_slot_with_type`
--   ON `bookings` (`user_id`, `service_name`, `event_type`, `date`, `time`);