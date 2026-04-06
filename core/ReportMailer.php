<?php
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

class ReportMailer
{
    public function sendUploadSubmittedNotification(array $user, array $results, array $overrideRecipient = []): array
    {
        $overrideEmail = trim((string)($overrideRecipient['email']
            ?? $_ENV['MAIL_OVERRIDE_TO']
            ?? getenv('MAIL_OVERRIDE_TO')
            ?: ''));
        $overrideName = trim((string)($overrideRecipient['name']
            ?? $_ENV['MAIL_OVERRIDE_NAME']
            ?? getenv('MAIL_OVERRIDE_NAME')
            ?: ''));
        $recipientEmail = $overrideEmail !== '' ? $overrideEmail : trim((string)($user['email'] ?? ''));
        $recipientName  = $overrideEmail !== ''
            ? ($overrideName !== '' ? $overrideName : 'Temporary Test Recipient')
            : trim((string)($user['fullname'] ?? $user['username'] ?? ''));

        if ($recipientEmail === '') {
            return ['status' => 'skipped', 'message' => 'Email notification skipped: no logged-in user email was found.'];
        }

        $host        = trim((string)($_ENV['MAIL_HOST'] ?? getenv('MAIL_HOST') ?: ''));
        $port        = (int)($_ENV['MAIL_PORT'] ?? getenv('MAIL_PORT') ?: 587);
        $username    = trim((string)($_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME') ?: ''));
        $password    = (string)($_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD') ?: '');
        $encryption  = strtolower(trim((string)($_ENV['MAIL_ENCRYPTION'] ?? getenv('MAIL_ENCRYPTION') ?: 'tls')));
        $fromAddress = trim((string)($_ENV['MAIL_FROM_ADDRESS'] ?? getenv('MAIL_FROM_ADDRESS') ?: ''));
        $fromName    = trim((string)($_ENV['MAIL_FROM_NAME'] ?? getenv('MAIL_FROM_NAME') ?: 'AP Payroll Automation System'));

        $missing = [];
        if ($host === '') {
            $missing[] = 'MAIL_HOST';
        }
        if ($fromAddress === '') {
            $missing[] = 'MAIL_FROM_ADDRESS';
        }

        if (!empty($missing)) {
            return [
                'status' => 'skipped',
                'message' => 'Email notification skipped: missing mail setting(s): ' . implode(', ', $missing) . '.',
            ];
        }

        $appUrl     = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost:8080/ap_payroll'), '/');
        $systemLink = $appUrl . '/index.php?controller=payrollupload';
        $submittedAt = date('F j, Y g:i A');

        $itemsHtml = '';
        $itemsText = [];
        foreach ($results as $result) {
            $filename  = htmlspecialchars((string)($result['filename'] ?? 'Uploaded file'), ENT_QUOTES);
            $summaryId = (string)($result['summary_id'] ?? '-');
            $savedRows = (string)($result['saved_rows'] ?? 0);

            $itemsHtml .= "<li><strong>{$filename}</strong> &mdash; Summary #{$summaryId}, {$savedRows} department row(s) saved.</li>";
            $itemsText[] = "- {$filename} | Summary #{$summaryId} | {$savedRows} department row(s) saved";
        }

        $subject = 'AP Payroll: New Uploaded Report Submitted';
        $htmlBody = "
            <div style=\"font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5;\">
                <p>Hello " . htmlspecialchars($recipientName !== '' ? $recipientName : $recipientEmail, ENT_QUOTES) . ",</p>
                <p>A newly uploaded payroll report has been submitted to the AP Payroll Automation System.</p>
                " . ($overrideEmail !== '' ? '<p><strong>Note:</strong> This message was routed to the temporary test inbox.</p>' : '') . "
                <p><strong>Submitted at:</strong> {$submittedAt}</p>
                <p><strong>Processed file(s):</strong></p>
                <ul>{$itemsHtml}</ul>
                <p>
                    <a href=\"{$systemLink}\"
                       style=\"display:inline-block;padding:10px 16px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:6px;\">
                        Open AP Payroll System
                    </a>
                </p>
                <p>If the button does not work, copy and paste this link into your browser:</p>
                <p><a href=\"{$systemLink}\">{$systemLink}</a></p>
            </div>
        ";

        $textBody = "Hello " . ($recipientName !== '' ? $recipientName : $recipientEmail) . ",\n\n"
            . "A newly uploaded payroll report has been submitted to the AP Payroll Automation System.\n"
            . "Submitted at: {$submittedAt}\n\n"
            . "Processed file(s):\n"
            . implode("\n", $itemsText) . "\n\n"
            . "Open the system here: {$systemLink}\n";

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = $port;

            if ($username !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $username;
                $mail->Password = $password;
            } else {
                $mail->SMTPAuth = false;
            }

            if ($encryption === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($recipientEmail, $recipientName);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody;
            $mail->send();

            return ['status' => 'success', 'message' => "Notification email sent to {$recipientEmail}."];
        } catch (Exception $e) {
            return ['status' => 'error', 'message' => 'Email notification failed: ' . $mail->ErrorInfo];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => 'Email notification failed: ' . $e->getMessage()];
        }
    }
}
?>
