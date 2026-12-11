<?php
    declare(strict_types=1);
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    if(session_status() === PHP_SESSION_NONE){
        $httpCheck = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $httpCheck,
        ]);
        session_start();
    }
    require_once __DIR__.'/cfg_auth.php';
    require_once __DIR__.'/contact.php';
    function walidujFormatTokenu(mixed $wartosc): ?string{
        if(!is_string($wartosc)){
            return null;
        }
        if(preg_match('/^[0-9a-f]{64}$/D', $wartosc) !== 1){
            return null;
        }
        return $wartosc;
    }
    $widok = 'prosba';
    $bledy = [];
    $emailWartosc = '';
    $tokenDoFormularza = '';
    $komunikatInfo = '';
    if($_SERVER['REQUEST_METHOD'] === 'POST'){
        $akcja = $_POST['akcja'] ?? '';
        if($akcja === 'prosba'){
            $wynik = PrzypomnijHaslo($pdoAuth);
            $bledy = $wynik['bledy'];
            $emailWartosc = $wynik['email'];
            $widok = 'prosba';
        }
        elseif($akcja === 'zmien_haslo'){
            if(!sprawdzTokenCsrfFormularza('csrf_reset')){
                http_response_code(403);
                exit('Błąd 403: Brak lub niepoprawny CSRF');
            }
            $token = walidujFormatTokenu($_POST['token'] ?? null);
            if($token === null){
                http_response_code(400);
                $widok = 'blad_linku';
                $bledy[] = 'Link do resetu hasła jest niepoprawny, został już użyty lub wygasł';
            }
            else{
                $haslo1 = $_POST['haslo1'] ?? null;
                $haslo2 = $_POST['haslo2'] ?? null;
                if(!is_string($haslo1) || !is_string($haslo2)){
                    $bledy[] = 'Nieprawidłowy format danych hasła';
                }
                else{
                    if(!hash_equals($haslo1, $haslo2)){
                        $bledy[] = 'Wpisane hasła sie rożnią.';
                    }
                    if(mb_strlen($haslo1, 'UTF-8') < 12){
                        $bledy[] = 'Nowe hasło musi mieć co najmniej.';
                    }
                    if(strlen($haslo1) > 72){
                        $bledy[] = 'Nowe hasło nie może przekraczać 72 bajtów.';
                    }
                }
                if(!empty($bledy)){
                    http_response_code(400);
                    $widok = 'nowe_haslo';
                    $tokenDoFormularza = $token;
                }
                else{
                    $nowyHash = password_hash($haslo1, PASSWORD_DEFAULT);
                    $tokenHash = hash('sha256', $token);
                    try{
                        $stmt = $pdoAuth->prepare(
                            'UPDATE admin_accounts
                             SET password_hash = :nowyHash,
                                 reset_token_hash = NULL,
                                 reset_expires_at = NULL,
                                 session_version = session_version + 1
                             WHERE reset_token_hash = :tokenHash
                             AND reset_expires_at > UTC_TIMESTAMP()'
                        );
                        $stmt->execute([
                            ':nowyHash' => $nowyHash,
                            ':tokenHash' => $tokenHash,
                        ]);
                        $zmienioneWiersze = $stmt->rowCount();
                    }
                    catch(PDOException $e){
                        error_log('Błąd bazy danych'.$e->getMessage());
                        http_response_code(500);
                        exit('Błąd 500: Wystąpił błąd serwera');
                    }
                    if($zmienioneWiersze === 1){
                        header('Location: admin/admin.php?komunikat=haslo_zmienione', true, 303);
                        exit;    
                    }
                    http_response_code(400);
                    $widok = 'blad_linku';
                    $bledy[] = 'Link do resetu hasla jest niepoprawny lub zotał już użyty lub wygasł';
                }
            }
        }
        else
        {
            if (!sprawdzTokenCsrfFormularza('csrf_reset')) {
                http_response_code(403);
                exit('Błąd 403: Brak lub nieprawidłowy token CSRF.');
            }
            http_response_code(400);
            exit('Błąd 400: Nieznana akcja formularza.');
        }
    }
    else{
        if(isset($_GET['token'])){
            $token = walidujFormatTokenu($_GET['token']);
            if($token === null){
                http_response_code(400);
                $widok = 'blad_linku';
                $bledy[] = 'Link do resetu hasla jest niepoprawny, zotał użyty lub wygasł';
            }
            else{
                $tokenHash = hash('sha256', $token);
                try{
                    $stmt = $pdoAuth->prepare(
                        'SELECT id FROM admin_accounts
                         WHERE reset_token_hash = :tokenHash
                         AND reset_expires_at > UTC_TIMESTAMP()'
                    );
                    $stmt->execute([':tokenHash' => $tokenHash]);
                    $rekord = $stmt->fetch();
                }
                catch(PDOException $e){
                    error_log('Błąd bazy danych' . $e->getMessage());
                    http_response_code(500);
                    exit('Błąd 500: Wystąpił błąd serwera.');
                }
                if($rekord === false){
                    http_response_code(400);
                    $widok = 'blad_linku';
                    $bledy[] = 'Link do resetu hasla jest niepoprawny, został już użyty lub wygasł';
                }
                else{
                    $widok = 'nowe_haslo';
                    $tokenDoFormularza = $token;
                }
            }
        }
        elseif(isset($_GET['komunikat']) && is_string($_GET['komunikat']) && $_GET['komunikat'] === 'wyslano'){
            $komunikatInfo = 'Jesli adres nalezy do konta, sprawdz poczte';
        }
    }
    $csrfToken = pobierzTokenCsrfFormularz('csrf_reset');
