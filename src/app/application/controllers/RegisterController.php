<?php

class RegisterController extends Zend_Controller_Action
{

    public function indexAction()
    {
        $method = $this->getRequest()->getMethod();

        if ($method == "POST") {
            $username = $this->getRequest()->getPost('username');
            $password = $this->getRequest()->getPost('password');
            $email = $this->getRequest()->getPost('email');

            $userModel = new Application_Model_User();
            $userModel->create($username, $password, $email);
            $this->_redirect("/login");
        }
    }

}