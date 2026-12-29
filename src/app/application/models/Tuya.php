<?php

class Application_Model_Tuya_Exception extends Exception
{
    private $tuyaCode;
    private $httpStatus;

    public function __construct($message, $tuyaCode = 0, $httpStatus = 0)
    {
        $this->tuyaCode = (int) $tuyaCode;
        $this->httpStatus = (int) $httpStatus;

        parent::__construct($message, (int) $tuyaCode);
    }

    public function getTuyaCode()
    {
        return $this->tuyaCode;
    }

    public function getHttpStatus()
    {
        return $this->httpStatus;
    }
}

class Application_Model_Tuya
{
    const API_BASE_URL = 'https://openapi.tuyaus.com';
    const TOKEN_REFRESH_MARGIN = 120;
    const REQUEST_TIMEOUT = 30;

    private $configModel;
    private $userId;
    private $config;

    public function __construct(Application_Model_TuyaConfig $configModel, $userId)
    {
        $this->configModel = $configModel;
        $this->userId = (int) $userId;

        $config = $configModel->getByUserId($this->userId);

        if (!$config) {
            throw new Application_Model_Tuya_Exception('Credenciais da Tuya não configuradas.');
        }

        $this->config = $config;
    }

    public function getAccessToken($forceRefresh = false)
    {
        $token = isset($this->config['access_token']) ? trim((string) $this->config['access_token']) : '';
        $expiresAt = isset($this->config['token_expires_at']) ? (int) $this->config['token_expires_at'] : 0;

        if (!$forceRefresh && $token !== '' && $expiresAt > time() + self::TOKEN_REFRESH_MARGIN) {
            return $token;
        }

        $result = $this->request('GET', '/v1.0/token', ['grant_type' => '1'], null, false);

        if (!is_array($result) || empty($result['access_token'])) {
            throw new Application_Model_Tuya_Exception('A Tuya não retornou um token de acesso válido.');
        }

        $newToken = (string) $result['access_token'];
        $expireTime = isset($result['expire_time']) ? (int) $result['expire_time'] : 7200;
        $newExpiresAt = time() + max(60, $expireTime - self::TOKEN_REFRESH_MARGIN);

        $this->config['access_token'] = $newToken;
        $this->config['token_expires_at'] = $newExpiresAt;

        $this->configModel->updateToken($this->userId, $newToken, $newExpiresAt);

        return $newToken;
    }

    public function getDevicesWithSpecifications()
    {
        $devices = $this->getDevices();

        foreach ($devices as &$device) {
            $status = [];

            try {
                $status = $this->getDeviceStatus($device['id']);
            } catch (Exception $e) {
                if (isset($device['status']) && is_array($device['status'])) {
                    $status = $device['status'];
                }
            }

            $device['status'] = is_array($status) ? $status : [];
            $device['specifications'] = $this->getDeviceSpecifications($device['id']);
        }
        unset($device);

        return $devices;
    }

    public function getDevices()
    {
        $all = [];
        $pageSize = 20;
        $lastId = null;

        // /v1.0/devices exige um filtro (schema, product_id ou device_ids).
        // /v2.0/cloud/thing/device lista todos os dispositivos vinculados ao projeto.
        for ($page = 0; $page < 20; $page++) {
            $query = ['page_size' => $pageSize];

            if ($lastId !== null && $lastId !== '') {
                $query['last_id'] = $lastId;
            }

            $result = $this->request('GET', '/v2.0/cloud/thing/device', $query, null, true);

            if (!is_array($result)) {
                break;
            }

            if (isset($result['list']) && is_array($result['list'])) {
                $devices = $result['list'];
            } elseif (isset($result['devices']) && is_array($result['devices'])) {
                $devices = $result['devices'];
            } elseif ($this->isList($result)) {
                $devices = $result;
            } else {
                $devices = [];
            }

            foreach ($devices as $device) {
                if (is_array($device) && !empty($device['id'])) {
                    $all[] = $this->normalizeDevice($device);
                }
            }

            if (count($devices) < $pageSize) {
                break;
            }

            $lastDevice = end($devices);
            $nextLastId = is_array($lastDevice) && !empty($lastDevice['id']) ? (string) $lastDevice['id'] : null;

            if ($nextLastId === null || $nextLastId === $lastId) {
                break;
            }

            $lastId = $nextLastId;
        }

        return $all;
    }

