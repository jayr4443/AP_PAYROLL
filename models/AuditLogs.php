<?php
require_once 'core/Database.php';

class AuditLogs extends Database
{
    public function insert($action, $tableName, $recordId, $details)
    {
        $sql = "INSERT INTO tbl_logs (action, table_name, record_id, details, created_at) VALUES (?, ?, ?, ?, NOW())";
        $stmt = $this->connect()->prepare($sql);
        return $stmt->execute([$action, $tableName, $recordId, $details]);
    }

    public function getLastLogTime($data)
    {
        $sql = "SELECT MAX(created_at) as last_time FROM tbl_logs WHERE table_name = ?";
        $stmt = $this->connect()->prepare($sql);
        $stmt->execute([$data['page']]);
        return $stmt->fetch(PDO::FETCH_ASSOC)['last_time'];
    }
}
?>