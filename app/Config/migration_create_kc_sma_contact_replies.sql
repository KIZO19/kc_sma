CREATE TABLE IF NOT EXISTS kc_sma_contact_replies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    contact_message_id INT UNSIGNED NOT NULL,
    sender_user_id INT NOT NULL,
    sender_name VARCHAR(160) NOT NULL,
    sender_role VARCHAR(100) NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_kc_sma_contact_replies_message (contact_message_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
