-- 007: one-off setup steps that have finished (e.g. loading the starter photos), so installers don't repeat them.
CREATE TABLE IF NOT EXISTS setup_steps (
    step          VARCHAR(64) NOT NULL,
    completed_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (step)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
