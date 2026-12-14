# Lab 9 – Jakość i czytelność kodu CMS

Wersja: **v1.8** (stan wyjściowy v1.7 = kopia lab8, commit „stan wyjsciowy”).

Sklep z albumami: strony publiczne z bazy (CMS), katalog `lab4.php`, formularz kontaktowy
z wysyłką SMTP, panel administratora `admin/admin.php` i reset hasła `reset_hasla.php`.

---

## 1. Uruchomienie (czysta kopia z Git)

1. Skopiuj katalog `lab9` do `htdocs/lab9` (XAMPP) i uruchom Apache oraz MariaDB.
2. `composer install` w katalogu `lab9` (HTML Purifier, PHPMailer → `vendor/`).
3. Baza (osobna kopia z danymi testowymi, np. `lab9_test`):
   ```sql
   CREATE DATABASE lab9_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   Zaimportuj kolejno `sql/seed.sql` (tabela `page_list` z danymi) i `sql/08_admin.sql`
   (tabela `admin_accounts`). `sql/schema.sql` to sama struktura `page_list` bez danych.
4. Konto bazy z minimalnymi prawami:
   ```sql
   CREATE USER 'lab9_web'@'localhost' IDENTIFIED BY '<haslo>';
   GRANT SELECT, INSERT, UPDATE, DELETE ON lab9_test.* TO 'lab9_web'@'localhost';
   ```
5. Konto administratora – skrót hasła wygeneruj lokalnie i wstaw do bazy:
   ```bash
   php -r 'echo password_hash("<haslo-min-12-znakow>", PASSWORD_DEFAULT), PHP_EOL;'
   ```
   ```sql
   INSERT INTO admin_accounts (login, email, password_hash) VALUES ('admin', 'admin@sklep.test', '<skrot>');
   ```
6. Konfiguracje lokalne (ignorowane przez Git) – skopiuj przykłady i uzupełnij:
   `cfg.example.php → cfg.php`, `cfg_auth.example.php → cfg_auth.php`,
   `admin/cfg_admin.example.php → admin/cfg_admin.php`, `cfg_mail.example.php → cfg_mail.php`
   (`$mailSmtpHost=127.0.0.1`, `$mailSmtpPort=1025`, nadawca, adres kontaktowy,
   `$appBaseUrl=http://localhost/lab9`).
7. Mailpit: `mailpit` (SMTP `127.0.0.1:1025`, skrzynka `http://localhost:8025`).
8. Wejdź na `http://localhost/lab9/index.php`, panel: `http://localhost/lab9/admin/admin.php`.

Sprawdzenie składni: `php -l plik.php`.

---

## 2. Odpowiedzialność plików (Zadanie 5)

| Plik | Odpowiada za |
|---|---|
| `index.php` | **widok** strony publicznej: walidacja `idp`, menu, treść, 404/500, osadzenie formularza kontaktu |
| `includes/showpage.php` | **dostęp do bazy** dla stron publicznych: `PokazPodstrone()`, `PobierzMenu()` |
| `includes/contact.php` | formularz kontaktowy (`PokazKontakt`, `walidujDaneKontaktu`, `WyslijMailKontakt`) i prośba o link resetu (`PrzypomnijHaslo`) |
| `includes/poczta.php` | **wysyłka**: jedna wspólna funkcja SMTP `wyslijMailSmtp()` + konfiguracja z `cfg_mail.php` |
| `includes/bezpieczenstwo.php` | start sesji, tokeny CSRF, limit częstotliwości (wspólne dla wszystkich stron) |
| `admin/admin.php` | **panel CMS**: logowanie, sprawdzanie sesji, lista/dodawanie/edycja/usuwanie podstron |
| `reset_hasla.php` | sprawdzenie linku resetu (GET) i ustawienie nowego hasła (POST) |
| `lab4.php`, `includes/produkty.php`, `includes/naglowek.php` | katalog produktów z filtrem i wyborem w sesji |
| `status.php` | odpowiedź tekstowa dla AJAX (`js/lab3.js`) |
| `cfg*.example.php` | przykładowe konfiguracje; prawdziwe `cfg*.php` są w `.gitignore` |
| `sql/` | skrypty SQL: struktura, dane, tabela kont |

Porządki: `contact.php` i `showpage.php` (moduły bez własnego adresu) przeniesione do `includes/`;
wszystkie `require` używają stałych ścieżek `__DIR__ . '/...'`. Ścieżki CSS/JS/obrazów nie zmieniły się
(pliki stron zostały w tych samych katalogach). W lab8 nie było porzuconych kopii ani plików próbnych
do usunięcia – sprawdzone `grep` po odwołaniach. Adresy `index.php?idp=...`, `admin/admin.php`,
`reset_hasla.php`, `lab4.php`, `status.php` bez zmian. `.gitignore` wyklucza lokalne konfiguracje,
`vendor/`, kopie bazy, logi i pliki poczty testowej.

