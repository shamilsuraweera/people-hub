-- Server-side register of signed-in browser sessions. Only a SHA-256 of the session id is stored, so a database leak
-- cannot be replayed as a cookie. Deleting a row signs that browser out on its next request.
CREATE TABLE user_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  sid_hash CHAR(64) NOT NULL,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  last_seen_at DATETIME NOT NULL,
  UNIQUE KEY uq_sid (sid_hash),
  KEY idx_user (user_id),
  CONSTRAINT fk_usess_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
