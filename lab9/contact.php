<?php
    declare(strict_types=1);
    require_once __DIR__.'/vendor/autoload.php';

    use PHPMailer\PHPMailer\Exception as MailerException;
    use PHPMailer\PHPMailer\PHPMailer;

    function pobierzKonfiguracjeMail(): array{
        require __DIR__.'/cfg_mail.php';
        return [
            'host'       => (string)$mailSmtpHost,
            'port'       => (int)$mailSmtpPort,
            'from'       => (string)$mailFrom,
            'from_name'  => (string)$mailFromName,
            'to_kontakt' => (string)$mailContact,
            'base_url'   => rtrim((string)$appBaseUrl, '/'),
        ];
    }
    function wyslijMailSmtp( string $odbiorca, string $temat, string $tresc, ?string $replyTo = null): bool {
        $cfg = pobierzKonfiguracjeMail();
        $mail = new PHPMailer(true);
        try{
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
            if($replyTo !== null && $replyTo !== ''){
                $mail->addReplyTo($replyTo);
            }
            $mail->Subject = $temat;
            $mail->Body = $tresc;
            $mail->send();
            return true;
        }
        catch (MailerException $e){
            error_log('Błąd wysyłki SMTP: '.$mail->ErrorInfo);
            return false;
        }
    }
    function pobierzTokenCsrfFormularz(string $kluczSesji): string{
        if(empty($_SESSION[$kluczSesji]) || !is_string($_SESSION[$kluczSesji])){
            $_SESSION[$kluczSesji] = bin2hex(random_bytes(32));
        }
        return $_SESSION[$kluczSesji];
    }
    function sprawdzTokenCsrfFormularza(string $kluczSesji): bool{
        $wyslany = $_POST['csrf_token'] ?? null;
        $wSesji = $_SESSION[$kluczSesji] ?? null;
        if(!is_string($wyslany) || !is_string($wSesji)){
            return false;
        }
        return hash_equals($wSesji, $wyslany);
    }
    function czyLimitCzasuAktywy(string $kluczSesji, int $sekundy = 30): bool{
        $ostatnio = $_SESSION[$kluczSesji] ?? null;
        if(!is_int($ostatnio)){
            return false;
        }
        return (time() - $ostatnio) < $sekundy;
    }
    function zapiszCzasPoprawnejProby(string $kluczSesji): void{
        $_SESSION[$kluczSesji] = time();
    }
    function WyslijMailKontakt(): array{
        $stan = [
            'bledy'    => [],
            'wartosci' => [
            'email' => '',
            'temat' => '',
            'tresc' => '',
            ],
        ];
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            return $stan;
        }
        if (!sprawdzTokenCsrfFormularza('csrf_kontakt')){
            http_response_code(403);
            exit('Błąd 403: Brak lub niepoprawny token CSRF');
        }
        $emailRaw = $_POST['email'] ?? null;
        $tematRaw = $_POST['temat'] ?? null;
        $trescRaw = $_POST['tresc'] ?? null;
        $stan['wartosci'] = [
            'email' => is_string($emailRaw) ? trim($emailRaw) : '',
            'temat' => is_string($tematRaw) ? trim($tematRaw) : '',
            'tresc' => is_string($trescRaw) ? trim($trescRaw) : '',
        ];
        if(!is_string($emailRaw) || !is_string($tematRaw) || !is_string($trescRaw)){
            http_response_code(400);
            $stan['bledy'][] = 'Nieprawidłowy format przesłanych pól formularza.';
            return $stan;
        }
        $email = $stan['wartosci']['email'];
        $temat = $stan['wartosci']['temat'];
        $tresc = $stan['wartosci']['tresc'];
        if($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false){
            $stan['bledy'][] = 'Podaj poprawny adres e-mail.';
        }
        $dlugoscTematu = mb_strlen($temat, 'UTF-8');
        if($dlugoscTematu < 3 || $dlugoscTematu > 120){
            $stan['bledy'][] = 'Temat musi miec od 3 do 120 znakow.';
        }
        $dlugoscTresci = mb_strlen($tresc, 'UTF-8');
        if($dlugoscTresci < 10 || $dlugoscTresci > 2000){
            $stan['bledy'][] = "Tresc musi miec od 10 do 2000 znakow.";
        }
        if(!empty($stan['bledy'])){
            http_response_code(400);
            return $stan;
        }
        if(czyLimitCzasuAktywy('limit_kontakt', 30)){
            http_response_code(429);
            $stan['bledy'][] = 'Zbyt czeste wysylanie wiadmosci. Poczekaj 30 sekund.';
            return $stan;
        }
        $cfg = pobierzKonfiguracjeMail();
        $stalyTematNaglowka = 'Nowa wiadomość z formularza kontaktowego';
        $trescWiadomosci = "Nadawca: {$email}\nTemat klienta: {$temat}\nTreść wiadomości:\n{$tresc}\n";
        $wyslano = wyslijMailSmtp($cfg['to_kontakt'], $stalyTematNaglowka, $trescWiadomosci, $email);
        if(!$wyslano){
            http_response_code(503);
            $stan['bledy'][] = 'Usługa pocztowa jest chwilow niedostępna. Spróuj kiedy indziej';
            return $stan;
        }
        zapiszCzasPoprawnejProby('limit_kontakt');
        header('Location: index.php?idp=kontakt&komunikat=wyslano', true, 303);
        exit;
    }
    function PokazKontakt(array $stan = []): void{
        $token = pobierzTokenCsrfFormularz('csrf_kontakt');
        $bledy = $stan['bledy'] ?? [];
        $wartosci = $stan['wartosci'] ?? [
            'email' => '',
            'temat' => '',
            'tresc' => '',
        ];
        $czyWyslano = (isset($_GET['komunikat']) && is_string($_GET['komunikat']) && $_GET['komunikat'] === 'wyslano');
        ?>
        <section class="sekcjaKontakt">
            <h2>Formularz kontaktowy</h2>
            <?php if ($czyWyslano): ?>
                <p class="komunikatSukces" role="status">
                    Dziekujemy! Twoja wiadomość została wysłana pomyślnie.
                </p>
            <?php endif; ?>
            <?php if(!empty($bledy)): ?>
                <div class="komunikatBledu" role="alert">
                    <ul>
                        <?php foreach($bledy as $blad): ?>
                            <li><?= htmlspecialchars((string)$blad, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form method="post" action="index.php?idp=kontakt" class="formularzKontakt">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <div class="poleFormularza">
                    <label for="kontakt_email">Twoj adres e-mail: </label>
                    <input type="email" id="kontakt_email" name="email" required value="<?= htmlspecialchars((string)$wartosci['email'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="poleFormularza">
                    <label for="kontakt_temat">Temat (3-120 znaków)</label>
                    <input type="text" id="kontakt_temat" name="temat" minlength="3" maxlength="120" required value="<?= htmlspecialchars((string)$wartosci['temat'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="poleFormularza">
                    <label for="kontakt_tresc">Tresc wiadomości (10-2000 znaków)</label>
                    <textarea id="kontakt_tresc" name="tresc" rows="6" minlength="10" maxlength="2000" required><?= htmlspecialchars((string)$wartosci['tresc'], ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <button type="submit">Wyślij wiadomość</button>
            </form>
        </section>
        <?php
    }
    function PrzypomnijHaslo(PDO $pdoAuth): array {
        $stan = [
            'bledy' => [],
            'email' => '',
        ];
        if(!sprawdzTokenCsrfFormularza('csrf_reset')){
            http_response_code(403);
            exit('Błąd 403: Brak lub nieprawidłowy token CSRF');
        }
        $emailRaw = $_POST['email'] ?? null;
        if(!is_string($emailRaw)){
            http_response_code(400);
            $stan['bledy'][] = 'Nieprawidłowy format przesłanego adresu e-mail';
            return $stan;
        }
        $email = trim($emailRaw);
        $stan['email'] = $email;
        if($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false){
            http_response_code(400);
            $stan['bledy'][] = 'Podaj poprawny e-mail';
            return $stan;
        }
        if(czyLimitCzasuAktywy('limit_reset', 30)){
            http_response_code(429);
            $stan['bledy'][] = 'Zbyt czeste prosby o reset hasla';
            return $stan;
        }
        zapiszCzasPoprawnejProby('limit_reset');
        try{
            $stmt = $pdoAuth->prepare(
                'SELECT id, email FROM admin_accounts WHERE email = :email'
            );
            $stmt->execute([':email' => $email]);
            $konto = $stmt->fetch();
            if($konto !== false){
                $kod = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $kod);
                $stmtUpd = $pdoAuth->prepare(
                    'UPDATE admin_accounts
                     SET reset_token_hash = :tokenHash,
                         reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
                     WHERE id = :id'
                );
                $stmtUpd->execute([
                    ':tokenHash' => $tokenHash,
                    ':id' => (int)$konto['id'],
                ]);
                $cfg = pobierzKonfiguracjeMail();
                $linkReset = $cfg['base_url'].'/reset_hasla.php?token='.$kod;
                $tresc = "Komuś zapomniało się hasło co? \n Aby ustawić nowe którego już nie zapomnisz \n".$linkReset."\n Tylko się spreżaj bo masz tylko 15 minut";
                wyslijMailSmtp((string)$konto['email'], 'Reset hasła do panelu CMS', $tresc);
            }
        }
        catch(PDOException $e){
            error_log('Błąd serwera podczas resetowania hasła: '.$e->getMessage());
            http_response_code(500);
            exit('Błąd 500: Wystąpił błąd serwera');
        }
        header('Location: reset_hasla.php?komunikat=wyslano', true, 303);
        exit;
    }
?>