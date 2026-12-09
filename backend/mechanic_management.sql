-- Run once in phpMyAdmin against the existing Auto Pro database.
-- No database or application data is created by this migration.

ALTER TABLE bookings
  ADD COLUMN mechanic_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN mechanic_notes TEXT NULL,
  ADD COLUMN replaced_parts TEXT NULL,
  ADD COLUMN final_cost DECIMAL(10,2) NULL DEFAULT NULL,
  ADD KEY idx_bookings_mechanic (mechanic_id);

ALTER TABLE service_tasks
  ADD COLUMN mechanic_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN mechanic_notes TEXT NULL,
  ADD COLUMN replaced_parts TEXT NULL,
  ADD COLUMN final_cost DECIMAL(10,2) NULL DEFAULT NULL,
  ADD KEY idx_service_tasks_mechanic (mechanic_id);

UPDATE service_tasks t
JOIN users u ON u.id = t.assigned_to AND u.role = 'mechanic'
SET t.mechanic_id = u.id
WHERE t.mechanic_id IS NULL;

UPDATE service_tasks
SET final_cost = price
WHERE final_cost IS NULL AND price > 0;

UPDATE bookings b
JOIN service_tasks t ON t.booking_id = b.id
SET b.mechanic_id = t.mechanic_id,
    b.final_cost = COALESCE(b.final_cost, t.final_cost),
    b.status = CASE
      WHEN b.status = 'cancelled' THEN b.status
      WHEN t.status = 'IN_PROGRESS' THEN 'in_progress'
      WHEN t.status = 'DONE' THEN 'completed'
      ELSE b.status
    END
WHERE b.mechanic_id IS NULL OR b.final_cost IS NULL
   OR (b.status <> 'cancelled' AND t.status IN ('IN_PROGRESS', 'DONE'));
