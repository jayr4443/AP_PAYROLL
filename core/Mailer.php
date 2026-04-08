<?php
/**
 * Supports either:
 * - PHP mail() / server relay (existing production-style setup), or
 * - SMTP via .env for local Windows/XAMPP and other environments.
 */
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

class Mailer
{
    public ?string $lastError = null;

    /**
     * @param list<string> $cc
     */
    public function sendMail(
        string $recipient,
        string $subject,
        string $body,
        array $cc = [],
        string $fromEmail = 'it-helpdesk@cobankiat.com.ph',
        string $fromName = 'AP Payroll Automation System',
        ?string $altBody = null
    ): bool {
        $this->lastError = null;
        $mail = new PHPMailer(true);

        try {
            $this->configureTransport($mail);

            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($recipient);

            if (!empty($cc)) {
                foreach ($cc as $ccEmail) {
                    $ccEmail = trim((string)$ccEmail);
                    if ($ccEmail !== '') {
                        $mail->addCC($ccEmail);
                    }
                }
            }

            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = $subject;
            $mail->Body = $body;
            if ($altBody !== null && $altBody !== '') {
                $mail->AltBody = $altBody;
            }

            $mail->send();
            return true;
        } catch (Exception $e) {
            $this->lastError = $mail->ErrorInfo ?: $e->getMessage();
            return false;
        }
    }

    public function getConfiguredTransport(): string
    {
        $mailer = strtolower(trim((string)$this->env('MAIL_MAILER', '')));
        $host = trim((string)$this->env('MAIL_HOST', ''));

        if ($mailer === 'smtp' || $host !== '') {
            return 'smtp';
        }

        return 'mail';
    }

    public function getTransportDebugSummary(): string
    {
        $transport = $this->getConfiguredTransport();
        if ($transport === 'smtp') {
            $host = trim((string)$this->env('MAIL_HOST', ''));
            $port = (string)$this->env('MAIL_PORT', '587');
            $encryption = strtolower(trim((string)$this->env('MAIL_ENCRYPTION', 'tls')));

            return sprintf(
                'Active transport: SMTP (MAIL_HOST=%s, MAIL_PORT=%s, MAIL_ENCRYPTION=%s).',
                $host !== '' ? $host : '[empty]',
                $port !== '' ? $port : '[empty]',
                $encryption !== '' ? $encryption : '[empty]'
            );
        }

        $loadedIni = (string)(php_ini_loaded_file() ?: '[unknown]');
        $smtpHost = (string)ini_get('SMTP');
        $smtpPort = (string)ini_get('smtp_port');
        $sendmailPath = (string)ini_get('sendmail_path');

        return sprintf(
            'Active transport: PHP mail() because MAIL_HOST/MAIL_MAILER are not set. php.ini=%s, SMTP=%s, smtp_port=%s, sendmail_path=%s.',
            $loadedIni,
            $smtpHost !== '' ? $smtpHost : '[empty]',
            $smtpPort !== '' ? $smtpPort : '[empty]',
            $sendmailPath !== '' ? $sendmailPath : '[empty]'
        );
    }

    private function configureTransport(PHPMailer $mail): void
    {
        if ($this->getConfiguredTransport() !== 'smtp') {
            $mail->isMail();
            return;
        }

        $host = trim((string)$this->env('MAIL_HOST', ''));
        if ($host === '') {
            throw new Exception('SMTP is enabled, but MAIL_HOST is empty.');
        }

        $port = (int)$this->env('MAIL_PORT', 587);
        $username = trim((string)$this->env('MAIL_USERNAME', ''));
        $password = (string)$this->env('MAIL_PASSWORD', '');
        $encryption = strtolower(trim((string)$this->env('MAIL_ENCRYPTION', 'tls')));
        $authValue = $this->env('MAIL_AUTH', null);

        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port > 0 ? $port : 587;
        $mail->SMTPAuth = $authValue !== null
            ? $this->toBool($authValue)
            : ($username !== '' || $password !== '');

        if ($mail->SMTPAuth) {
            $mail->Username = $username;
            $mail->Password = $password;
        }

        if ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls' || $encryption === 'starttls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $timeout = (int)$this->env('MAIL_TIMEOUT', 15);
        if ($timeout > 0) {
            $mail->Timeout = $timeout;
        }
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    private function env(string $key, $default = null)
    {
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return $value;
    }

    /**
     * @param mixed $value
     */
    private function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string)$value));
        return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
    }
}
