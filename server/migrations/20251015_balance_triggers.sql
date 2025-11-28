-- Migration: Auto-update `balance` based on `status` changes via MySQL triggers
-- Applies to table `bookings` with columns:
--   status ENUM('PENDING','ACCEPTED','OVER THE COUNTER PAYMENT','PENDING PAYMENT','PARTIALLY PAID','FULLY PAID')
--   price DECIMAL(10,2)
--   balance DECIMAL(10,2)

-- Safe drop existing triggers if they exist
DROP TRIGGER IF EXISTS `bookings_balance_bi`;
DROP TRIGGER IF EXISTS `bookings_balance_bu`;

DELIMITER $$

-- BEFORE INSERT: initialize balance based on initial status
CREATE TRIGGER `bookings_balance_bi`
BEFORE INSERT ON `bookings`
FOR EACH ROW
BEGIN
  -- Ensure price is not NULL for calculations
  IF NEW.price IS NULL THEN
    SET NEW.price = 0.00;
  END IF;

  -- Apply balance rules by status
  IF NEW.status = 'FULLY PAID' THEN
    SET NEW.balance = 0.00;
  ELSEIF NEW.status = 'PARTIALLY PAID' THEN
    SET NEW.balance = ROUND(NEW.price * 0.5, 2);
  ELSE
    -- For PENDING, ACCEPTED, PENDING PAYMENT, OVER THE COUNTER PAYMENT
    -- Default balance to full price unless explicitly provided
    SET NEW.balance = IFNULL(NEW.balance, NEW.price);
  END IF;
END $$

-- BEFORE UPDATE: enforce balance when status or price changes
CREATE TRIGGER `bookings_balance_bu`
BEFORE UPDATE ON `bookings`
FOR EACH ROW
BEGIN
  -- Ensure price is not NULL for calculations
  IF NEW.price IS NULL THEN
    SET NEW.price = 0.00;
  END IF;

  -- Apply balance rules by status
  IF NEW.status = 'FULLY PAID' THEN
    SET NEW.balance = 0.00;
  ELSEIF NEW.status = 'PARTIALLY PAID' THEN
    SET NEW.balance = ROUND(NEW.price * 0.5, 2);
  ELSE
    -- For PENDING, ACCEPTED, PENDING PAYMENT, OVER THE COUNTER PAYMENT
    -- Keep any explicitly set balance; otherwise default to full price
    SET NEW.balance = IFNULL(NEW.balance, NEW.price);
  END IF;
END $$

DELIMITER ;

-- Notes:
-- 1) Triggers ensure consistent balance updates regardless of which updater code path runs.
-- 2) If you later add statuses (e.g., CANCELLED), extend the ENUM and, if desired, set rules here.
-- 3) Requires appropriate privileges to create triggers.