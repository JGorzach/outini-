<?php
    
    require_once __DIR__.'/showpage.php';

    $idp = $_GET['idp'] ?? 'glowna';
    if ($idp === ''){
        $idp = 'glowna';
    }
    $poprawnyAlias = is_string($idp) && preg_match('/^[a-z0-9-]{1,20}$/', $idp) === 1;
    $menu = [];
    $tytul = '';
    $tresc = null;
    $komunikat = '';
    try {
        require_once __DIR__.'/cfg.php';
        $stmtMenu = $pdo->query('SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id');
        $menu = $stmtMenu->fetchAll(PDO::FETCH_ASSOC);
        $strona = $poprawnyAlias ? PokazPodstrone($pdo, $idp) : NULL;
        if ($strona === null){
            http_response_code(404);
            $tytul = 'Błąd 400';
            $komunikat = 'Im going back to 404... <a href="index.php">Wróć na strone głowną</a>';
        }
        else {
            $tytul = $strona['page_title'];
            $tresc = $strona['page_content'];
        }
    }
    catch (PDOException $e){
        error_log("Arwaria bazy danych w index.php: ".$e->getMessage());
        http_response_code(500);
        $tytul = 'Bład 500';
        $komunikat = "Błąd serwera, nie można wyświetlić zawartości strony. Spróbuj ponownie później";
    }
?>
<!doctype html>
<html lang="pl">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>
            <?php
                echo htmlspecialchars($tytul, ENT_QUOTES, 'UTF-8'); 
            ?>
        </title>
        <link rel="stylesheet" href="css/style.css">
        <link rel="stylesheet" href="css/lab3.css">
        <script src="js/main.js" defer></script>
        <script src="js/jquery-4.0.0.min.js" defer></script>
        <script src="js/lab3.js" defer></script>
    </head>

    <body>
        <header>
            <h1>Sklep z albumami muzycznymi</h1>
        </header>

        <nav>
            <?php
                foreach ($menu as $podstrona){
                    $aktywna = ($tresc !== null && $podstrona['alias'] == $idp) ? ' aria-current="page"' : '';
                    $aliasBezpieczny = htmlspecialchars($podstrona['alias'], ENT_QUOTES, 'UTF-8');
                    $tytulBezpieczny = htmlspecialchars($podstrona['page_title'], ENT_QUOTES, 'UTF-8');
                    echo '<a href="index.php?idp='.$aliasBezpieczny.'"'.$aktywna.'>'.$tytulBezpieczny.'</a>';
                }
            ?>
            <a href="lab4.php">Katalog PHP</a>
        </nav>

        <main class="container">
         <?php 
            if($tresc !== null){
                echo $tresc;
            }
            else{
                echo '<p>'.$komunikat.'</p>';
            }
         ?>
        </main>

        <footer>
            <small>A to jest stopka&copy; Wersja strony v0.6</small>
            <input type="button" id="DarkMode" value="Tryb Ciemny"></input>
            <small id="zegar"></small>
            <button id="start">Start Zegaru</button>
            <button id="stop">Stop Zegaru</button>
            <?php
                echo "Skelp internetowy cd.pl";
            ?>
        </footer>
    </body>
</html>
