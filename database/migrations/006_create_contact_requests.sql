-- 006: messages from the website contact form (pop-up and /contact page).
-- Enrolments and band bookings stay in `inquiries`.
CREATE TABLE IF NOT EXISTS contact_requests (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    status         ENUM('new','read','replied','archived') NOT NULL DEFAULT 'new',
    name           VARCHAR(150)  NOT NULL,
    email          VARCHAR(191)  NOT NULL,
    phone          VARCHAR(40)   NULL,
    topic          VARCHAR(100)  NOT NULL,
    message        TEXT          NOT NULL,
    admin_note     TEXT          NULL,       -- private note, admins only
    ip_hash        CHAR(64)      NULL,       -- keyed SHA-256 of the IP, for rate limiting only
    alert_sent_at  DATETIME      NULL,       -- email alert to the centre
    alert_error    VARCHAR(255)  NULL,
    ack_sent_at    DATETIME      NULL,       -- acknowledgement email to the sender (next phase)
    replied_at     DATETIME      NULL,
    created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_contact_status_created (status, created_at),
    KEY idx_contact_ip_created (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
