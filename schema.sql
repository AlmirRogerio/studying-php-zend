
CREATE DATABASE IF NOT EXISTS home
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE home;

CREATE TABLE IF NOT EXISTS user (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    token VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tuya_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    access_id VARCHAR(128) NOT NULL,
    access_secret VARCHAR(255) NOT NULL,
    access_token VARCHAR(512) DEFAULT NULL,
    token_expires_at INT UNSIGNED DEFAULT NULL,
    devices_synced_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tuya_settings_user (user_id),
    CONSTRAINT fk_tuya_settings_user
        FOREIGN KEY (user_id) REFERENCES user (id)
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tuya_devices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    device_id VARCHAR(128) NOT NULL,
    name VARCHAR(255) NOT NULL DEFAULT '',
    custom_name VARCHAR(255) DEFAULT NULL,
    category VARCHAR(64) DEFAULT NULL,
    product_id VARCHAR(128) DEFAULT NULL,
    product_name VARCHAR(255) DEFAULT NULL,
    online TINYINT(1) NOT NULL DEFAULT 0,
    status_json LONGTEXT DEFAULT NULL,
    specifications_json LONGTEXT DEFAULT NULL,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    synced_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tuya_devices_user_device (user_id, device_id),
    KEY idx_tuya_devices_user_visible (user_id, is_visible),
    CONSTRAINT fk_tuya_devices_user
        FOREIGN KEY (user_id) REFERENCES user (id)
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
