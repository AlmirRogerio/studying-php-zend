<?php

class User
{
    public $id;
    public $username;
    public $email;
    public $password;
    public $token;
    public $created_at;
}

class Application_Model_User
{
    private $db;

    public function __construct()
    {
        $this->db = Zend_Registry::get("db");
    }

    public function buildUser(array $data){
        $user = new User();
        $user->id = $data['id'];
        $user->username = $data['username'];
        $user->email = $data['email'];
        $user->password = $data['password'];
        $user->token = $data['token'];
        $user->created_at = $data['created_at'];
        
        return $user;
    }

    public function getUserByEmail(string $email){
        $stmt = $this->db->prepare("SELECT * FROM user WHERE email = :email");
        $stmt->bindParam(":email", $email);
        $stmt->execute();

        if($stmt->rowCount() == 0) {
            return false;
        }

        return $this->buildUser($stmt->fetch());
    }

    public function create(string $username, string $password, string $email) {
        if ($this->getUserByEmail($email)){
            return;
        }

        $stmt = $this->db->prepare("INSERT INTO user (username, email, password) VALUES (:username, :email, :password)");
        $stmt->bindParam(":username", $username);
        $stmt->bindParam(":email", $email);
        $stmt->bindParam(":password", password_hash($password, PASSWORD_DEFAULT));
        $stmt->execute();
    }

    public function authenticateUser(string $email, string $password) {
        $stmt = $this->db->prepare("SELECT id, email, password FROM user WHERE email = :email");
        $stmt->bindParam(":email", $email);
        $stmt->execute();

        $user = $stmt->fetch();
        
        if (!password_verify($password, $user["password"])) {
            return false;
        }

        $token = bin2hex(random_bytes(50));
        $stmt = $this->db->prepare("UPDATE user SET token=:token WHERE id=:id");
        $stmt->bindParam(":token", $token);
        $stmt->bindParam(":id", $user["id"]);
        $stmt->execute();
        setcookie("token", $token);

        return true;
    }

}