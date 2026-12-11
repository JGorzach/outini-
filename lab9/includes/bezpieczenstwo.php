<?php

/**
 * Wspolne funkcje bezpieczenstwa: start sesji, tokeny CSRF i limit czestotliwosci.
 * Uzywane przez strone publiczna (index.php), reset hasla, panel CMS i katalog.
 */

declare(strict_types=1);

/**
 * Uruchamia sesje z bezpiecznymi parametrami ciasteczka, jesli nie jest jeszcze aktywna.
 *
 * Skutek: ustawia ciasteczko sesji (HttpOnly, SameSite=Lax, Secure przy HTTPS).
 */
function uruchomSesje(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    $czyHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $czyHttps,
    ]);
    session_start();
}

/**
 * Zwraca token CSRF zapisany w sesji pod danym kluczem; tworzy go, gdy go brak.
 *
 * @param string $kluczSesji np. 'csrf_kontakt', 'csrf_reset', 'csrf_admin'
 * @return string 64 znaki szesnastkowe
 */
function pobierzTokenCsrfFormularz(string $kluczSesji): string
{
    if (empty($_SESSION[$kluczSesji]) || !is_string($_SESSION[$kluczSesji])) {
        $_SESSION[$kluczSesji] = bin2hex(random_bytes(32));
    }
    return $_SESSION[$kluczSesji];
}

/**
 * Porownuje pole csrf_token z formularza POST z wartoscia w sesji (hash_equals).
 *
 * @param string $kluczSesji klucz, pod ktorym token zapisano w sesji
 * @return bool true, gdy oba tokeny istnieja, sa tekstem i sa rowne
 */
function sprawdzTokenCsrfFormularza(string $kluczSesji): bool
{
    $wyslany = $_POST['csrf_token'] ?? null;
    $wSesji = $_SESSION[$kluczSesji] ?? null;
    if (!is_string($wyslany) || !is_string($wSesji)) {
        return false;
    }
    return hash_equals($wSesji, $wyslany);
}

/**
 * Sprawdza, czy od ostatniej udanej proby zapisanej w sesji minelo mniej niz $sekundy.
 */
function czyLimitCzasuAktywny(string $kluczSesji, int $sekundy = 30): bool
{
    $ostatnio = $_SESSION[$kluczSesji] ?? null;
    if (!is_int($ostatnio)) {
        return false;
    }
    return (time() - $ostatnio) < $sekundy;
}

/**
 * Zapisuje w sesji czas udanej proby (poczatek okresu limitu).
 */
function zapiszCzasPoprawnejProby(string $kluczSesji): void
{
    $_SESSION[$kluczSesji] = time();
}
