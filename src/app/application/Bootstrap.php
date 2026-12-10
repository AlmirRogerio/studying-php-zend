<?php

class Bootstrap extends Zend_Application_Bootstrap_Bootstrap
{

    protected function _initDb()
    {
        $db = $this->getPluginResource('db')->getDbAdapter();
        Zend_Registry::set('db', $db);

        return $db;
    }

    protected function _initAuthPlugin()
    {
        $front = Zend_Controller_Front::getInstance();
        $front->registerPlugin(
            new Application_Plugin_AuthPlugin()
        );
    }
}

