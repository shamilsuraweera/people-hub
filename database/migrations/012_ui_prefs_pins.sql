-- Per-user appearance (same whitelisted query string as the ph_prefs cookie) and pinned sidebar items.
ALTER TABLE users ADD COLUMN ui_prefs VARCHAR(400) NULL AFTER notify_email;

CREATE TABLE user_pins (
  user_id INT UNSIGNED NOT NULL,
  href VARCHAR(80) NOT NULL,
  position TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, href),
  CONSTRAINT fk_pin_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
