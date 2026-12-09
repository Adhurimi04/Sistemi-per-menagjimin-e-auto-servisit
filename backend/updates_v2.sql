/* Auto Pro v2 migration. Safe to run again on MariaDB 10.4+. */

CREATE TABLE IF NOT EXISTS email_verifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_email_verifications_user (user_id),
  KEY idx_email_verifications_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_reset_token_hash (token_hash),
  KEY idx_password_reset_user (user_id),
  KEY idx_password_reset_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS promotions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  service_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  discount_percent DECIMAL(5,2) NULL,
  offer_price DECIMAL(10,2) NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_promotions_service_active (service_id, active),
  KEY idx_promotions_dates (starts_at, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chatbot_usage (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  ip_hash CHAR(64) NULL,
  session_key CHAR(64) NULL,
  window_start DATETIME NOT NULL,
  request_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_chatbot_usage_user (user_id),
  UNIQUE KEY uq_chatbot_usage_guest (ip_hash, session_key),
  KEY idx_chatbot_usage_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_tasks (
  id INT(11) NOT NULL AUTO_INCREMENT,
  vehicle_id INT(11) NOT NULL,
  vehicle_plate VARCHAR(30) NULL,
  vehicle_description VARCHAR(160) NOT NULL DEFAULT '',
  customer_user_id BIGINT(20) UNSIGNED NULL,
  booking_id BIGINT(20) UNSIGNED NULL,
  assigned_to INT(11) NULL,
  title VARCHAR(255) NOT NULL,
  status ENUM('TODO', 'IN_PROGRESS', 'DONE') NULL DEFAULT 'TODO',
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_tasks_booking (booking_id),
  KEY idx_service_tasks_customer (customer_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_catalog (
  id INT(11) NOT NULL AUTO_INCREMENT,
  service_name VARCHAR(150) NOT NULL,
  default_price DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_catalog_name (service_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO service_catalog (service_name, default_price) VALUES
  ('Ndërrimi i 4 gomave + Balancimi', 20.00),
  ('Vetëm Balancimi i gomave (4 copë)', 10.00),
  ('Ndërrim vaji dhe filtra (Punë dore + Vaj)', 55.00),
  ('Ndërrim diskave dhe pllakave të frenave', 85.00),
  ('Diagnostikë kompjuterike (OBD2)', 15.00),
  ('Regjistrim/Gjeometri e rrotave (Optika)', 25.00),
  ('Mbushje e klimës (Freon R134a)', 30.00);

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_verified TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active,
  ADD COLUMN IF NOT EXISTS verification_code_hash VARCHAR(255) NULL AFTER is_verified,
  ADD COLUMN IF NOT EXISTS verification_expires_at DATETIME NULL AFTER verification_code_hash,
  ADD COLUMN IF NOT EXISTS verified_at DATETIME NULL AFTER verification_expires_at;

ALTER TABLE services
  ADD COLUMN IF NOT EXISTS price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER description,
  ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at;

ALTER TABLE bookings
  ADD COLUMN IF NOT EXISTS quoted_price DECIMAL(10,2) NULL DEFAULT NULL AFTER service_id,
  ADD COLUMN IF NOT EXISTS mechanic_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS mechanic_notes TEXT NULL,
  ADD COLUMN IF NOT EXISTS replaced_parts TEXT NULL,
  ADD COLUMN IF NOT EXISTS final_cost DECIMAL(10,2) NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS idx_bookings_mechanic (mechanic_id);

ALTER TABLE service_tasks
  ADD COLUMN IF NOT EXISTS mechanic_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS mechanic_notes TEXT NULL,
  ADD COLUMN IF NOT EXISTS replaced_parts TEXT NULL,
  ADD COLUMN IF NOT EXISTS final_cost DECIMAL(10,2) NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS idx_service_tasks_mechanic (mechanic_id);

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

