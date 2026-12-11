<?php
// Skopiuj jako cfg_auth.php (plik ignorowany przez Git) i wpisz dane konta bazy.
$authDbHost = '127.0.0.1';
$authDbPort = 3306;
$authDbNazwa = 'moja_strona';
$authDbUser = 'tu nazwa uzytkownika';
$authDbHaslo = 'tu haslo';
$dsnAuth = "mysql:host={$authDbHost};port={$authDbPort};dbname={$authDbNazwa};charset=utf8mb4";
$opcjeAuth = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];
try {
    $pdoAuth = new PDO($dsnAuth, $authDbUser, $authDbHaslo, $opcjeAuth);
} catch (PDOException $e) {
    error_log('Błąd połączenia PDO: ' . $e->getMessage());
    http_response_code(500);
    exit('Wystapił błąd serwera.');
}
