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

        try {
            $configModel->save($user['id'], $accessId, $accessSecret);

            $tuya = new Application_Model_Tuya($configModel, $user['id']);
            $tuya->getAccessToken(true);

            $this->addFlash('success', 'Credenciais salvas e conexão com a Tuya validada com sucesso.');
        } catch (Exception $e) {
            $this->addFlash('error', 'Credenciais salvas, mas não foi possível autenticar na Tuya: ' . $e->getMessage());
        }

        $this->_redirect('/settings');
    }

    private function addFlash($type, $text)
    {
        $this->_helper->flashMessenger->addMessage([
            'type' => $type,
            'text' => $text,
        ]);
    }
}
