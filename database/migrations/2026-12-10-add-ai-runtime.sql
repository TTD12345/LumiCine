-- Runtime status and Gemini settings metadata for the AI assistant.

CREATE TABLE IF NOT EXISTS lumicine_ai_system_settings (
    setting_key VARCHAR(100) NOT NULL,
    setting_value VARCHAR(255) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO lumicine_ai_system_settings (setting_key, setting_value)
VALUES
    ('gemini_status', 'NOT_CHECKED'),
    ('gemini_model', 'gemini-3.5-flash-lite'),
    ('analytics_status', 'NOT_CHECKED')
ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key);
