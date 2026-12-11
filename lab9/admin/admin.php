<?php

/**
 * Panel CMS: logowanie administratora oraz lista, dodawanie, edycja i usuwanie podstron.
 *
 * Kolejnosc: funkcje -> obsluga POST (zapisy, kazdy z CSRF) -> wybor widoku GET -> HTML.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/bezpieczenstwo.php';

uruchomSesje();

require_once __DIR__ . '/cfg_admin.php';
require_once __DIR__ . '/../cfg_auth.php';

const KLUCZ_CSRF_ADMIN = 'csrf_admin';

/**
 * Usuwa z sesji wylacznie dane logowania panelu i token CSRF panelu.
 * Pozostale dane sesji (np. ostatni_wybor z katalogu lab4.php) zostaja.
 */
function wyczyscSesjePanelu(): void
{
    unset(
        $_SESSION['admin_zalogowany'],
        $_SESSION['admin_id'],
        $_SESSION['admin_session_version'],
        $_SESSION[KLUCZ_CSRF_ADMIN]
    );
}

/**
 * Jedno miejsce sprawdzania dostepu do panelu: stan zalogowania w sesji
 * i zgodnosc session_version z baza.
 *
 * @param PDO $pdoAuth polaczenie z tabela admin_accounts
 * @return bool true, gdy sesja nalezy do istniejacego konta i wersja sesji jest aktualna
 *
 * Skutek: gdy wersja w bazie jest inna (np. po resecie hasla), czysci sesje panelu
 * przez wyczyscSesjePanelu(); przy bledzie bazy konczy skrypt kodem 500.
 */
