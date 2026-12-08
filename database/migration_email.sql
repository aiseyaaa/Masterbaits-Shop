-- Run ONCE on an existing database to add email verification + password reset codes.

ALTER TABLE customers ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash;
-- Accounts that already exist keep working without having to verify.
UPDATE customers SET email_verified = 1;

CREATE TABLE IF NOT EXISTS email_codes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(190) NOT NULL,
  purpose      ENUM('verify','reset') NOT NULL,
  account_type ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  code_hash    CHAR(64) NOT NULL,
  attempts     TINYINT NOT NULL DEFAULT 0,
  expires_at   DATETIME NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_purpose (email, purpose)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
