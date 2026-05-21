<?php
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/PayrollLinkToken.php';
require_once __DIR__ . '/../models/UserAccess.php';

/**
 * Handles application-level email notifications.
 * Delegates transport to Mailer (which reads SMTP / mail() config from .env).
 */
class ReportMailer
{
    private Mailer $mailer;
    private UserAccess $userAccess;

    public function __construct()
    {
        $this->mailer     = new Mailer();
        $this->userAccess = new UserAccess();
    }

    // -- Public API -----------------------------------------------------------

    /**
     * Send a notification to accounting users when payroll files are submitted.
     *
     * Called by PayrollUploadController::submitPayroll() after successful DB saves,
     * and by PayrollUploadController::sendTestNotification() for manual test sends.
     *
     * @param array      $submittedBy       Session user array (firstname, lastname, empid, …)
     * @param list<array> $files            Successful upload results — each has at least 'filename';
     *                                      optionally 'saved_rows', 'summary_id'.
     * @param array|null $overrideRecipient Force-send to this one address: ['email'=>…,'name'=>…]
     * @return array{status:string,message:string,...}
     */
    public function sendUploadSubmittedNotification(
        array $submittedBy,
        array $files,
        ?array $overrideRecipient = null
    ): array {
        $fromEmail = $this->env('MAIL_FROM_ADDRESS', 'it-helpdesk@cobankiat.com.ph');
        $fromName  = $this->env('MAIL_FROM_NAME', 'AP Payroll Automation System');
        $appUrl    = rtrim((string)$this->env('APP_URL', 'http://172.30.5.9/ap_payroll'), '/');
        // $appUrl = rtrim((string)$this->env('APP_URL', 'http://localhost:8080/ap_payroll'), '/');

        // Resolve recipients & CC ----------------------------------------------
        $ccEmails = [];

        if ($overrideRecipient !== null) {
            // Manual test call: send only to the specified address, no CC
            $recipients = [$overrideRecipient];
        } else {
            $overrideTo = trim((string)$this->env('MAIL_OVERRIDE_TO', ''));
            if ($overrideTo !== '' && filter_var($overrideTo, FILTER_VALIDATE_EMAIL)) {
                // Dev override: redirect all notifications to one inbox, no CC
                $recipients = [['email' => $overrideTo, 'name' => 'Dev Inbox']];
            } else {
                // Production: TO = active accounting users, CC = admins + super admins
                $recipients = $this->userAccess->getActiveAccountingNotificationRecipients();
                $ccEmails   = $this->userAccess->getActiveAdminCcEmails();

                // Avoid CC-ing anyone already in the TO list
                $toEmails = array_map(fn($r) => strtolower($r['email']), $recipients);
                $ccEmails = array_values(array_filter(
                    $ccEmails,
                    fn($e) => !in_array(strtolower($e), $toEmails, true)
                ));

                // No Accounting user with email would previously skip the whole send (admins were
                // only CC, never reached). Promote Admin / Super Admin inbox(es) to primary TO.
                if (empty($recipients) && !empty($ccEmails)) {
                    $recipients = array_values(array_map(
                        static fn ($email) => ['email' => $email, 'name' => $email],
                        $ccEmails
                    ));
                    $ccEmails = [];
                }
            }
        }

        if (empty($recipients)) {
            return [
                'status'  => 'skipped',
                'message' => 'No email notification sent: no active Accounting, Admin, or Super Admin user has a valid email in employee records.',
            ];
        }

        // Build submitter display name ----------------------------------------
        $submitterName = trim(implode(' ', array_filter([
            $submittedBy['firstname'] ?? '',
            $submittedBy['lastname']  ?? '',
        ])));
        if ($submitterName === '') {
            $submitterName = $submittedBy['empid'] ?? 'Payroll User';
        }

        $fileCount = count($files);
        $subject   = 'New Payroll File' . ($fileCount !== 1 ? 's' : '') . ' Uploaded – Ready for Review';

        $summaryIds = array_values(array_unique(array_filter(
            array_map(static fn ($f) => (int)($f['summary_id'] ?? 0), $files),
            static fn ($id) => $id > 0
        )));
        $reviewLink = $this->buildPayrollReportReviewLink($appUrl, $summaryIds);

        $body    = $this->buildHtmlBody($submitterName, $files, $appUrl, $fromName, $reviewLink);
        $altBody = $this->buildPlainTextBody($submitterName, $files, $appUrl, $reviewLink);

        // Send ----------------------------------------------------------------
        $sent   = 0;
        $failed = 0;
        $errors = [];

        foreach ($recipients as $recipient) {
            $ok = $this->mailer->sendMail(
                $recipient['email'],
                $subject,
                $body,
                $ccEmails,
                $fromEmail,
                $fromName,
                $altBody
            );

            if ($ok) {
                $sent++;
            } else {
                $failed++;
                $errors[] = $recipient['email'] . ': ' . ($this->mailer->lastError ?? 'unknown error');
            }
        }

        if ($sent === 0) {
            error_log('[ReportMailer::sendUploadSubmittedNotification] All sends failed: ' . implode('; ', $errors));

            return [
                'status'  => 'error',
                'message' => 'Failed to send notification to all ' . count($recipients) . ' recipient(s).',
                'errors'  => $errors,
            ];
        }

        return [
            'status'  => 'success',
            'message' => "Notification sent to {$sent} recipient(s)." . ($failed > 0 ? " {$failed} failed." : ''),
            'sent'    => $sent,
            'failed'  => $failed,
        ];
    }

