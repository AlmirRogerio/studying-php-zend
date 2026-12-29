<?php

class SettingsController extends Zend_Controller_Action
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

        $this->view->hasCredentials = (bool) $config;
        $this->view->accessId = $config ? $config['access_id'] : '';
        $this->view->flashMessages = $this->_helper->flashMessenger->getMessages();
    }

    public function saveAction()
    {
        if ($this->getRequest()->getMethod() !== 'POST') {
            $this->_redirect('/settings');
            return;
        }

        $auth = new Application_Model_Auth();
        $user = $auth->getCurrentUser();

        if (!$user) {
            $this->_redirect('/login');
            return;
        }

        $accessId = trim((string) $this->getRequest()->getPost('TUYA_ACCESS_ID', ''));
        $accessSecret = trim((string) $this->getRequest()->getPost('TUYA_ACCESS_SECRET', ''));

        $configModel = new Application_Model_TuyaConfig();
        $existing = $configModel->getByUserId($user['id']);

        if ($accessId === '') {
            $this->addFlash('error', 'Informe o TUYA_ACCESS_ID.');
            $this->_redirect('/settings');
            return;
        }

        if ($accessSecret === '') {
            if (!$existing) {
                $this->addFlash('error', 'Informe o TUYA_ACCESS_SECRET.');
                $this->_redirect('/settings');
                return;
            }

            $accessSecret = $existing['access_secret'];
        }

        $accessIdChanged = $existing && $existing['access_id'] !== $accessId;

        try {
            $configModel->save($user['id'], $accessId, $accessSecret);

            if ($accessIdChanged) {
                $deviceModel = new Application_Model_TuyaDevice();
                $deviceModel->clearByUserId($user['id']);
            }

            $tuya = new Application_Model_Tuya($configModel, $user['id']);
            $tuya->getAccessToken(true);

            $this->addFlash('success', 'Credenciais salvas e conexão com a Tuya validada com sucesso.');
        } catch (Exception $e) {
            $this->addFlash('error', 'Credenciais salvas, mas não foi possível autenticar na Tuya: ' . $e->getMessage());
        }

        $this->_redirect('/settings');
    }

    public function devicesAction()
    {
        $auth = new Application_Model_Auth();
        $user = $auth->getCurrentUser();

        if (!$user) {
            $this->_redirect('/login');
            return;
        }

        $configModel = new Application_Model_TuyaConfig();
        $deviceModel = new Application_Model_TuyaDevice();
        $config = $configModel->getByUserId($user['id']);

        if ($this->getRequest()->getMethod() === 'POST') {
            $task = (string) $this->getRequest()->getPost('task', 'save');

            if ($task === 'sync') {
                if (!$config) {
                    $this->addFlash('error', 'Configure as credenciais da Tuya antes de sincronizar os dispositivos.');
                    $this->_redirect('/settings');
                    return;
                }

                try {
                    $tuya = new Application_Model_Tuya($configModel, $user['id']);
                    $devices = $tuya->getDevicesWithSpecifications();
                    $deviceModel->syncDevices($user['id'], $devices);
                    $configModel->markDevicesSynced($user['id']);

                    $count = count($devices);
                    $this->addFlash(
                        'success',
                        $count === 1
                            ? '1 dispositivo sincronizado com sucesso.'
                            : $count . ' dispositivos sincronizados com sucesso.'
                    );
                } catch (Exception $e) {
                    $this->addFlash('error', 'Não foi possível sincronizar os dispositivos: ' . $e->getMessage());
                }

                $this->_redirect('/settings/devices');
                return;
            }

            $customNames = $this->getRequest()->getPost('custom_name', []);
            $visible = $this->getRequest()->getPost('visible', []);

            if (!is_array($customNames)) {
                $customNames = [];
            }

            if (!is_array($visible)) {
                $visible = [];
            }

            try {
                $deviceModel->updatePreferences($user['id'], $customNames, $visible);
                $this->addFlash('success', 'Configurações dos dispositivos salvas com sucesso.');
            } catch (Exception $e) {
                $this->addFlash('error', 'Não foi possível salvar as configurações dos dispositivos: ' . $e->getMessage());
            }

            $this->_redirect('/settings/devices');
            return;
        }

        $devices = $deviceModel->getByUserId($user['id']);
        $lastSynced = $config && !empty($config['devices_synced_at']) ? $config['devices_synced_at'] : null;

        $this->view->devices = $devices;
        $this->view->hasCredentials = (bool) $config;
        $this->view->lastSynced = $lastSynced;
        $this->view->lastSyncedLabel = $lastSynced ? date('d/m/Y H:i', strtotime($lastSynced)) : '';
        $this->view->flashMessages = $this->_helper->flashMessenger->getMessages();
    }

    private function addFlash($type, $text)
    {
        $this->_helper->flashMessenger->addMessage([
            'type' => $type,
            'text' => $text,
        ]);
    }
}
