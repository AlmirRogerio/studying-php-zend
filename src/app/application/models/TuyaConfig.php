<?php

class Application_Model_TuyaConfig
{
    private $db;

    public function __construct()
    {
        $this->db = Zend_Registry::get("db");
    }

    public function getByUserId($userId)
    {
        $stmt = $this->db->prepare("SELECT * FROM tuya_settings WHERE user_id = :user_id LIMIT 1");
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: false;
    }

    public function save($userId, $accessId, $accessSecret)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO tuya_settings (user_id, access_id, access_secret)
             VALUES (:user_id, :access_id, :access_secret)
             ON DUPLICATE KEY UPDATE
                access_id = VALUES(access_id),
                access_secret = VALUES(access_secret),
                access_token = NULL,
                token_expires_at = NULL,
                devices_synced_at = NULL"
        );
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->bindParam(":access_id", $accessId);
        $stmt->bindParam(":access_secret", $accessSecret);
        $stmt->execute();
    }

    public function updateToken($userId, $token, $expiresAt)
    {
        $stmt = $this->db->prepare(
            "UPDATE tuya_settings
             SET access_token = :token, token_expires_at = :expires_at
             WHERE user_id = :user_id"
        );
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->bindValue(":token", $token);
        $stmt->bindValue(":expires_at", (int) $expiresAt, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function clearToken($userId)
    {
        $stmt = $this->db->prepare(
            "UPDATE tuya_settings
             SET access_token = NULL, token_expires_at = NULL
             WHERE user_id = :user_id"
        );
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function markDevicesSynced($userId, $timestamp = null)
    {
        $stmt = $this->db->prepare(
            "UPDATE tuya_settings
             SET devices_synced_at = :synced_at
             WHERE user_id = :user_id"
        );
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->bindValue(":synced_at", $timestamp !== null ? $timestamp : date("Y-m-d H:i:s"));
        $stmt->execute();
    }
}
