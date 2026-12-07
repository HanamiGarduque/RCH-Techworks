<?php
require_once __DIR__ . '/../env.php';

class Database {
    private $host;
    private $port;
    private $dbName;
    private $username;
    private $password;
    private $conn;

    public function __construct() {
        $this->host     = env('DB_HOST', 'localhost');
        $this->port     = env('DB_PORT', '3306');
        $this->dbName   = env('DB_NAME');
        $this->username = env('DB_USER', 'root');
        $this->password = env('DB_PASS', '');
    }

    public function getConnect() {
        $this->conn = null;

        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";port=" . $this->port . ";dbname=" . $this->dbName,
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $e) {
            error_log("Database connection error: " . $e->getMessage());
            throw $e;
        }

        return $this->conn;
    }
}
?>