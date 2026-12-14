<?php

/**
 * Wspolna wysylka poczty przez SMTP (PHPMailer). Nadawca i adres aplikacji
 * pochodza wylacznie z konfiguracji cfg_mail.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Wczytuje lokalna konfiguracje poczty z cfg_mail.php.
 *
 * @return array{host: string, port: int, from: string, from_name: string, to_kontakt: string, base_url: string}
 */
function pobierzKonfiguracjeMail(): array
{
    require __DIR__ . '/../cfg_mail.php';
    return [
        'host' => (string)$mailSmtpHost,
        'port' => (int)$mailSmtpPort,
        'from' => (string)$mailFrom,
        'from_name' => (string)$mailFromName,
        'to_kontakt' => (string)$mailContact,
        'base_url' => rtrim((string)$appBaseUrl, '/'),
    ];
}

/**
 * Wysyla wiadomosc tekstowa przez serwer SMTP z konfiguracji.
 *
 * @param string      $odbiorca adres odbiorcy (z konfiguracji lub z bazy, nie z formularza)
 * @param string      $temat    temat wiadomosci
 * @param string      $tresc    tresc w zwyklym tekscie (UTF-8)
 * @param string|null $replyTo  opcjonalny, wczesniej zwalidowany adres do odpowiedzi
 * @return bool true, gdy serwer SMTP przyjal wiadomosc; false przy bledzie (zapis do error_log)
 *
 * Skutek: wyslanie jednej wiadomosci e-mail; limit czasu polaczenia 5 s.
 */
function wyslijMailSmtp(string $odbiorca, string $temat, string $tresc, ?string $replyTo = null): bool
{
    $cfg = pobierzKonfiguracjeMail();
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $cfg['host'];
        $mail->Port = $cfg['port'];
        $mail->SMTPAuth = false;
        $mail->SMTPAutoTLS = false;
        $mail->Timeout = 5;
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);
        $mail->setFrom($cfg['from'], $cfg['from_name']);
        $mail->addAddress($odbiorca);
        if ($replyTo !== null && $replyTo !== '') {
            $mail->addReplyTo($replyTo);
        }
        $mail->Subject = $temat;
        $mail->Body = $tresc;
        $mail->send();
        return true;
    } catch (MailerException $e) {
        error_log('Błąd wysyłki SMTP: ' . $mail->ErrorInfo);
        return false;
    }
}
