<?php

class IndexController extends Zend_Controller_Action
{
    public function init()
    {
    }

    public function indexAction()
    {
        $auth = new Application_Model_Auth();
        $user = $auth->getCurrentUser();
        $configModel = new Application_Model_TuyaConfig();
        $config = $user ? $configModel->getByUserId($user['id']) : false;

        $this->view->tuyaConfigured = (bool) $config;
    }

    public function devicesAction()
    {
        $result = [
            'success' => false,
            'configured' => false,
            'message' => 'Não foi possível carregar os dispositivos.',
        ];

        try {
            $auth = new Application_Model_Auth();
            $user = $auth->getCurrentUser();

            if (!$user) {
                throw new Exception('Sessão expirada. Faça login novamente.');
            }

            $configModel = new Application_Model_TuyaConfig();
            $config = $configModel->getByUserId($user['id']);

            if (!$config) {
                $result['message'] = 'Configure as credenciais da Tuya para listar seus dispositivos.';
                $this->sendJson($result);
                return;
            }

            $result['configured'] = true;

            $deviceModel = new Application_Model_TuyaDevice();
            $syncedAt = !empty($config['devices_synced_at']) ? $config['devices_synced_at'] : null;
            $forceRefresh = (string) $this->getRequest()->getParam('refresh', '') === '1';
            $cacheExpired = $syncedAt === null
                || (time() - strtotime($syncedAt)) >= Application_Model_TuyaDevice::CACHE_TTL;

            $warning = null;

            if ($forceRefresh || $cacheExpired) {
                try {
                    $tuya = new Application_Model_Tuya($configModel, $user['id']);
                    $freshDevices = $tuya->getDevicesWithSpecifications();
                    $deviceModel->syncDevices($user['id'], $freshDevices);
                    $configModel->markDevicesSynced($user['id']);
                    $syncedAt = date('Y-m-d H:i:s');
                } catch (Exception $e) {
                    $cachedRows = $deviceModel->getByUserId($user['id']);

                    if (empty($cachedRows)) {
                        throw $e;
                    }

                    $warning = 'Não foi possível atualizar os dispositivos na Tuya. Exibindo dados em cache: '
                        . $e->getMessage();
                }
            }

            $allRows = $deviceModel->getByUserId($user['id']);
            $visibleRows = $deviceModel->getVisibleByUserId($user['id']);
            $devices = [];

            foreach ($visibleRows as $row) {
                $devices[] = $deviceModel->formatForDashboard($row);
            }

            unset($result['message']);
            $result['success'] = true;
            $result['devices'] = $devices;
            $result['total_cached'] = count($allRows);
            $result['stale'] = $warning !== null;
            $result['synced_at'] = $syncedAt ? date('c', strtotime($syncedAt)) : date('c');
            $result['updated_at'] = date('c');

            if ($warning !== null) {
                $result['warning'] = $warning;
            }
        } catch (Application_Model_Tuya_Exception $e) {
            $result['configured'] = true;
            $result['message'] = $e->getMessage();
            $result['tuya_code'] = $e->getTuyaCode();
        } catch (Exception $e) {
            $result['message'] = $e->getMessage();
        }

        $this->sendJson($result);
    }

    public function commandAction()
    {
        $result = [
            'success' => false,
            'message' => 'Não foi possível enviar o comando.',
        ];

        try {
            if ($this->getRequest()->getMethod() !== 'POST') {
                throw new Exception('Método não permitido.');
            }

            $auth = new Application_Model_Auth();
            $user = $auth->getCurrentUser();

            if (!$user) {
                throw new Exception('Sessão expirada. Faça login novamente.');
            }

            $rawBody = $this->getRequest()->getRawBody();
            $payload = json_decode((string) $rawBody, true);

            if (!is_array($payload)) {
                $payload = $this->getRequest()->getPost();
            }

            $deviceId = isset($payload['device_id']) ? trim((string) $payload['device_id']) : '';
            $code = isset($payload['code']) ? trim((string) $payload['code']) : '';

            if ($deviceId === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $deviceId)) {
                throw new Exception('Dispositivo inválido.');
            }

            if ($code === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $code)) {
                throw new Exception('Comando inválido.');
            }

            if (!array_key_exists('value', $payload)) {
                throw new Exception('Valor do comando não informado.');
            }

            $value = $payload['value'];

            if (!is_bool($value) && !is_int($value) && !is_float($value) && !is_string($value)) {
                throw new Exception('Valor do comando inválido.');
            }

            $configModel = new Application_Model_TuyaConfig();
            $tuya = new Application_Model_Tuya($configModel, $user['id']);
            $tuya->sendCommand($deviceId, $code, $value);

            $result['success'] = true;
            $result['device_id'] = $deviceId;

            try {
                $result['status'] = $tuya->getDeviceStatus($deviceId);

                if (is_array($result['status']) && !empty($result['status'])) {
                    $deviceModel = new Application_Model_TuyaDevice();
                    $deviceModel->updateDeviceStatus($user['id'], $deviceId, $result['status']);
                }
            } catch (Exception $e) {
                $result['status'] = null;
            }
        } catch (Application_Model_Tuya_Exception $e) {
            $result['message'] = $e->getMessage();
            $result['tuya_code'] = $e->getTuyaCode();
        } catch (Exception $e) {
            $result['message'] = $e->getMessage();
        }

        $this->sendJson($result);
    }

    private function sendJson(array $payload)
    {
        $this->_helper->viewRenderer->setNoRender(true);
        $this->getResponse()->setHeader('Content-Type', 'application/json; charset=utf-8', true);

        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }
}
