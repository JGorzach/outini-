-- phpMyAdmin SQL Dump
-- version 5.2.3-2.fc44
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Nov 21, 2026 at 12:46 PM
-- Server version: 11.8.8-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `moja_strona`
--

-- --------------------------------------------------------

--
-- Table structure for table `page_list`
--

CREATE TABLE `page_list` (
  `id` int(10) UNSIGNED NOT NULL,
  `alias` varchar(20) NOT NULL,
  `page_title` varchar(255) NOT NULL,
  `page_content` text NOT NULL,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `page_list`
--

INSERT INTO `page_list` (`id`, `alias`, `page_title`, `page_content`, `status`) VALUES
(1, 'glowna', 'Strona główna', '            <h2>Wielki (jeżeli 3 uważamy za wielki) zbiór płyt do wyboru</h2>\r\n            <label for=\"wyszukiwarka\">Znajdź produkt:</label>\r\n            <input type=\"search\" id=\"wyszukiwarka\" placeholder=\"Wyszukaj na stronie: \"></input>\r\n            <div id=\"wyszukiwarkaZnalezione\" aria-live=\"polite\"></div>\r\n        <div class=\"catalog\">\r\n        <article class=\"card\">\r\n            <h3>Plyta CD AM &quot;The Car&quot;</h3>\r\n            <img src=\"img/car.jpg\" alt=\"The Car\">\r\n            <p>7. płyta zespołu Arctic Monkeys wydana w 2022 roku.</p>\r\n            <p>Cena: 59.99 zł</p>\r\n        </article>\r\n        <article class=\"card\">\r\n            <h3>Płyta CD AM &quot;Tranquility Base Hotel &amp; Casino&quot;</h3>\r\n            <img src=\"img/hotel.jpg\" alt=\"Hotel on the Moon\">\r\n            <p>6. płyta zespołu Arctic Monkeys wydana w 2018 roku.</p>\r\n            <p>Cena: 39.99 zł</p>\r\n        </article>\r\n        <article class=\"card\">\r\n            <h3>Płyta CD Gorillaz &quot;Demon Days&quot;</h3>\r\n            <img src=\"img/demondays.jpg\" alt=\"DemonDays\">\r\n            <p>2. płyta &quot;zespołu&quot; Gorillaz wydana w 2005 roku.</p>\r\n            <p>Cena: 32.99 zł</p>\r\n        </article>\r\n        </div>\r\n\r\n        <div id=\"sekcjaDemonstarcyjna\" class=\"lab3Div\">\r\n            <button type=\"button\" class=\"demoButton\" id=\"button1\">Trzy</button>\r\n            <button type=\"button\" class=\"demoButton\" id=\"button2\">Niezależne</button>\r\n            <button type=\"button\" class=\"demoButton\" id=\"button3\">Obiekty</button>\r\n            <p role=\"status\" id=\"button3Amount\"></p>\r\n            <button type=\"button\" class=\"demoButton\" id=\"buttonReset\">Resetuj A i C</button>\r\n            <button type=\"button\" class=\"demoButton\" id=\"serwerButton\">Sprawdź serwer</button>\r\n            <p role=\"status\" id=\"statusSerwera\"></p>\r\n        </div>', 1),
(2, 'kontakt', 'Kontakt', '            <h2>Podgląd lokalny. Formularz nie wysyła wiadomości</h2>\r\n            <form action=\"kontakt.html\" method=\"get\" id=\"formularz\">\r\n                <label for=\"mail\">WYMAGANE Wpisz tutaj swoj mail</label>\r\n                <input id=\"mail\" type=\"email\" name=\"e-mail\" placeholder=\"Podaj e-mail\" required>\r\n                <label for=\"produkt\">WYMAGANE Wybierz ktory produkt chcesz kupić</label>\r\n                <select id=\"produkt\" name=\"produkt\" required>\r\n                    <option value=\"\">Wybierz produkt</option>\r\n                    <option value=\"The_Car\">The Car</option>\r\n                    <option value=\"Hotel\">Tranquilty Base Hotel &amp; Casino</option>\r\n                    <option value=\"Demons_Days\">Demon Days</option>\r\n                </select>\r\n                <label for=\"number\">WYMAGANE Wpisz ilosc produktow od 1 do 5</label>\r\n                <input id=\"number\" type=\"number\" name=\"number\" required min=\"1\" max=\"5\" step=\"1\">\r\n                <label for=\"wiadomosc\">WYMAGANE Wpisz tutaj swoja wiadomosc conajmniej 10 znaków</label>\r\n                <textarea id=\"wiadomosc\" name=\"wiadomosc\" required minlength=\"10\" maxlength=\"500\"></textarea>\r\n                <button type=\"submit\">Sprawdź zapytanie</button>\r\n                <div id=\"bledyWiadomosc\"></div>\r\n                <p>Cena: </p>\r\n                <div id=\"cena\"></div>\r\n                <div id=\"podsumowanie\"></div>\r\n            </form>', 1),
(3, 'produkty', 'Produkty', '            <h2>Arctic Monkeys &quot;The Car&quot;</h2>\r\n            <img src=\"img/car.jpg\" alt=\"The Car\">\r\n            <p>Cena: 59.99 zł</p>\r\n                7. album studyjny Arctic Monkeys wydany w 2022r<br>\r\n                Track list: \r\n                <ol type=\"1\">\r\n                    <li>There\'d Better Be A Mirrorball</li>\r\n                    <li>I Ain\'t Quite Where I Think I Am</li>\r\n                    <li>Sculptures Of Anything Goes</li>\r\n                    <li>Jet Skis On The Moat</li>\r\n                    <li>Body Paint</li>\r\n                    <li>The Car</li>\r\n                    <li>Big Ideas</li>\r\n                    <li>Hello You</li>\r\n                    <li>Mr Schwartz</li>\r\n                    <li>Perfect Sense</li>\r\n                </ol>\r\n                Album nowy, nieużywany w orginalnym pakowaniu<br>\r\n                <a href=\"kontakt.html\">Zapytaj o produkt</a>\r\n            <table>\r\n                <caption><strong>Wykonawcy zespołu</strong></caption>\r\n                <thead>\r\n                    <tr><th scope=\"col\">Instrument</th><th scope=\"col\">Wykonane</th></tr>\r\n                </thead>\r\n                <tbody>\r\n                    <tr><td><strong>Wokal</strong></td><td>Alex Turner</td></tr>\r\n                    <tr><td><strong>Gitara</strong></td><td>Alex Turner, Jamie Cook</td></tr>\r\n                    <tr><td><strong>Perkusja</strong></td><td>Matt Helders</td></tr>\r\n                    <tr><td><strong>Bass</strong></td><td>Nick O\'Malley</td></tr>\r\n                </tbody>\r\n            </table>\r\n', 0),
(4, 'filmy', 'Filmy', '<section class=\"film\">\r\n<h3>Video o Tranquilty Base Hotel &amp; Casino</h3>\r\n<iframe width=\"560\" height=\"315\" src=\"https://www.youtube.com/embed/aiYelYvxRMs?si=5B4yIV3e4o5wH2Ap\" title=\"YouTube video o Hotelu\" frameborder=\"0\" allow=\"accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share\" referrerpolicy=\"strict-origin-when-cross-origin\" allowfullscreen></iframe>\r\n<p><a href=\"https://youtu.be/aiYelYvxRMs?si=P-6z_CoHNtwZX2js\">Link do orginalnego filmu</a></p>\r\n</section>\r\n<section class=\"film\">\r\n<h3>Video o Demon Days</h3>\r\n<iframe width=\"560\" height=\"315\" src=\"https://www.youtube.com/embed/IRecLa7tdyo?si=BeYPZufKs3KI4jlC\" title=\"YouTube video player\" frameborder=\"0\" allow=\"accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share\" referrerpolicy=\"strict-origin-when-cross-origin\" allowfullscreen></iframe>\r\n<p><a href=\"https://youtu.be/IRecLa7tdyo?si=0pSfg8a0RDt2mKT1\">Link do orginalnego filmu</a></p>\r\n</section>\r\n<section class=\"film\">\r\n<h3>: )</h3>\r\n<iframe width=\"560\" height=\"315\" src=\"https://www.youtube.com/embed/hB7CDrVnNCs?si=Y9Lw7pQRYQrR7d5v\" title=\"YouTube video player\" frameborder=\"0\" allow=\"accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share\" referrerpolicy=\"strict-origin-when-cross-origin\" allowfullscreen></iframe>\r\n<p><a href=\"https://youtu.be/hB7CDrVnNCs?si=bOb0AcjN2fH1NAkf\">Link do orginalnego filmu</a></p>\r\n</section>', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `page_list`
--
ALTER TABLE `page_list`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `alias` (`alias`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `page_list`
--
ALTER TABLE `page_list`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
