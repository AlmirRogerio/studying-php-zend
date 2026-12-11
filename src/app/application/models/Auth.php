<?php

class Application_Model_Auth
{
    private $db;

    public function __construct()
    {
        $this->db = Zend_Registry::get("db");
    }

    public function isAuthenticated()
    {
        if (!isset($_COOKIE['token'])){
            return false;
        }

        $stmt = $this->db->prepare("SELECT id FROM user WHERE token = :token");
        $stmt->bindParam(":token", $_COOKIE['token']);
        $stmt->execute();

        if($stmt->rowCount() == 0){
            return false;
        }

        return true;
    }
}