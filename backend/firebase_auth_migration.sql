-- Apply once to an existing Auto Pro database before enabling Firebase login.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_verified TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active,
  ADD COLUMN IF NOT EXISTS verified_at DATETIME NULL AFTER is_verified,
  ADD COLUMN IF NOT EXISTS firebase_uid VARCHAR(128) NULL AFTER verified_at,
  ADD UNIQUE INDEX IF NOT EXISTS uq_users_firebase_uid (firebase_uid);
