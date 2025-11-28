-- Migration: Backfill existing bookings with inferred booking_category
-- This script updates rows where booking_category is NULL or empty.

UPDATE `bookings`
SET `booking_category` = (
  CASE
    WHEN UPPER(IFNULL(`service_name`,'')) LIKE '%PHOTO%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%PHOTOGRAPH%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%SHOOT%'
      OR UPPER(IFNULL(`event_type`,'')) LIKE '%PHOTO%'
      OR UPPER(IFNULL(`event_type`,'')) LIKE '%SHOOT%'
    THEN 'PHOTOSHOOT'

    WHEN UPPER(IFNULL(`service_name`,'')) LIKE '%ROOM%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%SUITE%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%ACCOMMODATION%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%DELUXE%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%SUPERIOR%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%STANDARD%'
      OR UPPER(IFNULL(`service_name`,'')) LIKE '%FAMILY%'
      OR UPPER(IFNULL(`event_type`,'')) LIKE '%ROOM%'
    THEN 'ROOM'

    ELSE 'EVENT'
  END
)
WHERE (`booking_category` IS NULL OR `booking_category` = '');