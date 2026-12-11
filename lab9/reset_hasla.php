<?php

declare(strict_types=1);

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/includes/bezpieczenstwo.php';
require_once __DIR__ . '/includes/contact.php';
require_once __DIR__ . '/cfg_auth.php';

uruchomSesje();

/**
 * Sprawdza format kodu z linku resetu: dokladnie 64 znaki szesnastkowe (male litery).
 *
 * @param mixed $wartosc surowa wartosc z $_GET['token'] lub $_POST['token']
 * @return string|null kod albo null, gdy brak pola, zly typ lub zly format
 */
function walidujFormatTokenu(mixed $wartosc): ?string
{
    if (!is_string($wartosc)) {
        return null;
    }
    if (preg_match('/^[0-9a-f]{64}$/D', $wartosc) !== 1) {
        return null;
    }
    return $wartosc;
}

/**
 * Sprawdza nowe haslo: oba pola sa tekstem, sa rowne, min. 12 znakow, max. 72 bajty (bcrypt).
 *
 * @return list<string> lista bledow; pusta, gdy haslo jest poprawne
 */
function walidujNoweHaslo(mixed $haslo1, mixed $haslo2): array
{
    if (!is_string($haslo1) || !is_string($haslo2)) {
        return ['Nieprawidłowy format danych hasła'];
    }
    $bledy = [];
    if (!hash_equals($haslo1, $haslo2)) {
        $bledy[] = 'Wpisane hasła sie rożnią.';
    }
    if (mb_strlen($haslo1, 'UTF-8') < 12) {
        $bledy[] = 'Nowe hasło musi mieć co najmniej 12 znaków.';
    }
    if (strlen($haslo1) > 72) {
        $bledy[] = 'Nowe hasło nie może przekraczać 72 bajtów.';
    }
    return $bledy;
}

/**
 * Ustawia nowe haslo jednym UPDATE, jesli kod jest zgodny i wazny.
 *
 * W jednym zapytaniu: nowy skrot hasla, wyczyszczenie reset_token_hash i reset_expires_at
 * oraz session_version + 1 (wylogowanie wszystkich starych sesji panelu). Warunek WHERE
 * na skrocie kodu i czasie waznosci sprawia, ze kod mozna zuzyc tylko raz - drugi UPDATE
 * nie znajdzie juz wiersza (reset_token_hash = NULL).
 *
 * @param PDO    $pdoAuth polaczenie z admin_accounts
 * @param string $kod     kod z linku (64 hex), w bazie jest tylko jego SHA-256
 * @param string $haslo   nowe, zwalidowane haslo
 * @return bool true, gdy zmieniono dokladnie jeden wiersz
 */
function ustawNoweHaslo(PDO $pdoAuth, string $kod, string $haslo): bool
{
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
        ':nowyHash' => password_hash($haslo, PASSWORD_DEFAULT),
        ':tokenHash' => hash('sha256', $kod),
    ]);
    return $stmt->rowCount() === 1;
}

$widok = 'prosba';
$bledy = [];
$emailWartosc = '';
$tokenDoFormularza = '';
$komunikatInfo = '';
$bladLinku = 'Link do resetu hasła jest niepoprawny, został już użyty lub wygasł';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcja = $_POST['akcja'] ?? '';
    if (!is_string($akcja)) {
        $akcja = '';
    }
    if ($akcja === 'prosba') {
        $wynik = PrzypomnijHaslo($pdoAuth);
        $bledy = $wynik['bledy'];
        $emailWartosc = $wynik['email'];
        $widok = 'prosba';
    } elseif ($akcja === 'zmien_haslo') {
        if (!sprawdzTokenCsrfFormularza('csrf_reset')) {
            http_response_code(403);
            exit('Błąd 403: Brak lub niepoprawny CSRF');
        }
        $token = walidujFormatTokenu($_POST['token'] ?? null);
        if ($token === null) {
            http_response_code(400);
            $widok = 'blad_linku';
            $bledy[] = $bladLinku;
        } else {
            $bledy = walidujNoweHaslo($_POST['haslo1'] ?? null, $_POST['haslo2'] ?? null);
            if (!empty($bledy)) {
                http_response_code(400);
                $widok = 'nowe_haslo';
                $tokenDoFormularza = $token;
            } else {
                try {
                    $czyZmieniono = ustawNoweHaslo($pdoAuth, $token, (string)$_POST['haslo1']);
                } catch (PDOException $e) {
                    error_log('Błąd bazy danych: ' . $e->getMessage());
                    http_response_code(500);
                    exit('Błąd 500: Wystąpił błąd serwera');
                }
                if ($czyZmieniono) {
                    header('Location: admin/admin.php?komunikat=haslo_zmienione', true, 303);
                    exit;
                }
                http_response_code(400);
                $widok = 'blad_linku';
                $bledy[] = $bladLinku;
            }
        }
    } else {
        if (!sprawdzTokenCsrfFormularza('csrf_reset')) {
            http_response_code(403);
            exit('Błąd 403: Brak lub nieprawidłowy token CSRF.');
        }
        http_response_code(400);
        exit('Błąd 400: Nieznana akcja formularza.');
    }
} else {
    if (isset($_GET['token'])) {
        // GET tylko SPRAWDZA kod (SELECT) i pokazuje formularz - niczego nie zapisuje.
        // Link moga otworzyc automatycznie np. skanery poczty lub podglad linkow w komunikatorze;
        // gdyby GET zuzywal kod, administrator dostalby niewazny link, zanim sam go kliknie.
        // Kod zuzywa dopiero POST z formularza (z tokenem CSRF) w ustawNoweHaslo().
        $token = walidujFormatTokenu($_GET['token']);
        $rekord = false;
        if ($token !== null) {
            try {
                $stmt = $pdoAuth->prepare(
                    'SELECT id FROM admin_accounts
                     WHERE reset_token_hash = :tokenHash
                     AND reset_expires_at > UTC_TIMESTAMP()
                     LIMIT 1'
                );
                $stmt->execute([':tokenHash' => hash('sha256', $token)]);
                $rekord = $stmt->fetch();
            } catch (PDOException $e) {
                error_log('Błąd bazy danych: ' . $e->getMessage());
                http_response_code(500);
                exit('Błąd 500: Wystąpił błąd serwera.');
            }
        }
        if ($rekord === false) {
            http_response_code(400);
            $widok = 'blad_linku';
            $bledy[] = $bladLinku;
        } else {
            $widok = 'nowe_haslo';
            $tokenDoFormularza = $token;
        }
    } elseif (($_GET['komunikat'] ?? null) === 'wyslano') {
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
        <footer>wersja v1.8 Panel sterowania CMS</footer>
    </body>
</html>