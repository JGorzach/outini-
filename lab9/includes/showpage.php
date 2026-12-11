<?php

/**
 * Odczyt podstron publicznych z tabeli page_list.
 */

declare(strict_types=1);

/**
 * Pobiera opublikowana podstrone po aliasie.
 *
 * Zapytanie: WHERE alias = :alias AND status = 1 LIMIT 1. Kolumna alias ma klucz
 * unikalny, wiec rownosc wskazuje najwyzej jeden wiersz; LIMIT 1 dodatkowo ogranicza wynik.
 *
 * @param PDO    $pdo   polaczenie z baza
 * @param string $alias alias sprawdzony wczesniej wzorcem ^[a-z0-9-]{1,20}$
 * @return array{id: int, page_title: string, page_content: string}|null rekord strony albo null,
 *         gdy nie ma opublikowanej strony o danym aliasie
 */
function PokazPodstrone(PDO $pdo, string $alias): ?array
{
    $sql = 'SELECT id, page_title, page_content
            FROM page_list
            WHERE alias = :alias AND status = 1
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':alias' => $alias]);
    $strona = $stmt->fetch(PDO::FETCH_ASSOC);
    return $strona !== false ? $strona : null;
}

/**
 * Zwraca wszystkie opublikowane podstrony do menu, w kolejnosci id (bez LIMIT).
 *
 * @return list<array{alias: string, page_title: string}>
 */
function PobierzMenu(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id');
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
