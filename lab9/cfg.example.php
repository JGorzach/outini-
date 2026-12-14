<?php
    $dbHost = '127.0.0.1';
    $dbPort = 3306;
    $dbNazwa = 'moja_strona';
    $dbUser = 'dbUztykownik';
    $dbHaslo = 'dbHaslo';
    $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbNazwa};charset=utf8mb4";
    $opcje = [
        PDO::ATTR_ERRMODE =>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    $pdo = new PDO($dsn, $dbUser, $dbHaslo, $opcje);
?>