function sprawdzSesjeAdmina(PDO $pdoAuth): bool
{
    $czyZalogowany = ($_SESSION['admin_zalogowany'] ?? null) === true;
    $adminId = $_SESSION['admin_id'] ?? null;
    $wersjaSesji = $_SESSION['admin_session_version'] ?? null;
    if (!$czyZalogowany || !is_int($adminId) || !is_int($wersjaSesji)) {
        return false;
    }
    try {
        $stmt = $pdoAuth->prepare(
            'SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $adminId]);
        $konto = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('Błąd weryfikacji sesji administratora: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd 500: Błąd serwera');
    }
    if ($konto === false || (int)$konto['session_version'] !== $wersjaSesji) {
        wyczyscSesjePanelu();
        return false;
    }
    return true;
}

/**
 * Wymaga aktualnej sesji administratora przed chronionym zapisem; inaczej 403 i koniec skryptu.
 */
function wymagajSesjiAdmina(PDO $pdoAuth): void
{
    if (!sprawdzSesjeAdmina($pdoAuth)) {
        http_response_code(403);
        exit('Błąd 403: Brak dostępu');
    }
}

/**
 * Pobiera podstrone po kluczu glownym id (najwyzej jeden wiersz, LIMIT 1).
 * Wspolne dla widokow i zapisow edycji oraz usuwania.
 *
 * @return array{id: int, alias: string, page_title: string, page_content: string, status: int}
 *         rekord; przy braku konczy skrypt kodem 404, przy bledzie bazy kodem 500
 */
function pobierzPodstronePoId(PDO $pdo, int $id): array
{
    try {
        $stmt = $pdo->prepare(
            'SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $rekord = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('Błąd odczytu podstrony: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd 500: Nie udało się wczytać podstrony');
    }
    if ($rekord === false) {
        http_response_code(404);
        exit('Błąd 404: Podstrona o podanym ID nie istnieje.');
    }
    return $rekord;
}

/**
 * Oczyszcza HTML z CMS przez HTML Purifier (biala lista tagow, iframe tylko YouTube/Vimeo).
 */
function oczyscHtml(string $brudnyHtml): string
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('Cache.DefinitionImpl', null);
    $config->set('Attr.EnableID', true);
    $config->set('HTML.SafeIframe', true);
    $config->set(
        'URI.SafeIframeRegexp',
        '%^(https?:)?//(www\.youtube\.com/embed/|www\.youtube-nocookie\.com/embed/|player\.vimeo\.com/video/)%'
    );
    $config->set(
        'HTML.Allowed',
        'p[class|id],br,strong,em,b,i,u,h1[class|id],h2[class|id],h3[class|id],h4[class|id],'
        . 'ul[class|id],ol[class|id],li[class|id],a[href|title|class|id],'
        . 'img[src|alt|width|height|class|id],div[class|id],span[class|id],'
        . 'table[class|id],thead,tbody,tr[class|id],th[class|id],td[class|id],'
        . 'blockquote[class|id],hr,iframe[src|width|height|frameborder|title|class|id]'
    );
    $purifier = new HTMLPurifier($config);
    return $purifier->purify($brudnyHtml);
}

/** Zwraca dodatnie id (tylko cyfry, bez zera na poczatku) albo null. */
function walidujId(mixed $wartosc): ?int
{
    if (!is_string($wartosc) || preg_match('/^[1-9][0-9]{0,9}$/D', $wartosc) !== 1) {
        return null;
    }
    $id = (int)$wartosc;
    return ($id > 0 && $id <= 4294967295) ? $id : null;
}

/** Zwraca przyciety tytul 1-255 znakow albo null. */
function walidujTytul(mixed $wartosc): ?string
{
    if (!is_string($wartosc)) {
        return null;
    }
    $tytul = trim($wartosc);
    $dlugosc = mb_strlen($tytul, 'UTF-8');
    if ($dlugosc < 1 || $dlugosc > 255) {
        return null;
    }
    return $tytul;
}

/** Zwraca tresc oczyszczona przez HTML Purifier (niepusta, max 60000 bajtow) albo null. */
function walidujTresc(mixed $wartosc): ?string
{
    if (!is_string($wartosc)) {
        return null;
    }
    $oczyszczona = trim(oczyscHtml($wartosc));
    if ($oczyszczona === '' || strlen($oczyszczona) > 60000) {
        return null;
    }
    return $oczyszczona;
}

/** Brak pola status = szkic (0), status = '1' = opublikowana (1), inna wartosc = null. */
function walidujStatus(array $post): ?int
{
    if (!array_key_exists('status', $post)) {
        return 0;
    }
    if ($post['status'] === '1') {
        return 1;
    }
    return null;
}

/** Zwraca alias zgodny ze wzorcem ^[a-z0-9-]{1,20}$ albo null. */
function walidujAlias(mixed $wartosc): ?string
{
    if (!is_string($wartosc) || preg_match('/^[a-z0-9-]{1,20}$/D', $wartosc) !== 1) {
        return null;
    }
    return $wartosc;
}

/**
 * Loguje administratora; przy sukcesie regeneruje id sesji i przekierowuje (303).
 *
 * @return string komunikat bledu logowania (pusty, gdy brak danych do sprawdzenia)
 */
function zalogujAdmina(PDO $pdoAuth): string
{
    $login = $_POST['login'] ?? null;
    $haslo = $_POST['haslo'] ?? null;
    if (!is_string($login) || !is_string($haslo)) {
        http_response_code(400);
        exit('Błąd 400: Niepoprawny format żądania.');
    }
    $login = trim($login);
    if ($login !== '' && $haslo !== '') {
        try {
            $stmt = $pdoAuth->prepare(
                'SELECT id, password_hash, session_version
                 FROM admin_accounts
                 WHERE login = :login
                 LIMIT 1'
            );
            $stmt->execute([':login' => $login]);
            $konto = $stmt->fetch();
        } catch (PDOException $e) {
            error_log('Błąd logowania administratora: ' . $e->getMessage());
            http_response_code(500);
            exit('Błąd 500: Wystąpił błąd serwera');
        }
        if ($konto !== false && password_verify($haslo, (string)$konto['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_zalogowany'] = true;
            $_SESSION['admin_id'] = (int)$konto['id'];
            $_SESSION['admin_session_version'] = (int)$konto['session_version'];
            $_SESSION[KLUCZ_CSRF_ADMIN] = bin2hex(random_bytes(32));
            header('Location: admin.php', true, 303);
            exit;
        }
    }
    return 'Nieprawidłowy login lub hasło';
}

/** Zapis edycji podstrony (POST akcja=edytuj). Konczy skrypt: 303 / 400 / 404 / 409 / 500. */
function zapiszEdycjePodstrony(PDO $pdoAdmin): void
{
    $id = walidujId($_POST['id'] ?? null);
    $tytul = walidujTytul($_POST['tytul'] ?? null);
    $tresc = walidujTresc($_POST['tresc'] ?? null);
    $status = walidujStatus($_POST);
    if ($id === null || $tytul === null || $tresc === null || $status === null) {
        http_response_code(400);
        exit('Błąd 400: Nieprawidłowe dane formularza edycji');
    }
    $istniejaca = pobierzPodstronePoId($pdoAdmin, $id);
    if ($istniejaca['alias'] === 'glowna' && $status === 0) {
        http_response_code(409);
        exit('Błąd 409: Strony głownej nie wolno ruszać!!!');
    }
    try {
        $stmt = $pdoAdmin->prepare(
            'UPDATE page_list
             SET page_title = :tytul, page_content = :tresc, status = :status
             WHERE id = :id'
        );
        $stmt->execute([
            ':tytul' => $tytul,
            ':tresc' => $tresc,
            ':status' => $status,
            ':id' => $id,
        ]);
    } catch (PDOException $e) {
        error_log('Błąd edycji podstrony: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd 500: Wystąpił błąd serwera podczas zapisu.');
    }
    header('Location: admin.php?komunikat=zapisano', true, 303);
    exit;
}

/** Dodanie podstrony (POST akcja=dodaj). Konczy skrypt: 303 / 400 / 409 (alias zajety) / 500. */
function zapiszNowaPodstrone(PDO $pdoAdmin): void
{
    $alias = walidujAlias($_POST['alias'] ?? null);
    $tytul = walidujTytul($_POST['tytul'] ?? null);
    $tresc = walidujTresc($_POST['tresc'] ?? null);
    $status = walidujStatus($_POST);
    if ($alias === null || $tytul === null || $tresc === null || $status === null) {
        http_response_code(400);
        exit('Błąd 400: Nieprawidłowe dane formularza dodawania.');
    }
    try {
        $stmt = $pdoAdmin->prepare(
            'INSERT INTO page_list (alias, page_title, page_content, status)
             VALUES (:alias, :tytul, :tresc, :status)'
        );
        $stmt->execute([
            ':alias' => $alias,
            ':tytul' => $tytul,
            ':tresc' => $tresc,
            ':status' => $status,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' && (int)($e->errorInfo[1] ?? 0) === 1062) {
            http_response_code(409);
            exit('Błąd 409: Podstrona o takim aliasie juz istnieje');
        }
        error_log('Błąd dodawania podstrony: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd 500: Wystapił błąd serwera podczas dodawania');
    }
    header('Location: admin.php?komunikat=dodano', true, 303);
    exit;
}

/** Usuniecie podstrony (POST akcja=usun). Konczy skrypt: 303 / 400 / 404 / 409 (glowna) / 500. */
function usunPodstronePoId(PDO $pdoAdmin): void
{
    $id = walidujId($_POST['id'] ?? null);
    if ($id === null) {
        http_response_code(400);
        exit('Błąd 400: Nieprawidłowe ID podstrony do usunięcia');
    }
    $istniejaca = pobierzPodstronePoId($pdoAdmin, $id);
    if ($istniejaca['alias'] === 'glowna') {
        http_response_code(409);
        exit('Błąd 409: Strony glownej nie wolno usuwać.');
    }
    try {
        $stmt = $pdoAdmin->prepare('DELETE FROM page_list WHERE id = :id');
        $stmt->execute([':id' => $id]);
    } catch (PDOException $e) {
        error_log('Błąd usuwania podstrony: ' . $e->getMessage());
        http_response_code(500);
        exit('Błąd 500: Wystąpił błąd serwera podczas usuwania');
    }
    header('Location: admin.php?komunikat=usunieto', true, 303);
    exit;
}

function pobierzKomunikatGet(): string
{
    $kod = $_GET['komunikat'] ?? '';
    if (!is_string($kod)) {
        return '';
    }
    $dozwoloneKomunikaty = [
        'wylogowano' => 'Zostałeś wylogowany',
        'zapisano' => 'Zmiana została zapisana',
        'dodano' => 'Nowa podstrona została dodana',
        'usunieto' => 'Podstrona została usunięta',
        'haslo_zmienione' => 'Hasło zostało zmienione',
    ];
    return $dozwoloneKomunikaty[$kod] ?? '';
}

function FormularzLogowania(string $blad = ''): void
{
    $token = pobierzTokenCsrfFormularz(KLUCZ_CSRF_ADMIN);
    ?>
    <section class="panelLogowania">
        <h1>Logowanie do panelu CMS</h1>
        <?php if ($blad !== '') : ?>
            <p class="komunikatBledu" role="alert">
                <?= htmlspecialchars($blad, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>
        <form method="post" action="admin.php" class="formularzAdmin">
            <input type="hidden" name="akcja" value="loguj">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <div class="poleFormularza">
                <label for="login">Login:</label>
                <input type="text" id="login" name="login" required autocomplete="username">
            </div>
            <div class="poleFormularza">
                <label for="haslo">Hasło</label>
                <input type="password" id="haslo" name="haslo" required autocomplete="current-password">
            </div>
            <button type="submit">Zaloguj</button>
            <p class="linkResetujHaslo">
                <a href="../reset_hasla.php">Nie pamiętam hasła</a>
            </p>
        </form>
    </section>
    <?php
}

function FormularzWylogowania(): void
{
    $token = pobierzTokenCsrfFormularz(KLUCZ_CSRF_ADMIN);
    ?>
    <form method="post" action="admin.php" class="formularzAdmin formularzAdminWyloguj">
        <input type="hidden" name="akcja" value="wyloguj">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit">Wyloguj</button>
    </form>
    <?php
}

/** Zwraca HTML tabeli wszystkich podstron (takze szkicow) w kolejnosci id. */
function ListaPodstron(PDO $pdo): string
{
    try {
        $stmt = $pdo->prepare('SELECT id, alias, page_title, status FROM page_list ORDER BY id ASC');
        $stmt->execute();
        $wiersze = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Błąd pobierania listy podstron: ' . $e->getMessage());
        http_response_code(500);
        return '<p class="komunikatBledu" role="alert">Nie udało się pobrać listy podstron.</p>';
    }
    ob_start();
    ?>
    <section class="panelLista">
        <h2>Lista podstron</h2>
        <table class="tabelaPodstron">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Alias</th>
                    <th>Tytuł</th>
                    <th>Status</th>
                    <th>Akcje</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($wiersze as $wiersz) : ?>
                    <?php
                    $id = (int)$wiersz['id'];
                    $alias = (string)$wiersz['alias'];
                    $czyOpublikowana = ((int)$wiersz['status'] === 1);
                    ?>
                    <tr>
                        <td><?= $id ?></td>
                        <td><?= htmlspecialchars($alias, ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)$wiersz['page_title'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= $czyOpublikowana ? 'Opublikowana' : 'Szkic' ?></td>
                        <td class="kolumnaAkcji">
                            <a href="admin.php?akcja=edytuj&amp;id=<?= $id ?>">Edytuj</a>
                            <?php if ($alias !== 'glowna') : ?>
                                | <a href="admin.php?akcja=usun&amp;id=<?= $id ?>">Usuń</a>
                            <?php else : ?>
                                | <span class="akcjaZablokowana">Chroniona</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($wiersze)) : ?>
                    <tr><td colspan="5">Brak podstron w bazie danych.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
    <?php
    return (string)ob_get_clean();
}

/** Zwraca HTML formularza dodawania ($trybEdycji = false) lub edycji podstrony. */
function FormularzPodstrony(array $dane, bool $trybEdycji): string
{
    $token = pobierzTokenCsrfFormularz(KLUCZ_CSRF_ADMIN);
    $akcja = $trybEdycji ? 'edytuj' : 'dodaj';
    $naglowek = $trybEdycji ? 'Edycja podstrony' : 'Dodawanie nowej podstrony';
    $przycisk = $trybEdycji ? 'Zapisz zmiany' : 'Dodaj podstronę';
    $id = (int)($dane['id'] ?? 0);
    $alias = (string)($dane['alias'] ?? '');
    $tytul = (string)($dane['page_title'] ?? '');
    $tresc = (string)($dane['page_content'] ?? '');
    $status = (int)($dane['status'] ?? 0);
    ob_start();
    ?>
    <section class="panelFormularza">
        <h2><?= htmlspecialchars($naglowek, ENT_QUOTES, 'UTF-8') ?></h2>
        <form method="post" action="admin.php" class="formularzAdmin">
            <input type="hidden" name="akcja" value="<?= $akcja ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <?php if ($trybEdycji) : ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <p><strong>ID:</strong><?= $id ?></p>
                <p><strong>Alias (nie można zmienić):</strong><?= htmlspecialchars($alias, ENT_QUOTES, 'UTF-8') ?></p>
            <?php else : ?>
                <div class="poleFormularza">
                    <label for="alias">Alias</label>
                    <input type="text" name="alias" id="alias" maxlength="20" required value="<?= htmlspecialchars($alias, ENT_QUOTES, 'UTF-8') ?>">
                </div>
            <?php endif; ?>
            <div class="poleFormularza">
                <label for="tytul">Tytuł strony:</label>
                <input type="text" id="tytul" name="tytul" maxlength="255" required
                    value="<?= htmlspecialchars($tytul, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="poleFormularza">
                <label for="tresc">Tresc HTML</label>
                <textarea id="tresc" name="tresc" rows="12" required><?= htmlspecialchars($tresc, ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
            <div class="poleFormularza">
                <label for="status">
                    <input type="checkbox" id="status" name="status" value="1" <?= ($status === 1) ? 'checked' : '' ?>>
                    Opublikuj podstronę w sklepie
                </label>
            </div>
            <div class="przyciskFormularza">
                <button type="submit"><?= htmlspecialchars($przycisk, ENT_QUOTES, 'UTF-8') ?></button>
                <a href="admin.php">Anuluj</a>
            </div>
        </form>
    </section>
    <?php
    return (string)ob_get_clean();
}

/** Widok edycji (GET akcja=edytuj&id=N): 400 przy zlym id, 404 przy braku rekordu. */
function EdytujPodstrone(PDO $pdo): string
{
    $id = walidujId($_GET['id'] ?? null);
    if ($id === null) {
        http_response_code(400);
        exit('Błąd 400: Nieprawidłowe ID podstrony');
    }
    return FormularzPodstrony(pobierzPodstronePoId($pdo, $id), true);
}

function DodajNowaPodstrone(): string
{
    $pusteDane = [
        'alias' => '',
        'page_title' => '',
        'page_content' => '',
        'status' => 0,
    ];
    return FormularzPodstrony($pusteDane, false);
}

/** Widok potwierdzenia usuniecia (GET akcja=usun&id=N); samo usuniecie tylko przez POST. */
function UsunPodstrone(PDO $pdo): string
{
    $id = walidujId($_GET['id'] ?? null);
    if ($id === null) {
        http_response_code(400);
        exit('Błąd 400: Nieprawidłowe ID podstrony.');
    }
    $rekord = pobierzPodstronePoId($pdo, $id);
    if ($rekord['alias'] === 'glowna') {
        http_response_code(409);
        exit('Błąd 409: Strony glownej nie wolno usuwać.');
    }
    $token = pobierzTokenCsrfFormularz(KLUCZ_CSRF_ADMIN);
    $idStrony = (int)$rekord['id'];
    $tytul = (string)$rekord['page_title'];
    ob_start();
    ?>
    <section class="panelUsun">
        <h2>Potwierdz usuniecie podstrony</h2>
        <p>Ale czy napewno chcesz trwale usunac ta podstrone?</p>
        <ul>
            <li><strong>ID:</strong> <?= $idStrony ?></li>
            <li><strong>Tytuł:</strong> <?= htmlspecialchars($tytul, ENT_QUOTES, 'UTF-8') ?></li>
        </ul>
        <form method="post" action="admin.php" class="formularzAdmin">
            <input type="hidden" name="akcja" value="usun">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="id" value="<?= $idStrony ?>">
            <div class="przyciskFormularza">
                <button type="submit">Potwierdz usuniecie</button>
                <a href="admin.php">Anuluj(powrot na storne glowna)</a>
            </div>
        </form>
    </section>
    <?php
    return (string)ob_get_clean();
}

// ---- Obsluga POST: najpierw CSRF, potem akcja; kazdy zapis wymaga aktualnej sesji ----
$komunikatLogowania = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sprawdzTokenCsrfFormularza(KLUCZ_CSRF_ADMIN)) {
        http_response_code(403);
        exit('Błąd 403: Błędny lub brak tokenu CSRF.');
    }
    $akcja = $_POST['akcja'] ?? '';
    if (!is_string($akcja)) {
        http_response_code(400);
        exit('Błąd 400: Niepoprawny format żądania.');
    }
    if ($akcja === 'loguj') {
        $komunikatLogowania = zalogujAdmina($pdoAuth);
    } else {
        wymagajSesjiAdmina($pdoAuth);
        switch ($akcja) {
            case 'wyloguj':
                wyczyscSesjePanelu();
                header('Location: admin.php?komunikat=wylogowano', true, 303);
                exit;
            case 'edytuj':
                zapiszEdycjePodstrony($pdoAdmin);
                break;
            case 'dodaj':
                zapiszNowaPodstrone($pdoAdmin);
                break;
            case 'usun':
                usunPodstronePoId($pdoAdmin);
                break;
        }
        http_response_code(400);
        exit('Błąd 400: Nieznana akcja');
    }
}

// ---- Wybor widoku GET: chronione widoki tylko dla aktualnej sesji ----
$czyZalogowany = sprawdzSesjeAdmina($pdoAuth);
$komunikatInfo = pobierzKomunikatGet();
$widokHtml = '';
if ($czyZalogowany) {
    $akcjaGet = $_GET['akcja'] ?? 'lista';
    if (!is_string($akcjaGet) || !in_array($akcjaGet, ['lista', 'dodaj', 'edytuj', 'usun'], true)) {
        http_response_code(400);
        exit('Błąd 400: Nieprawidłowa akcja widoku.');
    }
    switch ($akcjaGet) {
        case 'dodaj':
            $widokHtml = DodajNowaPodstrone();
            break;
        case 'edytuj':
            $widokHtml = EdytujPodstrone($pdoAdmin);
            break;
        case 'usun':
            $widokHtml = UsunPodstrone($pdoAdmin);
            break;
        default:
            $widokHtml = ListaPodstron($pdoAdmin);
            break;
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Panel CMS</title>
        <link rel="stylesheet" href="../css/style.css">
        <link rel="stylesheet" href="../css/lab3.css">
        <script src="../js/main.js" defer></script>
        <script src="../js/jquery-4.0.0.min.js" defer></script>
        <script src="../js/lab3.js" defer></script>
    </head>
    <body>
        <main class="kontenerAdmin">
            <?php if($komunikatInfo !== ''): ?>
                <p class="komunikatSukces" role="status"><?= htmlspecialchars($komunikatInfo, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if (!$czyZalogowany): ?>
                <?php FormularzLogowania($komunikatLogowania); ?>
            <?php else: ?>
                <header class="naglowekPanelu">
                    <h1>Panel administatora</h1>
                    <?php FormularzWylogowania();?>
                </header>
                <nav class="menuPanelu">
                    <a href="admin.php?akcja=dodaj">Nowa podstrona</a>
                    <a href="../index.php">Powrót na strone głowną</a>
                </nav>
                
                <?= $widokHtml ?>
                <?php endif; ?>

        </main>
        <footer>wersja v1.8 Panel sterowania CMS</footer>
    </body>
</html>
