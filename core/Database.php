<?php
class Database
{
    private $host;
    private $db_name;
    private $db_name2;
    private $username;
    private $password;
    private $charset;
    protected $conn;
    protected $conn2;

    public function __construct()
    {
        $this->host     = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1';
        $this->db_name  = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'db_apas';
        $this->db_name2 = $_ENV['DB_NAME2'] ?? getenv('DB_NAME2') ?: 'db_appraisal';
        $this->username = $_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: 'root';
        $this->password = $_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: '';
        $this->charset  = $_ENV['DB_CHARSET'] ?? getenv('DB_CHARSET') ?: 'utf8mb4';
    }

    public function connect()
    {
        $this->conn = new PDO(
            "mysql:host={$this->host};dbname={$this->db_name};charset={$this->charset}",
            $this->username,
            $this->password
        );
        return $this->conn;
    }

    public function connect2()
    {
        $this->conn2 = new PDO(
            "mysql:host={$this->host};dbname={$this->db_name2};charset={$this->charset}",
            $this->username,
            $this->password
        );
        return $this->conn2;
    }
}
?>