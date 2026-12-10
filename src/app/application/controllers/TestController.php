<?php

class TestController extends Zend_Controller_Action
{
    public function indexAction()
    {
        // Nossa primeira página!
    }

    public function sobreAction()
    {
        $this->view->message = "Valor passado para a view";
    }
}