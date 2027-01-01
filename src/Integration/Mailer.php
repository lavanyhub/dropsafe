<?php

declare(strict_types=1);

namespace DropSafe\Integration;

use PHPMailer\PHPMailer\PHPMailer;

/** SMTP through PHPMailer. Without SMTP settings each message is saved as an .eml file you can open. */
final class Mailer
{
    /** @param array{host:string,port:int,user:string,pass:string,from:string} $smtp */
    public function __construct(private readonly array $smtp, private readonly string $logDir)
    {
    }

    /** @param string|null $unsubscribe set for marketing mail only */
    public function send(string $to, string $subject, string $html, ?string $unsubscribe = null): void
    {
        $mail = new PHPMailer(true);
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($this->smtp['from'], 'Nomara');
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->isHTML();
        $mail->Body = $html;
        $mail->AltBody = trim((string) preg_replace("/\n\s*\n+/", "\n\n", html_entity_decode(strip_tags(
            (string) preg_replace(['#<(style|head)\b.*?</\1>#s', '#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#s'], ['', '$2: $1'], $html)
        ))));
        if ($unsubscribe !== null) {
            $mail->addCustomHeader('List-Unsubscribe', "<$unsubscribe>");
            $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }
        if ($this->smtp['host'] === '') {
            $mail->preSend();
            $name = date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml';
            file_put_contents("$this->logDir/$name", $mail->getSentMIMEMessage());

            return;
        }
        $mail->isSMTP();
        $mail->Host = $this->smtp['host'];
        $mail->Port = $this->smtp['port'];
        $mail->Timeout = 12;
        if ($this->smtp['user'] !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtp['user'];
            $mail->Password = $this->smtp['pass'];
            $mail->SMTPSecure = $this->smtp['port'] === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        }
        $mail->send();
    }
}
