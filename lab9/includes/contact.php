<?php

/**
 * Formularz kontaktowy (PokazKontakt, WyslijMailKontakt) oraz prosba o link
 * do resetu hasla administratora (PrzypomnijHaslo).
 */

declare(strict_types=1);

require_once __DIR__ . '/bezpieczenstwo.php';
require_once __DIR__ . '/poczta.php';

/**
 * Sprawdza pola formularza kontaktowego. Nie czyta $_POST i nie ma skutkow ubocznych.
 *
 * Reguly: e-mail wymagany i poprawny (FILTER_VALIDATE_EMAIL), temat 3-120 znakow,
 * tresc 10-2000 znakow (liczone w UTF-8, po trim()).
 *
 * @param mixed $email surowa wartosc pola email (moze byc null lub tablica)
 * @param mixed $temat surowa wartosc pola temat
 * @param mixed $tresc surowa wartosc pola tresc
 * @return array{wartosci: array{email: string, temat: string, tresc: string}, bledy: list<string>}
 *         wartosci - przyciete pola (do ponownego wypelnienia formularza lub wysylki),
 *         bledy - pusta lista, gdy dane sa poprawne
 */
function walidujDaneKontaktu(mixed $email, mixed $temat, mixed $tresc): array
{
    $wynik = [
        'wartosci' => [
            'email' => is_string($email) ? trim($email) : '',
            'temat' => is_string($temat) ? trim($temat) : '',
            'tresc' => is_string($tresc) ? trim($tresc) : '',
        ],
        'bledy' => [],
    ];
    if (!is_string($email) || !is_string($temat) || !is_string($tresc)) {
        $wynik['bledy'][] = 'Nieprawidłowy format przesłanych pól formularza.';
        return $wynik;
    }
    $wartosci = $wynik['wartosci'];
    if ($wartosci['email'] === '' || filter_var($wartosci['email'], FILTER_VALIDATE_EMAIL) === false) {
        $wynik['bledy'][] = 'Podaj poprawny adres e-mail.';
    }
    $dlugoscTematu = mb_strlen($wartosci['temat'], 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        $wynik['bledy'][] = 'Temat musi miec od 3 do 120 znakow.';
    }
    $dlugoscTresci = mb_strlen($wartosci['tresc'], 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        $wynik['bledy'][] = 'Tresc musi miec od 10 do 2000 znakow.';
    }
    return $wynik;
}

/**
 * Obsluguje wysylke formularza kontaktowego (POST index.php?idp=kontakt).
 *
 * Przy GET zwraca pusty stan formularza. Przy POST: sprawdza CSRF (403 + exit),
 * waliduje pola przez walidujDaneKontaktu() (400), limit 30 s (429), wysyla poczte
 * przez wyslijMailSmtp() (503 przy awarii SMTP).
 *
 * @return array{bledy: list<string>, wartosci: array{email: string, temat: string, tresc: string}}
 *         stan do wyswietlenia przez PokazKontakt()
 *
 * Skutek: po udanej wysylce jedna wiadomosc na adres z konfiguracji (Reply-To = e-mail klienta),
 * zapis czasu w sesji i przekierowanie 303 (wzorzec POST/Redirect/GET) - funkcja konczy skrypt.
 */
function WyslijMailKontakt(): array
{
    $stan = [
        'bledy' => [],
        'wartosci' => ['email' => '', 'temat' => '', 'tresc' => ''],
    ];
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return $stan;
    }
    if (!sprawdzTokenCsrfFormularza('csrf_kontakt')) {
        http_response_code(403);
        exit('Błąd 403: Brak lub niepoprawny token CSRF');
    }
    $sprawdzone = walidujDaneKontaktu($_POST['email'] ?? null, $_POST['temat'] ?? null, $_POST['tresc'] ?? null);
    $stan['wartosci'] = $sprawdzone['wartosci'];
    if (!empty($sprawdzone['bledy'])) {
        http_response_code(400);
        $stan['bledy'] = $sprawdzone['bledy'];
        return $stan;
    }
    if (czyLimitCzasuAktywny('limit_kontakt', 30)) {
        http_response_code(429);
        $stan['bledy'][] = 'Zbyt czeste wysylanie wiadmosci. Poczekaj 30 sekund.';
        return $stan;
    }
    $email = $stan['wartosci']['email'];
    $temat = $stan['wartosci']['temat'];
    $tresc = $stan['wartosci']['tresc'];
    $cfg = pobierzKonfiguracjeMail();
    $stalyTematNaglowka = 'Nowa wiadomość z formularza kontaktowego';
    $trescWiadomosci = "Nadawca: {$email}\nTemat klienta: {$temat}\nTreść wiadomości:\n{$tresc}\n";
    if (!wyslijMailSmtp($cfg['to_kontakt'], $stalyTematNaglowka, $trescWiadomosci, $email)) {
        http_response_code(503);
        $stan['bledy'][] = 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj kiedy indziej';
        return $stan;
    }
    zapiszCzasPoprawnejProby('limit_kontakt');
    header('Location: index.php?idp=kontakt&komunikat=wyslano', true, 303);
    exit;
}