    public function getDeviceStatus($deviceId)
    {
        $result = $this->request(
            'GET',
            '/v1.0/devices/' . rawurlencode($deviceId) . '/status',
            [],
            null,
            true
        );

        return is_array($result) ? $result : [];
    }

    public function sendCommand($deviceId, $code, $value)
    {
        return $this->sendCommands($deviceId, [
            [
                'code' => (string) $code,
                'value' => $value,
            ],
        ]);
    }

    public function sendCommands($deviceId, array $commands)
    {
        return $this->request(
            'POST',
            '/v1.0/devices/' . rawurlencode($deviceId) . '/commands',
            [],
            ['commands' => $commands],
            true
        );
    }

    public function getDeviceSpecifications($deviceId)
    {
        $paths = [
            '/v1.0/devices/' . rawurlencode($deviceId) . '/specifications',
            '/v1.1/devices/' . rawurlencode($deviceId) . '/specifications',
            '/v1.0/iot-03/devices/' . rawurlencode($deviceId) . '/specification',
        ];

        foreach ($paths as $path) {
            try {
                $result = $this->request('GET', $path, [], null, true);

                if (is_array($result)) {
                    return $this->normalizeSpecifications($result);
                }
            } catch (Exception $e) {
                // A especificação é opcional: se a conta não tiver permissão,
                // seguimos com os status disponíveis no dispositivo.
            }
        }

        return null;
    }

    private function request($method, $path, array $query = [], $body = null, $withToken = true)
    {
        $attempt = 0;

        while (true) {
            $attempt++;
            $accessToken = $withToken ? $this->getAccessToken($attempt > 1) : null;
            $response = $this->executeRequest($method, $path, $query, $body, $accessToken);

            $isSuccess = array_key_exists('success', $response)
                ? (bool) $response['success']
                : ((isset($response['code']) && (int) $response['code'] === 0) || array_key_exists('result', $response));

            if ($isSuccess) {
                return isset($response['result']) ? $response['result'] : null;
            }

            $code = isset($response['code']) ? (int) $response['code'] : 0;
            $message = isset($response['msg']) && $response['msg'] !== ''
                ? (string) $response['msg']
                : 'Erro desconhecido retornado pela API Tuya.';

            if (
                $withToken
                && $attempt === 1
                && ($code === 1010 || (stripos($message, 'token') !== false && (stripos($message, 'expired') !== false || stripos($message, 'invalid') !== false)))
            ) {
                $this->configModel->clearToken($this->userId);
                continue;
            }

            throw new Application_Model_Tuya_Exception($message, $code);
        }
    }

    private function executeRequest($method, $path, array $query, $body, $accessToken)
    {
        $method = strtoupper((string) $method);

        ksort($query, SORT_STRING);
        $pairs = [];

        foreach ($query as $key => $value) {
            $pairs[] = rawurlencode((string) $key) . '=' . rawurlencode((string) $value);
        }

        $queryString = implode('&', $pairs);
        $urlPath = $path . ($queryString !== '' ? '?' . $queryString : '');

        $bodyString = '';
        if ($body !== null) {
            $bodyString = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($bodyString === false) {
                throw new Application_Model_Tuya_Exception('Não foi possível serializar o corpo da requisição.');
            }
        }

        $timestamp = (string) (int) round(microtime(true) * 1000);
        $nonce = bin2hex(random_bytes(16));
        $contentHash = hash('sha256', $bodyString);
        $stringToSign = $method . "\n" . $contentHash . "\n" . "\n" . $urlPath;
        $signBase = $this->config['access_id']
            . ($accessToken !== null ? $accessToken : '')
            . $timestamp
            . $nonce
            . $stringToSign;

        $sign = strtoupper(hash_hmac('sha256', $signBase, $this->config['access_secret']));

        $headers = [
            'client_id: ' . $this->config['access_id'],
            'sign: ' . $sign,
            'sign_method: HMAC-SHA256',
            't: ' . $timestamp,
            'nonce: ' . $nonce,
            'Content-Type: application/json',
        ];

        if ($accessToken !== null) {
            $headers[] = 'access_token: ' . $accessToken;
        }

        $url = self::API_BASE_URL . $urlPath;
        list($raw, $httpStatus) = $this->sendHttpRequest($url, $method, $headers, $bodyString);

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            throw new Application_Model_Tuya_Exception(
                'Resposta inválida da API Tuya' . ($httpStatus ? ' (HTTP ' . $httpStatus . ')' : '') . '.',
                0,
                $httpStatus
            );
        }

