Version 1.6
Dostęp do panelu: Bez logowania widać tylko formularz. Bezposredni POST dodania, edycji i usuniecia daje błąd 403
Logowanie i sesja: Błędne hasło/login ponownie pokazuje formularz i nie ustawia flagi. Poprawne zmienia id sesji i otwiera panel. Po wylogowaniu zapis jest zablokowany a wczescniejsze wybory pozostaja
Dodanie i publikacja: Dodanie szkicu i nastepnie opublikowanie. Zmienia sie menu i dostepnosc adresu publicznego. Powtorzenie aliasu daje błąd 409 bez utworzenia rekordu
Edycja i odświeżenie: Zmiana tytułu i tresci działa nie można zmienic aliasu i id, widac post 303 a nastepnie get 200, odswiezenie nie ponawia operacji zapis niezmienionych pol tez konczy sie sukcesem
Usuwanie i strona główna: GET i anulowanie nie usuwaja, potwierdzony post usuwa wskazany rekord nie można usunac strony glownej
Walidacja i token CSRF: pusty tytuł, id rowne 0, tablica zamiast id i bledne aliasy daja 400. Nieistniace dodatnie id 404 a brak lub zmiana tokenu 403
Tresc html i stare funkcje: Wszystkie stare funkcje dzialaja, polskie znaki filmy i ajax dzialaja
Awaria połączenia panelu: Błędny port w cfg_admin daje 500 bez szczegolow technicznych, a publiczny odczyt wciaz dziala