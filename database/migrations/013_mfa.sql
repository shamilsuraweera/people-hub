-- TOTP multi-factor authentication. The secret is stored encrypted (libsodium secretbox keyed by APP_KEY), never in clear.
-- mfa_last_step blocks replay of an already-used code; recovery codes are stored as SHA-256 hashes and work once.
ALTER TABLE users
  ADD COLUMN mfa_secret VARCHAR(255) NULL AFTER ui_prefs,
  ADD COLUMN mfa_enabled_at DATETIME NULL AFTER mfa_secret,
  ADD COLUMN mfa_last_step BIGINT UNSIGNED NULL AFTER mfa_enabled_at;

CREATE TABLE mfa_recovery_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recovery (user_id, code_hash),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