        return $decoded;
    }

    private function sendHttpRequest($url, $method, array $headers, $bodyString)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);

            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => self::REQUEST_TIMEOUT,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];

            if ($bodyString !== '' || in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                $options[CURLOPT_POSTFIELDS] = $bodyString;
            }

            curl_setopt_array($ch, $options);

            $raw = curl_exec($ch);

            if ($raw === false) {
                $error = curl_error($ch);
                $errno = curl_errno($ch);
                curl_close($ch);

                throw new Application_Model_Tuya_Exception(
                    'Falha de conexão com a API Tuya' . ($error !== '' ? ': ' . $error : ' (código ' . $errno . ')') . '.'
                );
            }

            $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            return [$raw, $httpStatus];
        }

        $http = [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'ignore_errors' => true,
            'timeout' => self::REQUEST_TIMEOUT,
        ];

        if ($bodyString !== '') {
            $http['content'] = $bodyString;
        }

        $context = stream_context_create([
            'http' => $http,
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $raw = @file_get_contents($url, false, $context);

        if ($raw === false) {
            $lastError = error_get_last();
            $message = $lastError && isset($lastError['message']) ? $lastError['message'] : 'erro de rede';

            throw new Application_Model_Tuya_Exception('Falha de conexão com a API Tuya: ' . $message . '.');
        }

        $httpStatus = 0;
        if (function_exists('http_get_last_response_headers')) {
            $responseHeaders = http_get_last_response_headers();
            if (is_array($responseHeaders) && !empty($responseHeaders[0])) {
                if (preg_match('#\s(\d{3})\s#', $responseHeaders[0] . ' ', $matches)) {
                    $httpStatus = (int) $matches[1];
                }
            }
        }

        return [$raw, $httpStatus];
    }

    private function normalizeSpecifications(array $spec)
    {
        if (isset($spec['functions']) && is_string($spec['functions'])) {
            $decoded = json_decode($spec['functions'], true);
            $spec['functions'] = is_array($decoded) ? $decoded : [];
        }

        if (!isset($spec['functions']) || !is_array($spec['functions'])) {
            $spec['functions'] = [];
        }

        foreach ($spec['functions'] as &$function) {
            if (!is_array($function)) {
                continue;
            }

            if (isset($function['type'])) {
                $function['type'] = strtolower((string) $function['type']);
            }

            if (isset($function['values']) && is_string($function['values'])) {
                $decoded = json_decode($function['values'], true);
                if (is_array($decoded)) {
                    $function['values'] = $decoded;
                }
            }
        }
        unset($function);

        if (isset($spec['status']) && is_array($spec['status'])) {
            foreach ($spec['status'] as &$statusItem) {
                if (!is_array($statusItem)) {
                    continue;
                }

                if (isset($statusItem['type'])) {
                    $statusItem['type'] = strtolower((string) $statusItem['type']);
                }

                if (isset($statusItem['values']) && is_string($statusItem['values'])) {
                    $decoded = json_decode($statusItem['values'], true);
                    if (is_array($decoded)) {
                        $statusItem['values'] = $decoded;
                    }
                }
            }
            unset($statusItem);
        }

        return $spec;
    }

    private function normalizeDevice(array $device)
    {
        $normalized = $device;

        $aliases = [
            'online' => ['online', 'isOnline', 'is_online'],
            'productName' => ['productName', 'product_name'],
            'customName' => ['customName', 'custom_name'],
            'productId' => ['productId', 'product_id'],
            'createTime' => ['createTime', 'create_time'],
            'updateTime' => ['updateTime', 'update_time'],
            'activeTime' => ['activeTime', 'active_time'],
            'timeZone' => ['timeZone', 'time_zone'],
        ];

        foreach ($aliases as $target => $candidates) {
            if (isset($normalized[$target])) {
                continue;
            }

            foreach ($candidates as $key) {
                if (isset($device[$key])) {
                    $normalized[$target] = $device[$key];
                    break;
                }
            }
        }

        return $normalized;
    }

    private function isList(array $value)
    {
        if (function_exists('array_is_list')) {
            return array_is_list($value);
        }

        return array_keys($value) === range(0, count($value) - 1);
    }
}
