<?php

class Application_Model_TuyaDevice
{
    const CACHE_TTL = 60;

    private $db;

    public function __construct()
    {
        $this->db = Zend_Registry::get("db");
    }

    public function getByUserId($userId)
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM tuya_devices
             WHERE user_id = :user_id
             ORDER BY COALESCE(NULLIF(custom_name, ''), name) ASC, id ASC"
        );
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getVisibleByUserId($userId)
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM tuya_devices
             WHERE user_id = :user_id AND is_visible = 1
             ORDER BY COALESCE(NULLIF(custom_name, ''), name) ASC, id ASC"
        );
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function syncDevices($userId, array $devices)
    {
        $now = date("Y-m-d H:i:s");
        $deviceIds = [];

        $upsert = $this->db->prepare(
            "INSERT INTO tuya_devices
                (user_id, device_id, name, category, product_id, product_name, online, status_json, specifications_json, synced_at)
             VALUES
                (:user_id, :device_id, :name, :category, :product_id, :product_name, :online, :status_json, :specifications_json, :synced_at)
             ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                category = VALUES(category),
                product_id = VALUES(product_id),
                product_name = VALUES(product_name),
                online = VALUES(online),
                status_json = VALUES(status_json),
                specifications_json = VALUES(specifications_json),
                synced_at = VALUES(synced_at)"
        );

        $this->db->beginTransaction();

        try {
            foreach ($devices as $device) {
                if (!is_array($device) || empty($device['id'])) {
                    continue;
                }

                $deviceId = trim((string) $device['id']);

                if ($deviceId === '') {
                    continue;
                }

                $deviceIds[] = $deviceId;

                $customName = isset($device['customName']) ? trim((string) $device['customName']) : '';
                $name = $customName !== ''
                    ? $customName
                    : (isset($device['name']) ? trim((string) $device['name']) : '');

                $online = true;
                if (array_key_exists('online', $device)) {
                    $rawOnline = $device['online'];
                    $online = $rawOnline === true
                        || $rawOnline === 1
                        || $rawOnline === '1'
                        || $rawOnline === 'true';
                }

                $statusJson = $this->encodeJson(
                    isset($device['status']) && is_array($device['status']) ? $device['status'] : []
                );
                $specifications = isset($device['specifications']) && is_array($device['specifications'])
                    ? $device['specifications']
                    : null;
                $specificationsJson = $specifications !== null ? $this->encodeJson($specifications) : null;

                $upsert->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
                $upsert->bindValue(":device_id", $deviceId);
                $upsert->bindValue(":name", $this->truncate($name, 255));
                $this->bindNullable($upsert, ":category", $this->nullableString($device, 'category'));
                $this->bindNullable($upsert, ":product_id", $this->nullableString($device, 'productId'));
                $this->bindNullable($upsert, ":product_name", $this->nullableString($device, 'productName'));
                $upsert->bindValue(":online", $online ? 1 : 0, PDO::PARAM_INT);
                $this->bindNullable($upsert, ":status_json", $statusJson);
                $this->bindNullable($upsert, ":specifications_json", $specificationsJson);
                $upsert->bindValue(":synced_at", $now);
                $upsert->execute();
            }

            if (empty($deviceIds)) {
                $deleteAll = $this->db->prepare("DELETE FROM tuya_devices WHERE user_id = :user_id");
                $deleteAll->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
                $deleteAll->execute();
            } else {
                $placeholders = implode(",", array_fill(0, count($deviceIds), "?"));
                $deleteStale = $this->db->prepare(
                    "DELETE FROM tuya_devices
                     WHERE user_id = ? AND device_id NOT IN (" . $placeholders . ")"
                );
                $deleteStale->execute(array_merge([(int) $userId], $deviceIds));
            }

            $this->db->commit();
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function updateDeviceStatus($userId, $deviceId, array $status)
    {
        $statusJson = $this->encodeJson(array_values($status));

        if ($statusJson === null) {
            return;
        }

        $stmt = $this->db->prepare(
            "UPDATE tuya_devices
             SET status_json = :status_json, synced_at = :synced_at
             WHERE user_id = :user_id AND device_id = :device_id"
        );
        $stmt->bindValue(":status_json", $statusJson);
        $stmt->bindValue(":synced_at", date("Y-m-d H:i:s"));
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->bindValue(":device_id", (string) $deviceId);
        $stmt->execute();
    }

    public function updatePreferences($userId, array $customNames, array $visible)
    {
        $rows = $this->getByUserId($userId);

        $update = $this->db->prepare(
            "UPDATE tuya_devices
             SET custom_name = :custom_name, is_visible = :is_visible
             WHERE user_id = :user_id AND device_id = :device_id"
        );

        $this->db->beginTransaction();

        try {
            foreach ($rows as $row) {
                $deviceId = (string) $row['device_id'];
                $rawName = isset($customNames[$deviceId]) ? trim((string) $customNames[$deviceId]) : '';
                $customName = $rawName !== '' ? $this->truncate($rawName, 255) : null;
                $isVisible = !empty($visible[$deviceId]) ? 1 : 0;

                $this->bindNullable($update, ":custom_name", $customName);
                $update->bindValue(":is_visible", $isVisible, PDO::PARAM_INT);
                $update->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
                $update->bindValue(":device_id", $deviceId);
                $update->execute();
            }

            $this->db->commit();
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function clearByUserId($userId)
    {
        $stmt = $this->db->prepare("DELETE FROM tuya_devices WHERE user_id = :user_id");
        $stmt->bindValue(":user_id", (int) $userId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function formatForDashboard(array $row)
    {
        $status = $this->decodeJson(isset($row['status_json']) ? $row['status_json'] : null, []);
        if (!is_array($status)) {
            $status = [];
        }

        $specifications = $this->decodeJson(
            isset($row['specifications_json']) ? $row['specifications_json'] : null,
            null
        );
        if (!is_array($specifications)) {
            $specifications = null;
        }

        $customName = isset($row['custom_name']) ? trim((string) $row['custom_name']) : '';
        $originalName = isset($row['name']) ? trim((string) $row['name']) : '';
        if ($originalName === '') {
            $originalName = (string) $row['device_id'];
        }

        return [
            "id" => (string) $row['device_id'],
            "name" => $customName !== '' ? $customName : $originalName,
            "custom_name" => $customName !== '' ? $customName : null,
            "original_name" => $originalName,
            "category" => $this->nullableValue($row, "category"),
            "product_id" => $this->nullableValue($row, "product_id"),
            "product_name" => $this->nullableValue($row, "product_name"),
            "online" => (int) $row['online'] === 1,
            "status" => array_values($status),
            "specifications" => $specifications,
            "synced_at" => isset($row['synced_at']) ? $row['synced_at'] : null,
        ];
    }

    private function encodeJson($value)
    {
        $encoded = json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return $encoded === false ? null : $encoded;
    }

    private function decodeJson($value, $default)
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $decoded = json_decode((string) $value, true);

        return $decoded === null && $value !== 'null' ? $default : $decoded;
    }

    private function nullableString(array $source, $key)
    {
        if (!isset($source[$key])) {
            return null;
        }

        $value = trim((string) $source[$key]);

        return $value !== '' ? $value : null;
    }

    private function nullableValue(array $source, $key)
    {
        if (!isset($source[$key])) {
            return null;
        }

        $value = trim((string) $source[$key]);

        return $value !== '' ? $value : null;
    }

    private function bindNullable($stmt, $parameter, $value)
    {
        if ($value === null) {
            $stmt->bindValue($parameter, null, PDO::PARAM_NULL);
            return;
        }

        $stmt->bindValue($parameter, $value);
    }

    private function truncate($value, $length)
    {
        if (function_exists("mb_substr")) {
            return mb_substr($value, 0, $length, "UTF-8");
        }

        return substr($value, 0, $length);
    }
}
