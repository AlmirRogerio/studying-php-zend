<?php

class Application_Model_Auth
{
    public function isAuthenticated()
    {
        if (!isset($_COOKIE['token'])) {
            return false;
        }

        $token = $_COOKIE['token'];

        return true;
    }
}