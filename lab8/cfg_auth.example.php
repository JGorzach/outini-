<?php
$authDBhost = '127.0.0.1';
$authDBport = 3306;
$authDBnazwa = 'moja_strona';
$authDBuser = 'tu nazwa uzytkownika';
$authDBhaslo = 'tu haslo';
$dsnAuth = "mysql:host={$authDbHost};port={$authDbPort};dbname={$authDbNazwa};charset=utf8mb4";
$opcjeAuth = [
    PDO::ATTR_ERRMODE =>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];
try{
    $pdoAuth = new PDO($dsnAuth, $authDbUser, $authDbHaslo, $opcjeAuth);
}
catch (PDOException $e){
    error_log('Błąd połączenia PDO: '.e->getMessage());
    http_response_code(500);
    exit('Wystapił błąd serwera.');
}