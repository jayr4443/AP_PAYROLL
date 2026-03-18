<?php
class Database
{
    private $host = "127.0.0.1";
    private $db_name = "db_apas";
    private $db_name2 = "db_appraisal";
    private $username = "root";
    private $password = "123456f@";
        protected $conn;
        protected $conn2;

        public function connect()
        {
            $this->conn = new PDO(
            "mysql:host=$this->host;dbname=$this->db_name;charset=utf8",
            $this->username,
            $this->password
            );
            return $this->conn;
        }

        public function connect2()
        {
            $this->conn2 = new PDO(
                "mysql:host=$this->host;dbname=$this->db_name2;charset=utf8",
                $this->username,
                $this->password
            );
            return $this->conn2;
        }
}
?>