-- Phase 3 notifications. Additive only.
-- dedupe_key stops a repeated daily job or a retried publish from inserting
-- the same notice twice. NULL keys stay allowed, so one-off notices (a comment,
-- an approval) can still be inserted more than once. MySQL treats NULL as
-- distinct in a unique index.
-- Push mute is per category. A missing row means push is on. The in-app row
-- is still stored when push is muted.

ALTER TABLE app_notifications
    ADD COLUMN dedupe_key VARCHAR(191) NULL AFTER type,
    ADD UNIQUE KEY app_notifications_user_dedupe (user_id, dedupe_key);

CREATE TABLE app_notification_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    category VARCHAR(40) NOT NULL,
    push_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (user_id, category),
    CONSTRAINT app_notification_preferences_user_foreign FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
