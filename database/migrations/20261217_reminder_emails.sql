CREATE TABLE IF NOT EXISTS reminder_emails (
  dedupe_key VARCHAR(190) PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  due_date DATE NOT NULL,
  status ENUM('pending','sending','sent','error','skipped','unconfirmed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  retry_at DATETIME NULL,
  sent_at DATETIME NULL,
  KEY idx_reminder_email_expiry (due_date, status),
  CONSTRAINT fk_reminder_email_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
