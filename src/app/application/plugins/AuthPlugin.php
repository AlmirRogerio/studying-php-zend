<?php

class Application_Plugin_AuthPlugin extends Zend_Controller_Plugin_Abstract
{
    public function preDispatch(Zend_Controller_Request_Abstract $request)
    {
        $controller = $request->getControllerName();

        $publicControllers = [
            'login',
            'register',
            'error'
        ];

        if (in_array($controller, $publicControllers)) {
            return;
        }

        $auth = new Application_Model_Auth();

        if (!$auth->isAuthenticated()) {
            $this->getResponse()->setRedirect('/login');

            $request->setControllerName('login');
            $request->setActionName('index');
            $request->setDispatched(false);
        }
    }
}