    /**
     * Generic single-recipient send (kept for any legacy callers).
     */
    public function sendMail(
        string $recipient,
        string $subject,
        string $body,
        string $fromEmail = '',
        string $fromName = ''
    ): bool {
        if ($fromEmail === '') {
            $fromEmail = $this->env('MAIL_FROM_ADDRESS', 'it-helpdesk@cobankiat.com.ph');
        }
        if ($fromName === '') {
            $fromName = $this->env('MAIL_FROM_NAME', 'AP Payroll Automation System');
        }

        return $this->mailer->sendMail($recipient, $subject, $body, [], $fromEmail, $fromName);
    }

    // -- Email body builders --------------------------------------------------

    /**
     * Deep link to Payroll Report with a signed token (or generic report URL if no IDs).
     *
     * @param list<int> $summaryIds
     */
    private function buildPayrollReportReviewLink(string $appUrl, array $summaryIds): string
    {
        $base = $appUrl . '/index.php?controller=payrollreport';
        if ($summaryIds !== []) {
            try {
                $plt = PayrollLinkToken::createForSummaryIds($summaryIds);
                return $base . '&plt=' . rawurlencode($plt);
            } catch (Throwable $e) {
                // fall through to generic link
            }
        }
        return $base;
    }

    private function buildHtmlBody(
        string $submitterName,
        array  $files,
        string $appUrl,
        string $appName,
        string $reviewLink
    ): string {
        $fileRows = '';
        foreach ($files as $i => $file) {
            $filename = htmlspecialchars((string)($file['filename'] ?? 'Unknown file'), ENT_QUOTES);
            $records  = isset($file['saved_rows'])
                ? number_format((int)$file['saved_rows']) . ' record(s)'
                : '—';
            $bg       = $i % 2 === 0 ? '#f9fafb' : '#ffffff';

            $fileRows .= <<<ROW
                <tr style="background:{$bg};">
                  <td style="padding:11px 16px;font-size:13px;color:#374151;border-bottom:1px solid #e5e7eb;">
                    {$filename}
                  </td>
                  <td style="padding:11px 16px;font-size:13px;color:#6b7280;border-bottom:1px solid #e5e7eb;text-align:right;white-space:nowrap;">{$records}</td>
                </tr>
ROW;
        }

        $fileCount   = count($files);
        $countLabel  = $fileCount . ' payroll file' . ($fileCount !== 1 ? 's' : '');
        $submitter   = htmlspecialchars($submitterName, ENT_QUOTES);
        $appNameSafe = htmlspecialchars($appName, ENT_QUOTES);
        $dateNow     = date('F j, Y \a\t g:i A');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>New Payroll Files Ready for Review</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:'Segoe UI',Helvetica,Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" role="presentation"
         style="background:#f3f4f6;padding:32px 16px;">
    <tr>
      <td align="center">
        <table width="600" cellpadding="0" cellspacing="0" role="presentation"
               style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;
                      overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);">

