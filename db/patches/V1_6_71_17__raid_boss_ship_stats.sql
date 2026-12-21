-- Demonica speed (10 -> 3 turns per hour)
UPDATE ship_type SET speed = 3 WHERE ship_type_id = 666;
-- Slayer cargo holds (60 -> 100)
UPDATE ship_type_support_hardware SET max_amount = 100 WHERE ship_type_id = 100 AND hardware_type_id = 3;
