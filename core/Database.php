<?php

class Database
{
    /** @var PDO|null One primary DB connection per PHP request (shared by all models). */
    private static $sharedConn = null;

    /** @var PDO|null One secondary DB connection per request. */
    private static $sharedConn2 = null;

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
        if (self::$sharedConn instanceof PDO) {
            $this->conn = self::$sharedConn;

            return $this->conn;
        }

        $dsn = "mysql:host={$this->host};dbname={$this->db_name};charset={$this->charset}";

        self::$sharedConn = new PDO($dsn, $this->username, $this->password, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->conn = self::$sharedConn;

        return $this->conn;
    }

    public function connect2()
    {
        if (self::$sharedConn2 instanceof PDO) {
            $this->conn2 = self::$sharedConn2;

            return $this->conn2;
        }

        $dsn = "mysql:host={$this->host};dbname={$this->db_name2};charset={$this->charset}";

        self::$sharedConn2 = new PDO($dsn, $this->username, $this->password, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->conn2 = self::$sharedConn2;

        return $this->conn2;
    }
}
?>