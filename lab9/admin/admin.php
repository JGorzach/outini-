<?php 
    declare(strict_types=1);
    require_once __DIR__.'/../vendor/autoload.php';
    $httpsCheck = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $httpsCheck,
    ]);
    session_start();
    require_once __DIR__.'/cfg_admin.php';
    require_once __DIR__.'/../cfg_auth.php';

    function pobierzTokenCsrf(): string {
        if (empty($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])){
            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_admin'];
    }

    function sprawdzTokenCsrf(): bool {
        $wyslany = $_POST['csrf_token'] ?? null;
        $jestWSesji = $_SESSION['csrf_admin'] ?? null;
        if (!is_string($wyslany) || !is_string($jestWSesji)){
            return false;
        }
        return hash_equals($jestWSesji, $wyslany);
    }
    function wyczyscSesjePanelu(): void{
        unset(
            $_SESSION['admin_zalogowany'],
            $_SESSION['admin_id'],
            $_SESSION['admin_session_version'],
            $_SESSION['csrf_admin']
        );
    }
    function sprawdzSesjeAdmina(PDO $pdoAuth): bool{
        if(empty($_SESSION['admin_zalogowany']) || $_SESSION['admin_zalogowany'] !== true || !isset($_SESSION['admin_id'], $_SESSION['admin_session_version']) || !is_int($_SESSION['admin_id']) || !is_int($_SESSION['admin_session_version'])){
            return false;
        }
        try {
            $stms = $pdoAuth->prepare(
                'SELECT session_version FROM admin_accounts WHERE id = :id'
            );
            $stms->execute([':id' => $_SESSION['admin_id']]);
            $konto = $stms->fetch();
        }
        catch(PDOException $e){
            error_log('Błąd weryfikacji sesji dla adminia: '.$e->getMessage());
            http_response_code(500);
            exit('Błąd 500: Błąd serwera');
        }
        if($konto === false || (int)$konto['session_version'] !== $_SESSION['admin_session_version']){
            wyczyscSesjePanelu();
            return false;
        }
        return true;
    }
    function oszyczanieHTML(string $brudnyHTML): string{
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
            'p[class|id],br,strong,em,b,i,u,h1[class|id],h2[class|id],h3[class|id],h4[class|id],' .
            'ul[class|id],ol[class|id],li[class|id],a[href|title|class|id],' .
            'img[src|alt|width|height|class|id],div[class|id],span[class|id],' .
            'table[class|id],thead,tbody,tr[class|id],th[class|id],td[class|id],' .
            'blockquote[class|id],hr,iframe[src|width|height|frameborder|title|class|id]'
        );
        $purifier = new HTMLPurifier($config);
        return $purifier->purify($brudnyHTML);
    }
    function walidujId(mixed $wartosc): ?int{
        if(!is_string($wartosc) || !preg_match('/^[1-9][0-9]*$/', $wartosc)){
            return null;
        }
        $id = (int)$wartosc;
        return ($id > 0) ? $id : null;
    }
    function walidujTytul(mixed $wartosc): ?string {
        if(!is_string($wartosc)){
            return null;
        }
        $tytul = trim($wartosc);
        $dlugosc = mb_strlen($tytul, 'UTF-8');
        if($dlugosc < 1 || $dlugosc > 255){
            return null;
        }
        return $tytul;
    }
    function walidujTresc(mixed $wartosc): ?string {
        if(!is_string($wartosc)){
            return null;
        }
        $oczyszczona = trim(oszyczanieHTML($wartosc));
        if($oczyszczona === '' || strlen($oczyszczona) > 60000){
            return null;
        }
        return $oczyszczona;
    }
    function walidujStatus(array $post): ?int{
        if(!array_key_exists('status', $post)){
            return 0;
        }
        if(is_string($post['status']) && $post['status'] === '1'){
            return 1;
        }
        return null;
    }
    function walidujAlias(mixed $wartosc): ?string{
        if(!is_string($wartosc)){
            return null;
        }
        if(!preg_match('/^[a-z0-9-]{1,20}$/D', $wartosc)){
            return null;
        }
        return $wartosc;
    }

    $komunikatLogowania = '';
    if($_SERVER['REQUEST_METHOD'] === 'POST'){
        if(!sprawdzTokenCsrf()){
            http_response_code(403);
            exit('Błąd 403: Błędny lub brak tokenu CSRF.');
        }
        $akcja = $_POST['akcja'] ?? '';
        if(!is_string($akcja)){
            http_response_code(400);
            exit('Błąd 400: Niepoprawny fomrat żądania.');
        }
        if($akcja === 'loguj'){
            $login = $_POST['login'] ?? null;
            $haslo = $_POST['haslo'] ?? null;
            if(!is_string($login) || !is_string($haslo)){
                http_response_code(400);
                exit('Błąd 400: Niepoprawny format żądania.');
            }
            $login = trim($login);
            if($login !== '' && $haslo !== ''){
                try{
                    $stms = $pdoAuth->prepare(
                        'SELECT id, password_hash, session_version
                        FROM admin_accounts
                        WHERE login = :login'
                    );
                    $stms->execute([':login' => $login]);
                    $konto = $stms->fetch();
                }
                catch(PDOException $e){
                    error_log('Błąd logowania administratora: '.$e->getMessage());
                    http_response_code(500);
                    exit('Błąd 500: Wystąpił błąd serwera');
                }
                if($konto !== false && password_verify($haslo, (string)$konto['password_hash'])){
                    session_regenerate_id(true);
                    $_SESSION['admin_zalogowany'] = true;
                    $_SESSION['admin_id'] = (int)$konto['id'];
                    $_SESSION['admin_session_version'] = (int)$konto['session_version'];
                    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                    header('Location: admin.php', true, 303);
                    exit;
                }
            }
            $komunikatLogowania = 'Nieprawidłowy login lub hasło';
        }
        elseif($akcja === 'wyloguj'){
            if(!sprawdzSesjeAdmina($pdoAuth)){
                http_response_code(403);
                exit('Błąd 403: Brak dostępu');
            }
            wyczyscSesjePanelu();
            header('Location: admin.php?komunikat=wylogowano', true, 303);
            exit;
        }
        else{
            if(!sprawdzSesjeAdmina($pdoAuth)){
                http_response_code(403);
                exit('Błąd 403: Brak dostępu');
            }
            if($akcja === 'edytuj'){
                $id = walidujId($_POST['id'] ?? null);
                $tytul = walidujTytul($_POST['tytul'] ?? null);
                $tresc = walidujTresc($_POST['tresc'] ?? null);
                $status = walidujStatus($_POST);
                if($id === null || $tytul === null || $tresc === null || $status === null){
                    http_response_code(400);
                    exit('Błąd 400: Nieprawidłowe dane formularza edycji');
                }
                try
                {
                    $stmtSpr = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id');
                    $stmtSpr->execute([':id'=>$id]);
                    $istniejaca = $stmtSpr->fetch();
                    if($istniejaca === false){
                        http_response_code(404);
                        exit('Błąd 404: Podstrona o podanym ID nie istnieje.');
                    }
                    if($istniejaca['alias'] === 'glowna' && $status === 0){
                        http_response_code(409);
                        exit('Błąd 409: Strony głownej nie wolno ruszać!!!');
                    }
                    $stmsUpd = $pdoAdmin->prepare(
                        'UPDATE page_list
                         SET page_title = :tytul, page_content = :tresc, status = :status
                         WHERE id = :id'
                    );
                    $stmsUpd->execute([
                        ':tytul'  => $tytul,
                        ':tresc'  => $tresc,
                        ':status' => $status,
                        ':id'     => $id,
                    ]);
                }
                catch (PDOException $e) 
                {
                    error_log('Błąd edycji podstrony: ' . $e->getMessage());
                    http_response_code(500);
                    exit('Błąd 500: Wystąpił błąd serwera podczas zapisu.');
                }
                header('Location: admin.php?komunikat=zapisano', true, 303);
                exit;
            }
            elseif($akcja === 'dodaj'){
                $alias = walidujAlias($_POST['alias'] ?? null);
                $tytul = walidujTytul($_POST['tytul'] ?? null);
                $tresc = walidujTresc($_POST['tresc'] ?? null);
                $status = walidujStatus($_POST);
                if($alias === null || $tytul === null || $tresc === null || $status === null){
                    http_response_code(400);
                    exit('Błąd 400: Nieprawidłowe dane formularza dodawania.');
                }
                try{
                    $stmtIns = $pdoAdmin->prepare(
                        'INSERT INTO page_list (alias, page_title, page_content, status)
                         VALUES (:alias, :tytul, :tresc, :status)'
                    );
                    $stmtIns->execute([
                        ':alias'  => $alias,
                        ':tytul'  => $tytul,
                        ':tresc'  => $tresc,
                        ':status' => $status,
                    ]);
                }
                catch (PDOException $e){
                    if($e->getCode() === '23000' && (int)($e->errorInfo[1] ?? 0) === 1062){
                        http_response_code(409);
                        exit('Błąd 409: Podstrona o takim aliasie juz istnieje');
                    }
                    error_log('Błąd dodawania podstrony: '.$e->getMessage());
                    http_response_code(500);
                    exit('Błąd 500: Wystapił błąd serwera podczas dodawania');
                }
                header('Location: admin.php?komunikat=dodano', true, 303);
                exit;
            }
            elseif ($akcja === 'usun'){
                $id = walidujId($_POST['id'] ?? null);
                if($id === null){
                    http_response_code(400);
                    exit('Błąd 400: Nieprawidłowe ID podstrony do usunięcia');
                }
                try{
                    $stmtSpr = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id');
                    $stmtSpr->execute([':id' => $id]);
                    $istniejaca = $stmtSpr->fetch();
                    if($istniejaca === false){
                        http_response_code(404);
                        exit('Błąd 404: Podstrona o podanym ID nie istnieje');
                    }
                    if ($istniejaca['alias'] === 'glowna') {
                        http_response_code(409);
                        exit('Błąd 409: Strony glowna nie wolno usuwać.');
                    }
                    $stmsDel = $pdoAdmin->prepare('DELETE FROM page_list WHERE id = :id');
                    $stmsDel->execute([':id' => $id]);
                }
                catch(PDOException $e){
                    error_log('Błąd usuwania podstrony: '.$e->getMessage());
                    http_response_code(500);
                    exit('Błąd 500: Wystąpił błąd serwera podczas usuwania');
                }
                header('Location: admin.php?komunikat=usunieto', true, 303);
                exit;
            }
            http_response_code(400);
            exit('Błąd 400: Nieznana akcja');
        }
    }
    function pobierzKomunikatGet(): string{
        $kod = $_GET['komunikat'] ?? '';
        if(!is_string($kod)){
            return '';
        }
        $dozwoloneKomunikaty = [
            'wylogowano' => 'Zostałeś wylogowany',
            'zapisano' => 'Zmiana została zapisana',
            'dodano' => 'Nowa podstrona została dodana',
            'usunieto' => 'Podstrona została usunięta',
            'haslo_zmienione' => 'Hasło zostało zmienione'
        ];
        return $dozwoloneKomunikaty[$kod] ?? '';
    }
    
    function FormularzLogowania(string $blad =''): void{
        $token = pobierzTokenCsrf();
        ?>
        <section class="panelLogowania">
            <h1>Logowanie do panelu CMS</h1>
            <?php if($blad !== ''): ?>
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
    function FormularzWylogowania(): void{
        $token = pobierzTokenCsrf();
        ?>
        <form method="post" action="admin.php" class="formularzAdmin formularzAdminWyloguj">
            <input type="hidden" name="akcja" value="wyloguj">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Wyloguj</button>
        </form>
        <?php
    }
    $czyZalogowany = sprawdzSesjeAdmina($pdoAuth);
    $komunikatInfo = pobierzKomunikatGet();

    function ListaPodstron(PDO $pdo): string{
        try{
            $stms = $pdo->prepare(
                'SELECT id, alias, page_title, status FROM page_list ORDER BY id ASC'
            );
            $stms->execute();
        }
        catch(PDOException $e){
            error_log('Błąd pobierania listy podstron: '.$e->getMessage());
            http_response_code(500);
            echo '<p class="komunikatBledu" role="alert">Nie udało się pobrać listy podstron.</p>';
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
                    <?php 
                        $maWiersz = false;
                        while($wiersz = $stms->fetch()){
                            $maWiersz = true;
                            $id = (int)$wiersz['id'];
                            $alias = (string)$wiersz['alias'];
                            $tytul = (string)$wiersz['page_title'];
                            $status = ((int)$wiersz['status'] === 1);
                        echo '<tr>';
                            echo '<td>'.$id.'</td>';
                            echo '<td>'.htmlspecialchars($alias, ENT_QUOTES, 'UTF-8').'</td>';
                            echo '<td>'.htmlspecialchars($tytul, ENT_QUOTES, 'UTF-8').'</td>';
                            echo '<td>'.($status ? 'Opublikowana' : 'Szkic').'</td>';
                            echo '<td class="kolumnaAkcji"><a href="admin.php?akcja=edytuj&amp;id=' . $id . '">Edytuj</a>';
                            if ($alias !== 'glowna') {
                                echo ' | <a href="admin.php?akcja=usun&amp;id=' . $id . '">Usuń</a>';
                            } else {
                                echo ' | <span class="akcjaZablokowana">Chroniona</span>';
                            }
                            echo '</td>';
                        echo '</tr>';
                        }
                        if(!$maWiersz){
                            echo '<tr>';
                            echo '<td colspan="5"> Brak podstron w bazie danych. </td>';
                            echo '</tr>';
                        }
                    ?>
                </tbody>
            </table>
        </section>
        <?php
        return (string)ob_get_clean();
    }
    function FormularzPodstrony(array $dane, bool $trybEdycji): string{
        $token = pobierzTokenCsrf();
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
            <h2>
                <?=  htmlspecialchars($naglowek, ENT_QUOTES, 'UTF-8') ?>
            </h2>
            <form method="post" action="admin.php" class="formularzAdmin">
                <input type="hidden" name="akcja" value="<?= $akcja ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <?php if($trybEdycji): ?>
                    <input type="hidden" name="id" value="<?=  $id ?>">
                    <p><strong>ID:</strong><?= $id ?></p>
                    <p><strong>Alias (nie można zmienić):</strong><?= htmlspecialchars($alias, ENT_QUOTES, 'UTF-8') ?></p>
                <?php else: ?>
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
    function EdytujPodstrone(PDO $pdo): string{
        $id = walidujId($_GET['id'] ?? null);
        if($id === null){
            http_response_code(400);
            exit('Błąd 400: Nieprawidłowe ID podstrony');
        }
        try{
            $stmt = $pdo->prepare(
                'SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id'
            );
            $stmt->execute([':id' => $id]);
            $rekord = $stmt->fetch();
        }
        catch(PDOException $e){
            error_log('Błąd odczytu podstrony do edycji: '.$e->getMessage());
            http_response_code(500);
            exit('Błąd 500: Nie udało się wczytać podstrony');
        }
        if($rekord === false){
            http_response_code(404);
            exit('Błąd 404: Podstrona o takim ID nie istnieje');
        }
        return FormularzPodstrony($rekord, true);
    }
    function DodajNowaPodstrone(): string{
        $pusteDane = [
            'alias'        => '',
            'page_title'   => '',
            'page_content' => '',
            'status'       => 0,
        ];
        return FormularzPodstrony($pusteDane, false);
    }
    function UsunPodstrone(PDO $pdo): string{
        $id = walidujId($_GET['id'] ?? null);
        if ($id === null) {
            http_response_code(400);
            exit('Błąd 400: Nieprawidłowe ID podstrony.');
        }
        try{
            $stmt = $pdo->prepare('SELECT id, alias, page_title FROM page_list WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $rekord = $stmt->fetch();
        }
        catch (PDOException $e){
            error_log('Błąd odczytu strony do usuniecia: '.$e->getMessage());
            http_response_code(500);
            exit('Błąd 500: Nie udało się wczytać podstrony');
        }
        if ($rekord === false) {
            http_response_code(404);
            exit('Błąd 404: Podstrona o podanym ID nie istnieje.');
        }
        if ($rekord['alias'] === 'glowna') {
            http_response_code(409);
            exit('Błąd 409: Strony glowna nie wolno usuwać.');
        }
        $token = pobierzTokenCsrf();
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
    $dozwoloneAkcjeGET = ['lista', 'dodaj', 'edytuj', 'usun'];
    $akcjaGET = 'lista';
    if ($czyZalogowany && isset($_GET['akcja'])) {
        if (!is_string($_GET['akcja']) || !in_array($_GET['akcja'], $dozwoloneAkcjeGET, true)) {
            http_response_code(400);
            exit('Błąd 400: Nieprawidłowa akcja widoku.');
        }
        $akcjaGET = $_GET['akcja'];
    }
    $widokHtml ='';
    
    if($czyZalogowany){
        switch($akcjaGET){
            case 'dodaj':
                $widokHtml = DodajNowaPodstrone();
                break;
            case 'edytuj':
                $widokHtml = EdytujPodstrone($pdoAdmin);
                break;
            case 'usun':
                $widokHtml = UsunPodstrone($pdoAdmin);
                break;
            case 'lista':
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
        <footer>wersja 1.7 Panel sterowania CMS</footer>
    </body>
</html>
