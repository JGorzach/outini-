Version 1.7
Kontakt i odświeżenie: Wysłame wiadmość z m.in znakami polskimi, jest jeden mail z poprawnym From, To i Reply-To. Po POST z kodem 303 nastepuje GET, a odswiezanie nie wysyla drugi raz
Błędy i awaria poczyt: Błędny e mail lub puste pole zwrac a 400, brak CSRF 403, spam 429, z wyłączonym mailpit-em 503
Prośba o link: Nieznanty mail dał ten sam komunikat co poprawny, mailpit odbiera link tylko do isntieajcego konta, w bazie znajduje sie hash kodu a w wiadomosci nie ma hasla
Zmiana hasła i sesja: Dwa wejścia przez GET nie zużywają linku, po zmianie stare hasło jest odrzucane a nowe pozwala sie zalogowac, sesja sprzed resetu traci dostep do CMS
Ważność linku: uzyty, zastopiony lub wygasły link daja 400
Funkcjie z poprzednich zajęć: Wszystko z poprzednich zajeć działa poprawnie