<?php

class Application_Model_Auth
{
    private $db;

    public function __construct()
    {
        $this->db = Zend_Registry::get("db");
    }

    public function getCurrentUser()
    {
        if (empty($_COOKIE['token'])) {
            return false;
        }

        $stmt = $this->db->prepare("SELECT id, username, email, token FROM user WHERE token = :token LIMIT 1");
        $stmt->bindParam(":token", $_COOKIE['token']);
        $stmt->execute();

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: false;
    }

    public function isAuthenticated()
    {
        return $this->getCurrentUser() !== false;
    }
}