?>
<!DOCTYPE html>
<html lang="pl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Resetowanie hasła</title>
        <link rel="stylesheet" href="css/style.css">
    </head>
    <body>
        <main class="kontenerAdmin">
            <h1>Odzyskiwanie dostepu do panelu CMS</h1>
            <?php if($komunikatInfo !== ''): ?>
                <p class="komunikatSukces" role="status">
                    <?= htmlspecialchars($komunikatInfo, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>
            <?php if(!empty($bledy)): ?>
                <div class="komunikatBledu" role="alert">
                    <ul>
                        <?php foreach($bledy as $blad): ?>
                            <li><?= htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if($widok === 'prosba'): ?>
                <form method="post" action="reset_hasla.php" class="formularzAdmin">
                    <input type="hidden" name="akcja" value="prosba">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="poleFormularza">
                        <label for="reset_email">Adres e-mail do konta administratora: </label>
                        <input type="email" id="reset_email" name="email" required autocomplete="email" value="<?= htmlspecialchars($emailWartosc, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <button type="submit">Wyslij link do zmiany hasła</button>
                </form>
            <?php elseif($widok === 'nowe_haslo'): ?>
                <form method="post" action="reset_hasla.php" class="formularzAdmin">
                    <input type="hidden" name="akcja" value="zmien_haslo">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($tokenDoFormularza, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="poleFormularza">
                        <label for="haslo1">Nowe hasło (min. 12 znaków i max. 72 bajty)</label>
                        <input type="password" id="haslo1" name="haslo1" minlength="12" required autocomplete="new-password">
                    </div>
                    <div class="poleFormularza">
                        <label for="haslo2">Powtórz swoje nowe hasło</label>
                        <input type="password" id="haslo2" name="haslo2" minlength="12" required autocomplete="new-password">
                    </div>
                    <button type="submit">Ustaw nowe haslo</button>
                </form>
            <?php else: ?>
                <p><a href="reset_hasla.php">Poproś o nowy link do resetu hasła</a></p>
            <?php endif; ?>
            <p><a href="admin/admin.php">Wroc do logowania dla admina</a></p>
        </main>
        <footer>wersja v1.7 Panel sterowania CMS</footer>
    </body>
</html>