---

## 3. Refaktoryzacja (Zadanie 2)

Styl (PSR-1/PSR-12) w zmienianych plikach: 4 spacje, bez tabulatorów, bez wcięcia na poziomie pliku,
jedna instrukcja w wierszu, `{` funkcji w następnym wierszu, `} else {`, brak `?>` na końcu plików
czysto PHP.

**Kontakt.** Nowa funkcja `walidujDaneKontaktu($email, $temat, $tresc)` przyjmuje surowe pola
jako argumenty i zwraca `['wartosci' => ..., 'bledy' => [...]]`. Nie czyta `$_POST`, nie ustawia
kodu HTTP i nie wysyła poczty – można ją sprawdzić osobno. `WyslijMailKontakt()` robi tylko:
CSRF → walidacja (wynik funkcji) → limit → wysyłka → 303. Reguły walidacji bez zmian.
`PokazKontakt()`, `WyslijMailKontakt()`, `PrzypomnijHaslo()` zachowane.

**Panel – sesja.** W lab8 sprawdzanie zalogowania i `session_version` było już w jednej funkcji
`sprawdzSesjeAdmina()`. Zgodnie z instrukcją wskazuję inne miejsca z powtórzeniami:

1. `pobierzPodstronePoId()` – to samo zapytanie `SELECT ... WHERE id = :id` + obsługa 404/500 było
   skopiowane 4 razy (widok edycji, widok usuwania, zapis edycji, zapis usunięcia). Teraz jest raz;
   zmiana komunikatu lub kolumn robi się w jednym miejscu.
2. `wymagajSesjiAdmina()` – blok „jeśli brak sesji → 403” był powielony przy wylogowaniu i przy
   zapisach; teraz jedno wywołanie przed `switch` z akcjami POST. Kolejność zachowana: najpierw CSRF,
   potem sesja, potem zapis.
3. Para `pobierzTokenCsrf()/sprawdzTokenCsrf()` w panelu dublowała funkcje z kontaktu –
   teraz wspólne `pobierzTokenCsrfFormularz()/sprawdzTokenCsrfFormularza()` z kluczem `csrf_admin`.

`wyczyscSesjePanelu()` nadal usuwa tylko klucze panelu – wybór produktu `ostatni_wybor` zostaje
(próba 4). Obsługa POST rozbita na `zalogujAdmina()`, `zapiszEdycjePodstrony()`,
`zapiszNowaPodstrone()`, `usunPodstronePoId()`.

**PHPDoc** (`/** */` z wejściem, wynikiem i skutkiem): `PokazPodstrone()`, `walidujDaneKontaktu()`,
`WyslijMailKontakt()`, `wyslijMailSmtp()`, `PrzypomnijHaslo()`, `sprawdzSesjeAdmina()`,
`pobierzPodstronePoId()`, `ustawNoweHaslo()`, funkcje CSRF.

Przykład do pokazania różnicy: commit „refaktoryzacja kontaktu” (`git show` na `includes/contact.php`).
Czytelniejsze: walidacja ma jedno wejście i jedno wyjście, a `WyslijMailKontakt()` czyta się jak lista
kroków. Potwierdzają to próba 3 (303 + jedna wiadomość, 503 bez Mailpit) oraz ręczne POST z błędnymi
polami (400 i te same komunikaty błędów co przed zmianą).

---

## 4. Przepływ danych (Zadanie 3)

