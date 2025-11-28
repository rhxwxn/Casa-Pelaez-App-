-- Migration: Auto-infer booking_category (EVENT | ROOM | PHOTOSHOOT) via MySQL triggers
-- This assumes `bookings.booking_category` ENUM('EVENT','ROOM','PHOTOSHOOT') already exists.

-- Safe drop existing triggers if they exist
DROP TRIGGER IF EXISTS `bookings_category_bi`;
DROP TRIGGER IF EXISTS `bookings_category_bu`;

DELIMITER $$

-- BEFORE INSERT: infer category when missing
CREATE TRIGGER `bookings_category_bi`
BEFORE INSERT ON `bookings`
FOR EACH ROW
BEGIN
  IF NEW.booking_category IS NULL OR NEW.booking_category = '' THEN
    SET NEW.booking_category = (
      CASE
        WHEN UPPER(IFNULL(NEW.service_name,'')) LIKE '%PHOTO%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%PHOTOGRAPH%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%SHOOT%'
          OR UPPER(IFNULL(NEW.event_type,'')) LIKE '%PHOTO%'
          OR UPPER(IFNULL(NEW.event_type,'')) LIKE '%SHOOT%'
        THEN 'PHOTOSHOOT'

        WHEN UPPER(IFNULL(NEW.service_name,'')) LIKE '%ROOM%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%SUITE%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%ACCOMMODATION%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%DELUXE%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%SUPERIOR%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%STANDARD%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%FAMILY%'
          OR UPPER(IFNULL(NEW.event_type,'')) LIKE '%ROOM%'
        THEN 'ROOM'

        ELSE 'EVENT'
      END
    );
  END IF;
END $$

-- BEFORE UPDATE: infer category when still missing
CREATE TRIGGER `bookings_category_bu`
BEFORE UPDATE ON `bookings`
FOR EACH ROW
BEGIN
  IF NEW.booking_category IS NULL OR NEW.booking_category = '' THEN
    SET NEW.booking_category = (
      CASE
        WHEN UPPER(IFNULL(NEW.service_name,'')) LIKE '%PHOTO%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%PHOTOGRAPH%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%SHOOT%'
          OR UPPER(IFNULL(NEW.event_type,'')) LIKE '%PHOTO%'
          OR UPPER(IFNULL(NEW.event_type,'')) LIKE '%SHOOT%'
        THEN 'PHOTOSHOOT'

        WHEN UPPER(IFNULL(NEW.service_name,'')) LIKE '%ROOM%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%SUITE%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%ACCOMMODATION%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%DELUXE%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%SUPERIOR%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%STANDARD%'
          OR UPPER(IFNULL(NEW.service_name,'')) LIKE '%FAMILY%'
          OR UPPER(IFNULL(NEW.event_type,'')) LIKE '%ROOM%'
        THEN 'ROOM'

        ELSE 'EVENT'
      END
    );
  END IF;
END $$

DELIMITER ;

-- Notes:
-- 1) Triggers only set category when NULL/empty; explicit values from app remain unchanged.
-- 2) Adjust keywords to match your catalog naming if needed.
-- 3) Requires appropriate privileges to create triggers.