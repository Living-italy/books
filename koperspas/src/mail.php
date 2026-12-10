<?php
/*
 * E-mail via SMTP met PHPMailer (mailbox van mijn.host).
 * Met smtp.modus = 'log' wordt de mail alleen in storage/logs/mail.log gezet (om te testen).
 */

use PHPMailer\PHPMailer\PHPMailer;

function stuur_mail(string $aan, string $onderwerp, string $tekst, ?string $html = null): bool
{
    if (config('smtp.modus') === 'log') {
        logboek('mail', "AAN: $aan | ONDERWERP: $onderwerp\n$tekst\n-----");
        return true;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = (string) config('smtp.host');
        $mail->Port       = (int) config('smtp.poort', 465);
        $mail->SMTPAuth   = true;
        $mail->Username   = (string) config('smtp.gebruiker');
        $mail->Password   = (string) config('smtp.wachtwoord');
        $mail->SMTPSecure = config('smtp.beveiliging') === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 15;

        $mail->setFrom((string) config('smtp.van_adres'), (string) config('smtp.van_naam'));
        if (config('smtp.antwoord_adres')) {
            $mail->addReplyTo((string) config('smtp.antwoord_adres'));
        }
        $mail->addAddress($aan);
        if (config('smtp.kopie_naar')) {
            $mail->addBCC((string) config('smtp.kopie_naar'));
        }

        $mail->Subject = $onderwerp;
        if ($html !== null) {
            $mail->isHTML(true);
            $mail->Body    = $html;
            $mail->AltBody = $tekst;
        } else {
            $mail->Body = $tekst;
        }
        $mail->send();
        logboek('mail', "verstuurd naar $aan: $onderwerp");
        return true;
    } catch (Throwable $fout) {
        logboek('fout', 'Mail naar ' . $aan . ' mislukt: ' . $mail->ErrorInfo);
        return false;
    }
}
