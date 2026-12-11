<?php
// Skopiuj jako admin/cfg_admin.php (plik ignorowany przez Git) i wpisz dane konta bazy.
// Polaczenie $pdoAdmin sluzy do odczytu i zapisu tabeli page_list w panelu CMS.
$adminDbHost = '127.0.0.1';
$adminDbPort = 3306;
$adminDbNazwa = 'moja_strona';
$adminDbUser = 'tu nazwa uzytkownika';
$adminDbHaslo = 'tu haslo';
$dsnAdmin = "mysql:host={$adminDbHost};port={$adminDbPort};dbname={$adminDbNazwa};charset=utf8mb4";
$opcjeAdmin = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];
try {
    $pdoAdmin = new PDO($dsnAdmin, $adminDbUser, $adminDbHaslo, $opcjeAdmin);
} catch (PDOException $e) {
    error_log('Błąd połączenia PDO (panel): ' . $e->getMessage());
    http_response_code(500);
    exit('Wystapił błąd serwera.');
}
