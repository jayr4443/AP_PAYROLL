<?php
require_once 'core/Database.php';
require_once 'core/AccessControl.php';

class Notification extends Database
{
    public function __construct()
    {
        parent::__construct();
        $this->ensureTable();
    }

    private function ensureTable(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS tbl_notifications (
            notification_id       INT          PRIMARY KEY AUTO_INCREMENT,
            recipient_employee_id INT          NOT NULL,
            type                  VARCHAR(50)  NOT NULL DEFAULT 'general',
            title                 VARCHAR(255) NOT NULL,
            message               TEXT         NOT NULL,
            is_read               TINYINT(1)   NOT NULL DEFAULT 0,
            created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_recipient   (recipient_employee_id, is_read),
            KEY idx_created_at  (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $this->connect()->exec($sql);
    }

    /** Insert a single notification for one recipient. */
    public function create(int $recipientEmpId, string $type, string $title, string $message): bool
    {
        if ($recipientEmpId <= 0) {
            return false;
        }

        $sql  = "INSERT INTO tbl_notifications (recipient_employee_id, type, title, message)
                 VALUES (?, ?, ?, ?)";
        $stmt = $this->connect()->prepare($sql);
        return $stmt->execute([$recipientEmpId, $type, $title, $message]);
    }

    /**
     * In-app bell: only Admin and Super Admin get a notification for their own actions.
     */
    public function notifyPrivilegedActor(int $actorEmployeeId, $accessLevel, string $type, string $title, string $message): void
    {
        $level = AccessControl::normalizeAccessLevel($accessLevel);
        if ($level === null || !in_array($level, [AccessControl::ROLE_SUPER_ADMIN, AccessControl::ROLE_ADMIN], true)) {
            return;
        }
        $this->create($actorEmployeeId, $type, $title, $message);
    }

    /** Bulk-create the same notification for multiple recipients. */
    public function createForMany(array $recipientEmpIds, string $type, string $title, string $message): void
    {
        $ids = array_values(array_filter(array_map('intval', $recipientEmpIds), fn($id) => $id > 0));
        if (empty($ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '(?,?,?,?)'));
        $sql          = "INSERT INTO tbl_notifications (recipient_employee_id, type, title, message) VALUES {$placeholders}";

        $params = [];
        foreach ($ids as $id) {
            $params[] = $id;
            $params[] = $type;
            $params[] = $title;
            $params[] = $message;
        }

        $this->connect()->prepare($sql)->execute($params);
    }

    /** Fetch up to $limit notifications for a user — unread first, then newest. */
    public function getForUser(int $empId, int $limit = 30): array
    {
        $sql  = "SELECT notification_id, type, title, message, is_read, created_at
                 FROM   tbl_notifications
                 WHERE  recipient_employee_id = ?
                 ORDER  BY is_read ASC, created_at DESC
                 LIMIT  ?";
        $stmt = $this->connect()->prepare($sql);
        $stmt->bindValue(1, $empId, PDO::PARAM_INT);
        $stmt->bindValue(2, min(max($limit, 1), 100), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Count unread notifications for a user. */
    public function getUnreadCount(int $empId): int
    {
        $sql  = "SELECT COUNT(*) FROM tbl_notifications
                 WHERE recipient_employee_id = ? AND is_read = 0";
        $stmt = $this->connect()->prepare($sql);
        $stmt->execute([$empId]);
        return (int)$stmt->fetchColumn();
    }

    /** Mark one notification as read (only if it belongs to the user). */
    public function markRead(int $notificationId, int $empId): bool
    {
        $sql  = "UPDATE tbl_notifications SET is_read = 1
                 WHERE  notification_id = ? AND recipient_employee_id = ?";
        $stmt = $this->connect()->prepare($sql);
        return $stmt->execute([$notificationId, $empId]);
    }

    /** Mark every unread notification as read for a user. */
    public function markAllRead(int $empId): bool
    {
        $sql  = "UPDATE tbl_notifications SET is_read = 1
                 WHERE  recipient_employee_id = ? AND is_read = 0";
        $stmt = $this->connect()->prepare($sql);
        return $stmt->execute([$empId]);
    }

    /** Delete one notification if it belongs to the user. */
    public function deleteForUser(int $notificationId, int $empId): bool
    {
        if ($notificationId <= 0 || $empId <= 0) {
            return false;
        }
        $sql  = "DELETE FROM tbl_notifications
                 WHERE notification_id = ? AND recipient_employee_id = ?";
        $stmt = $this->connect()->prepare($sql);
        if (!$stmt->execute([$notificationId, $empId])) {
            return false;
        }
        return $stmt->rowCount() > 0;
    }
}
?>
