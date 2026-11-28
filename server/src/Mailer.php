<?php
declare(strict_types=1);

namespace KK;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Versand von Text-E-Mails. Ein Fehler beim Versand bricht nie den Ablauf ab
 * (Anmeldung/Zahlung sind dann trotzdem gespeichert) – er wird nur geloggt.
 * transport 'memory' sammelt die Mails in Mailer::$sent (für Tests).
 */
final class Mailer
{
    /** @var list<array{to:string,subject:string,body:string,replyTo:?string}> */
    public static array $sent = [];

    public static function owner(): string
    {
        return (string) Config::get('mail.owner');
    }

    public static function send(string $to, string $subject, string $body, ?string $replyTo = null): bool
    {
        $transport = Config::get('mail.transport', 'smtp');
        if ($transport === 'memory') {
            self::$sent[] = compact('to', 'subject', 'body', 'replyTo');
            return true;
        }
        if ($transport === 'log') {
            error_log("[kk mail] to={$to} subject={$subject}\n{$body}");
            return true;
        }

        try {
            $m = new PHPMailer(true);
            $m->CharSet = PHPMailer::CHARSET_UTF8;
            if ($transport === 'smtp') {
                $m->isSMTP();
                $m->Host = (string) Config::get('mail.host');
                $m->Port = (int) Config::get('mail.port', 587);
                $secure = (string) Config::get('mail.secure', 'tls');
                $m->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($secure === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : '');
                $m->SMTPAutoTLS = $secure !== '';
                $user = (string) Config::get('mail.user', '');
                if ($user !== '') {
                    $m->SMTPAuth = true;
                    $m->Username = $user;
                    $m->Password = (string) Config::get('mail.pass', '');
                }
            } else {
                $m->isMail();
            }
            $m->setFrom((string) Config::get('mail.from'), (string) Config::get('mail.from_name', ''));
            $m->addAddress($to);
            if ($replyTo !== null) {
                $m->addReplyTo($replyTo);
            }
            $m->Subject = $subject;
            $m->Body = $body;
            $m->isHTML(false);
            $m->send();
            return true;
        } catch (\Throwable $e) {
            error_log('[kk mail] Versand an ' . $to . ' fehlgeschlagen: ' . $e->getMessage());
            return false;
        }
    }
}
