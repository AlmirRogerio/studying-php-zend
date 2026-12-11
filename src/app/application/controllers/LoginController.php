<?php

class LoginController extends Zend_Controller_Action
{
    public function indexAction()
    {
        $method = $this->getRequest()->getMethod();

        if ($method == "POST") {
            $email = $this->getRequest()->getPost('email');
            $password = $this->getRequest()->getPost('password');

            $userModel = new Application_Model_User();
            $userModel->authenticateUser($email, $password);
        }
    }

}