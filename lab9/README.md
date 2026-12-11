# Lab 9 – Jakość i czytelność kodu CMS

Wersja: **v1.7 (stan wyjściowy = kopia lab8)**

## Punkt odniesienia (Zadanie 1)

Środowisko testowe: osobna baza `lab9_test` utworzona z `sql/seed.sql` + `sql/08_admin.sql`,
jedno konto administratora (`admin`), Mailpit na `127.0.0.1:1025` (SMTP) / `:8025` (WWW).
Kody HTTP sprawdzane w panelu Sieć / `curl -w '%{http_code}'`, liczba wiadomości w Mailpit.

### Próby PRZED zmianami (kod skopiowany z lab8, bez modyfikacji)

| Próba | Kroki | Oczekiwanie | Wynik przed |
|---|---|---|---|
| 1. Widoki i katalog | GET `index.php`, `?idp=filmy`, `css/style.css`, `status.php`, `?idp=nieistnieje`; w `lab4.php` filtr `akcesoria`, POST wyboru, ponowny GET | 200/200/200/200/404, filtr pokazuje tylko akcesoria, wybór zapamiętany | **OK** – wszystkie kody zgodne, filtr i wybór działają |
| 2. Edycja i dostęp do CMS | logowanie, zapis szkicu (id=3, bez `status`), sprawdzenie menu, publikacja, menu, wylogowanie, ponowny GET `admin.php?akcja=edytuj&id=3` | szkic zapisany, brak w menu; po publikacji w menu; po wylogowaniu brak formularza | **OK** – 303 przy zapisach, treść w bazie, po wylogowaniu formularz logowania |
| 3. Kontakt i poczta | poprawny POST formularza, odświeżenie strony wyniku, wyłączenie Mailpit, nowy POST | 303 + 1 wiadomość, odświeżenie bez nowej wiadomości, 503 po timeout | **OK (z uwagą)** – 303, 1 wiadomość, brak duplikatu, 503. **Błąd B1:** w treści maila „Temat klienta: Array” + `Warning: Array to string conversion` (contact.php) |
| 4. Reset hasła i sesja | profil 1: logowanie + wybór w katalogu; profil 2: prośba o link, otwarcie linku, nowe hasło, ponowne użycie linku | link w Mailpit, użyty link 400, nowe hasło działa, profil 1 traci panel, wybór zostaje | **BŁĄD** – prośba o link kończy się **500**, mail nie wychodzi, reset niemożliwy. **Błąd B2:** `UPDATE ... reset_expire_at` – kolumna nazywa się `reset_expires_at` |
| 5. Błąd danych przy edycji | zalogowany GET `admin.php?akcja=edytuj&id=0` i POST `akcja=edytuj&id=0`, porównanie `CHECKSUM TABLE page_list` | 400, baza bez zmian | **OK** – 400/400, suma kontrolna bez zmian |

### Wykryte błędy (poprawiane w osobnych commitach)

- **B1** `contact.php` – w treści maila interpolowana była tablica `$stan` zamiast `$temat`.
- **B2** `contact.php` (`PrzypomnijHaslo`) – literówka w nazwie kolumny `reset_expire_at` → PDOException → 500.
- **B3** `cfg_auth.example.php` – zmienne `$authDBhost` vs `$authDbHost` (różna wielkość liter) i `e->getMessage()` bez `$`; przykład nie działa po skopiowaniu.
- **B4** brak `admin/cfg_admin.example.php` – w czystej kopii z Git panel nie ma `$pdoAdmin`.
- **B5** formularz kontaktu: `class="'poleFormularza"` oraz `id="kontatk_email"` niezgodne z `label for="kontakt_email"`.
