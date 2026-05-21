<?php
require_once 'core/Response.php';
require_once 'core/AccessControl.php';
require_once 'models/Notification.php';

class NotificationController
{
    /** Must match PayrollUploadController::SESSION_KEY */
    private const PAYROLL_UPLOAD_SESSION_KEY = 'payroll_uploads';

    private Notification $notif;

    public function __construct()
    {
        $this->notif = new Notification();
    }

    /** GET — returns unread count + up to 20 latest notifications for the session user. */
    public function getRecent(): void
    {
        $empId = (int)($_SESSION['user']['employee_id'] ?? 0);
        if (!$empId) {
            Response::json(['status' => 'error', 'message' => 'Not authenticated.']);
            return;
        }

        $dbUnread = $this->notif->getUnreadCount($empId);
        $list     = $this->notif->getForUser($empId, 20);

        foreach ($list as &$row) {
            $raw = (string)($row['message'] ?? '');
            $dec = json_decode($raw, true);
            if (is_array($dec) && isset($dec['v'], $dec['text'], $dec['url'])) {
                $row['message']    = (string)$dec['text'];
                $row['action_url'] = (string)$dec['url'];
            } else {
                $row['action_url'] = '';
            }
        }
        unset($row);

        $staged = 0;
        if (AccessControl::canAccessController($_SESSION['user'] ?? [], 'payrollupload')) {
            $sess = $_SESSION[self::PAYROLL_UPLOAD_SESSION_KEY] ?? null;
            $staged = is_array($sess) ? count($sess) : 0;
        }

        if ($staged > 0) {
            array_unshift($list, [
                'notification_id' => -1,
                'type'            => 'payroll_staged',
                'title'           => 'Payroll files in queue',
                'message'         => 'You have uploaded ' . $staged . ' file' . ($staged === 1 ? '' : 's') . '. They are ready to review on Payroll Upload.',
                'action_url'      => 'index.php?controller=payrollupload',
                'is_read'         => 0,
                'created_at'      => date('Y-m-d H:i:s'),
                '_synthetic'      => true,
            ]);
        }

        $badgeTotal = $dbUnread + $staged;

        Response::json([
            'status'               => 'success',
            'unread_count'         => $dbUnread,
            'staged_payroll_files' => $staged,
            'badge_total'          => $badgeTotal,
            'notifications'        => $list,
        ]);
    }

    /** POST notification_id — marks a single notification as read. */
    public function markRead($post): void
    {
        $empId   = (int)($_SESSION['user']['employee_id'] ?? 0);
        $notifId = (int)($post['notification_id'] ?? 0);

        if (!$empId) {
            Response::json(['status' => 'error', 'message' => 'Invalid request.']);
            return;
        }

        if ($notifId < 0) {
            Response::json(['status' => 'success']);
            return;
        }

        if ($notifId === 0) {
            Response::json(['status' => 'error', 'message' => 'Invalid notification.']);
            return;
        }

        $this->notif->markRead($notifId, $empId);
        Response::json(['status' => 'success']);
    }

    /** POST — marks all notifications as read for the session user. */
    public function markAllRead($post): void
    {
        $empId = (int)($_SESSION['user']['employee_id'] ?? 0);
        if (!$empId) {
            Response::json(['status' => 'error', 'message' => 'Not authenticated.']);
            return;
        }

        $this->notif->markAllRead($empId);
        Response::json(['status' => 'success']);
    }

    /** POST notification_id — deletes a single notification for the session user. */
    public function delete($post): void
    {
        $empId   = (int)($_SESSION['user']['employee_id'] ?? 0);
        $notifId = (int)($post['notification_id'] ?? 0);

        if (!$empId) {
            Response::json(['status' => 'error', 'message' => 'Invalid request.']);
            return;
        }

        if ($notifId <= 0) {
            Response::json(['status' => 'error', 'message' => 'Invalid notification.']);
            return;
        }

        $ok = $this->notif->deleteForUser($notifId, $empId);
        if (!$ok) {
            Response::json(['status' => 'error', 'message' => 'Could not delete notification.']);
            return;
        }

        Response::json(['status' => 'success']);
    }
}
?>