          <!-- -- Header ------------------------------------- -->
          <tr>
            <td style="background:linear-gradient(135deg,#696cff 0%,#5457e6 100%);
                       padding:32px;text-align:center;">
              <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:.1em;
                         text-transform:uppercase;color:rgba(255,255,255,.7);">{$appNameSafe}</p>
              <h1 style="margin:0;font-size:22px;font-weight:700;color:#ffffff;line-height:1.3;">
                New Payroll Files<br>Ready for Review
              </h1>
            </td>
          </tr>

          <!-- -- Body --------------------------------------- -->
          <tr>
            <td style="padding:32px 32px 24px;">

              <p style="margin:0 0 8px;font-size:14px;color:#374151;line-height:1.6;">Hello,</p>
              <p style="margin:0 0 24px;font-size:14px;color:#4b5563;line-height:1.7;">
                <strong style="color:#111827;">{$submitter}</strong> has submitted
                <strong style="color:#111827;">{$countLabel}</strong> for processing on
                <strong style="color:#111827;">{$dateNow}</strong>.
                The file(s) have been validated and saved — please log in to review the data
                and generate the uploading template.
              </p>

              <!-- File table -->
              <table width="100%" cellpadding="0" cellspacing="0" role="presentation"
                     style="border:1px solid #e5e7eb;border-radius:7px;overflow:hidden;margin-bottom:28px;">
                <thead>
                  <tr style="background:#f9fafb;">
                    <th align="left"
                        style="padding:10px 16px;font-size:11px;font-weight:700;letter-spacing:.06em;
                               text-transform:uppercase;color:#6b7280;border-bottom:1px solid #e5e7eb;">
                      File Name
                    </th>
                    <th align="right"
                        style="padding:10px 16px;font-size:11px;font-weight:700;letter-spacing:.06em;
                               text-transform:uppercase;color:#6b7280;border-bottom:1px solid #e5e7eb;
                               white-space:nowrap;">
                      Records Saved
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {$fileRows}
                </tbody>
              </table>

              <!-- CTA button -->
              <table width="100%" cellpadding="0" cellspacing="0" role="presentation">
                <tr>
                  <td align="center" style="padding-bottom:24px;">
                    <a href="{$reviewLink}"
                       style="display:inline-block;background:#696cff;color:#ffffff;
                              text-decoration:none;font-size:14px;font-weight:600;
                              padding:13px 36px;border-radius:7px;letter-spacing:.02em;">
                      Open Payroll Report &rarr;
                    </a>
                  </td>
                </tr>
              </table>

              <p style="margin:0;font-size:12px;color:#9ca3af;line-height:1.6;text-align:center;">
                If the button above does not work, copy and paste this link into your browser:<br>
                <a href="{$reviewLink}" style="color:#696cff;word-break:break-all;">{$reviewLink}</a>
              </p>

            </td>
          </tr>

          <!-- -- Footer ------------------------------------- -->
          <tr>
            <td style="background:#f9fafb;border-top:1px solid #e5e7eb;
                       padding:18px 32px;text-align:center;">
              <p style="margin:0;font-size:12px;color:#9ca3af;line-height:1.5;">
                This is an automated message from <strong>{$appNameSafe}</strong>.<br>
                Please do not reply directly to this email.
              </p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    private function buildPlainTextBody(string $submitterName, array $files, string $appUrl, string $reviewLink): string
    {
        $dateNow    = date('F j, Y \a\t g:i A');
        $fileCount  = count($files);
        $countLabel = $fileCount . ' payroll file' . ($fileCount !== 1 ? 's' : '');

        $lines = [
            'New Payroll Files Ready for Review',
            str_repeat('=', 40),
            '',
            "{$submitterName} has submitted {$countLabel} for processing on {$dateNow}.",
            '',
            'FILES SUBMITTED:',
            str_repeat('-', 40),
        ];

        foreach ($files as $i => $file) {
            $num      = $i + 1;
            $filename = $file['filename'] ?? 'Unknown file';
            $records  = isset($file['saved_rows']) ? ' (' . number_format((int)$file['saved_rows']) . ' records)' : '';
            $lines[]  = "  {$num}. {$filename}{$records}";
        }

        $lines[] = str_repeat('-', 40);
        $lines[] = '';
        $lines[] = 'Review the files here:';
        $lines[] = $reviewLink;
        $lines[] = '';
        $lines[] = 'This is an automated notification. Please do not reply to this email.';

        return implode("\n", $lines);
    }

    // -- Helpers --------------------------------------------------------------

    /** @return mixed */
    private function env(string $key, $default = null)
    {
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return $value;
    }
}
