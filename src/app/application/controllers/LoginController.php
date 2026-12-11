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
            
            if(!$userModel->authenticateUser($email, $password)) {
                $this->view->dialogBox = true;
                $this->view->dialogBoxType = 'error';
                $this->view->dialogBoxMsg = 'Usuário ou senha incorretos!';
            }
        }

    }

}