/**
 * Wyswietla formularz kontaktowy z bledami i poprzednio wpisanymi wartosciami.
 * Wszystkie wartosci sa kodowane przez htmlspecialchars().
 *
 * @param array $stan wynik WyslijMailKontakt()
 */
function PokazKontakt(array $stan = []): void
{
    $token = pobierzTokenCsrfFormularz('csrf_kontakt');
    $bledy = $stan['bledy'] ?? [];
    $wartosci = $stan['wartosci'] ?? ['email' => '', 'temat' => '', 'tresc' => ''];
    $czyWyslano = (($_GET['komunikat'] ?? null) === 'wyslano');
    ?>
    <section class="sekcjaKontakt">
        <h2>Formularz kontaktowy</h2>
        <?php if ($czyWyslano) : ?>
            <p class="komunikatSukces" role="status">
                Dziekujemy! Twoja wiadomość została wysłana pomyślnie.
            </p>
        <?php endif; ?>
        <?php if (!empty($bledy)) : ?>
            <div class="komunikatBledu" role="alert">
                <ul>
                    <?php foreach ($bledy as $blad) : ?>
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

/**
 * Obsluguje prosbe o link do resetu hasla (POST reset_hasla.php, akcja=prosba).
 *
 * @param PDO $pdoAuth polaczenie z tabela admin_accounts
 * @return array{bledy: list<string>, email: string} stan formularza przy bledzie (400/429)
 *
 * Skutek: dla istniejacego konta zapisuje skrot SHA-256 nowego kodu i czas waznosci (15 min)
 * i wysyla link z kodem na adres konta. Dla nieznanego adresu nic nie wysyla, ale odpowiedz
 * jest ta sama (303) - nie zdradza, czy konto istnieje. 403 przy blednym CSRF, 500 przy bledzie bazy.
 */
function PrzypomnijHaslo(PDO $pdoAuth): array
{
    $stan = [
        'bledy' => [],
        'email' => '',
    ];
    if (!sprawdzTokenCsrfFormularza('csrf_reset')) {
        http_response_code(403);
        exit('Błąd 403: Brak lub nieprawidłowy token CSRF');
    }
    $emailRaw = $_POST['email'] ?? null;
    if (!is_string($emailRaw)) {
        http_response_code(400);
        $stan['bledy'][] = 'Nieprawidłowy format przesłanego adresu e-mail';
        return $stan;
    }
    $email = trim($emailRaw);
    $stan['email'] = $email;
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(400);
        $stan['bledy'][] = 'Podaj poprawny e-mail';
        return $stan;
    }
    if (czyLimitCzasuAktywny('limit_reset', 30)) {
        http_response_code(429);
        $stan['bledy'][] = 'Zbyt czeste prosby o reset hasla';
        return $stan;
    }
    zapiszCzasPoprawnejProby('limit_reset');
    try {
        $stmt = $pdoAuth->prepare(
            'SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $konto = $stmt->fetch();
        if ($konto !== false) {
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
            $linkReset = $cfg['base_url'] . '/reset_hasla.php?token=' . $kod;
            $tresc = "Komuś zapomniało się hasło co? \n Aby ustawić nowe którego już nie zapomnisz \n"
                . $linkReset . "\n Tylko się spreżaj bo masz tylko 15 minut";
            wyslijMailSmtp((string)$konto['email'], 'Reset hasła do panelu CMS', $tresc);
        }
    } catch (PDOException $e) {
        error_log('Błąd serwera podczas resetowania hasła: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd 500: Wystąpił błąd serwera');
    }
    header('Location: reset_hasla.php?komunikat=wyslano', true, 303);
    exit;
}