| Żądanie | Metoda i adres | Pola wejściowe | Sprawdzenie | Operacja | Sukces | Błąd |
|---|---|---|---|---|---|---|
| Odczyt podstrony | `GET index.php?idp=filmy` | `idp` | `index.php`: typ string i wzorzec `^[a-z0-9-]{1,20}$` | `PokazPodstrone()`: `SELECT ... WHERE alias = :alias AND status = 1 LIMIT 1` | 200, strona z filmami | 404 (zły format lub brak opublikowanego rekordu), 500 (baza) |
| Zapis edycji w CMS | `POST admin/admin.php` | `csrf_token`, `akcja=edytuj`, `id`, `tytul`, `tresc`, `status` | `sprawdzTokenCsrfFormularza('csrf_admin')` → `wymagajSesjiAdmina()` → `walidujId/Tytul/Tresc/Status` (treść przez HTML Purifier) | `pobierzPodstronePoId()` + `UPDATE page_list ... WHERE id = :id` | 303 → `admin.php?komunikat=zapisano` | 403 (CSRF/sesja), 400 (dane), 404 (brak id), 409 (szkic strony głównej), 500 |
| Formularz kontaktowy | `POST index.php?idp=kontakt` | `csrf_token`, `email`, `temat`, `tresc` | CSRF → `walidujDaneKontaktu()` → limit 30 s | `wyslijMailSmtp()`: od/do z `cfg_mail.php`, e-mail klienta tylko jako `Reply-To` | 303 → `?idp=kontakt&komunikat=wyslano`, 1 wiadomość | 403, 400 (błędy przy polach), 429, 503 (SMTP) |
| Nowe hasło | `POST reset_hasla.php` | `csrf_token`, `akcja=zmien_haslo`, `token`, `haslo1`, `haslo2` | CSRF → `walidujFormatTokenu()` (64 hex) → `walidujNoweHaslo()` (równe, ≥12 znaków, ≤72 bajty) | `ustawNoweHaslo()`: jeden `UPDATE ... WHERE reset_token_hash = :hash AND reset_expires_at > UTC_TIMESTAMP()` | 303 → `admin/admin.php?komunikat=haslo_zmienione` | 403, 400 (zły/użyty/wygasły link lub złe hasło), 500 |

Wszystkie odczyty `$_GET`/`$_POST` sprawdzają obecność (`?? null`), typ (`is_string`), format
(wzorce, `FILTER_VALIDATE_*`) i zakres (długości, `id > 0`). Alias wskazuje rekord w bazie,
pliki PHP dołączane są tylko ze stałych ścieżek. Każde zapytanie z danymi używa `prepare()` +
`execute()`. Zwykły tekst w HTML przez `htmlspecialchars()`, treść HTML z CMS przez HTML Purifier
(przy zapisie).

**Zmiana hasła jednym UPDATE** – ustawia `password_hash`, czyści `reset_token_hash` i
`reset_expires_at`, podnosi `session_version`. Warunek na skrócie kodu i czasie sprawia, że drugi
POST nie trafi w żaden wiersz (`rowCount() !== 1` → 400). **GET nie zużywa kodu** (komentarz w
`reset_hasla.php`): GET wykonuje tylko `SELECT` i pokazuje formularz. Linki z maili otwierają
automatycznie skanery poczty i podglądy linków – gdyby GET zużywał kod, administrator dostałby
nieważny link, zanim sam go kliknie. Kod zużywa dopiero POST z tokenem CSRF.

---

## 5. Zapytania i LIMIT (Zadanie 4)

| Zapytanie | Ile wierszy | Co to zapewnia |
|---|---|---|
| `SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1` | 0 lub 1 | `alias` ma klucz `UNIQUE`, więc równość wskazuje najwyżej 1 wiersz; `LIMIT 1` dodatkowo ogranicza wynik |
| `SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id` (menu) | wszystkie opublikowane | celowo **bez LIMIT** – menu musi pokazać każdą opublikowaną stronę, kolejność `ORDER BY id` |
| `UPDATE page_list SET ... WHERE id = :id` / `DELETE FROM page_list WHERE id = :id` | 0 lub 1 | `id` to klucz główny; o wyborze rekordu decyduje `WHERE`. Wcześniej `pobierzPodstronePoId()` zwraca 404, gdy rekordu nie ma |

`LIMIT 1` dodany też w odczytach po kluczu unikalnym: `admin_accounts` po `login`, `email`, `id`
oraz po `reset_token_hash`.

**EXPLAIN** dla odczytu istniejącej opublikowanej strony:

```sql
EXPLAIN SELECT id, page_title, page_content FROM page_list WHERE alias = 'filmy' AND status = 1 LIMIT 1;
```

| type | possible_keys | key | key_len | ref | rows |
|---|---|---|---|---|---|
| const | alias | **alias** | 82 | const | 1 |

Baza wybrała unikalny indeks `alias` (`key = alias`). `type = const` oznacza, że dzięki równości na
kluczu unikalnym MariaDB wie, że pasuje najwyżej jeden wiersz, i czyta go raz przed wykonaniem
reszty zapytania; `status = 1` sprawdzane jest już na tym jednym wierszu. `key_len = 82` =
`VARCHAR(20)` × 4 bajty (utf8mb4) + 2 bajty długości.
(Dla porównania menu: `key = PRIMARY`, `type = index` – odczyt całego indeksu w kolejności `id`,
bez sortowania; przy 4 wierszach to poprawny plan.)
Wynik z MariaDB 10.11; przy MariaDB 11.x z XAMPP plan powinien być taki sam – warto sprawdzić u siebie.

