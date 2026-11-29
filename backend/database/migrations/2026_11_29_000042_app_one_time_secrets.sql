-- Encrypted one-time passwords for Yorilife Team logins (show only while must_change_password is set).
-- The key lives in gitignored storage (backend/storage/app-otp.key), not in .env.

CREATE TABLE app_one_time_secrets (
    user_id BIGINT UNSIGNED NOT NULL,
    ciphertext TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT app_one_time_secrets_user_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