---

## 6. Próby przed i po zmianach

Dane startowe przed każdą serią: świeża baza `lab9_test` z `sql/seed.sql` + `sql/08_admin.sql`,
jedno konto `admin`, pusta skrzynka Mailpit. Kody HTTP z panelu Sieć / `curl -w '%{http_code}'`.
Haseł i linków resetujących nie publikuję.

| Próba | Kroki | Oczekiwanie | Przed (v1.7) | Po (v1.8) |
|---|---|---|---|---|
| 1. Widoki i katalog | GET `index.php`, `?idp=filmy`, `css/style.css`, `status.php`, `?idp=nieistnieje`; `lab4.php?kategoria=akcesoria`; POST wyboru w katalogu i ponowny GET | 200 ×4, 404; filtr pokazuje tylko akcesoria; wybór zapamiętany | OK | OK |
| 2. Edycja i dostęp do CMS | logowanie; zapis treści szkicu `id=3` bez `status`; menu; zapis z `status=1`; menu; wylogowanie; GET `admin.php?akcja=edytuj&id=3` | 303; treść w bazie; brak w menu → po publikacji w menu; po wylogowaniu formularz logowania zamiast edycji | OK | OK |
| 3. Kontakt i poczta | poprawny POST; odświeżenie strony wyniku (GET po 303); Mailpit wyłączony + nowy POST; Mailpit włączony | 303 i +1 wiadomość; odświeżenie bez nowej wiadomości; 503 (limit połączenia SMTP 5 s) | OK, ale **B1**: w treści maila „Temat klienta: Array” | OK (temat poprawny, `Reply-To` = e-mail klienta, From/To z konfiguracji) |
| 4. Reset hasła i sesja | profil 1: logowanie + wybór w katalogu; profil 2: prośba o link, 2× GET linku, POST nowego hasła, ponowne użycie linku (GET i POST), logowanie starym/nowym hasłem; profil 1: odświeżenie panelu i katalogu | 1 wiadomość; 2× GET = 200 (kod nie zużyty); 303; użyty link 400; stare hasło odrzucone, nowe działa; profil 1 bez panelu, wybór zostaje | **BŁĄD B2**: prośba o link → 500, brak maila, reset niemożliwy | OK |
| 5. Błąd danych przy edycji | zalogowany: GET `admin.php?akcja=edytuj&id=0`, POST `akcja=edytuj&id=0`; `CHECKSUM TABLE page_list` przed i po | 400 / 400; suma kontrolna bez zmian | OK | OK |
| 6. Start z czystej kopii | `git clone`, `composer install`, konfiguracje z `*.example.php`, baza i konto wg punktu 1, próby 1–5 | sklep, panel i wysyłka działają | nie wykonano przed (brak `admin/cfg_admin.example.php` – **B4**, zepsuty `cfg_auth.example.php` – **B3**) | OK – wszystkie próby 1–5 przechodzą z nowej kopii, `git status` czysty |

Dodatkowo po zmianach (ręcznie): kontakt bez CSRF → 403, złe pola → 400 z tymi samymi komunikatami,
druga wysyłka w 30 s → 429; panel: dodanie strony → 303 (`<script>` usunięty przez Purifier),
duplikat aliasu → 409, usunięcie/odpublikowanie strony głównej → 409, `id=999` → 404, nieznana akcja → 400.

### Błędy wykryte w stanie wyjściowym (poprawione w osobnych commitach przed refaktoryzacją)

- **B1** `contact.php` – w treści maila interpolowana tablica `{$stan}` zamiast `{$temat}`
  (`Warning: Array to string conversion`).
- **B2** `PrzypomnijHaslo()` – literówka w kolumnie `reset_expire_at` (jest `reset_expires_at`)
  → `PDOException` → 500, reset hasła nie działał.
- **B3** `cfg_auth.example.php` – niespójne nazwy zmiennych (`$authDBhost` / `$authDbHost`) i
  `e->getMessage()` bez `$`; przykład nie działał po skopiowaniu.
- **B4** brak `admin/cfg_admin.example.php` – w czystej kopii panel nie miał połączenia `$pdoAdmin`.
- **B5** formularz kontaktu: `class="'poleFormularza"` i `id="kontatk_email"` niezgodne z `<label for>`.
- Przy refaktoryzacji panelu: `ListaPodstron()` przy błędzie bazy używała niezdefiniowanej `$stms`
  (fatal error zamiast komunikatu) – poprawione.

---

Źródła grafik: „The Car” – pitchfork.com, „Tranquility Base Hotel & Casino” – pitchfork.com,
„Demon Days” – open.spotify.com.
