# GameStore na cPanelu

1. U **MultiPHP Manager** podesite PHP 8.5. Domen treba da radi preko HTTPS-a i PHP treba da ima ekstenziju PDO SQLite.
2. U **File Manager** otpremite ZIP u početni direktorijum cPanel naloga, jedan nivo iznad `public_html`, i tamo ga raspakujte. Koristite prazan `public_html` i novi privatni direktorijum `gamestore`.
3. Otvorite domen preko HTTPS-a. Iz privatnog fajla `gamestore/storage/app/install-token.txt` kopirajte instalacioni token. Unesite email i novu lozinku administratora. Ostavite naziv pravnog lica prazan da zadržite podešavanje iz kopije. Kliknite **Instaliraj GameStore**.

Instalacija preuzima pripremljenu SQLite bazu sa katalogom, kategorijama koje sadrže proizvode, varijantama, lokalnim slikama i podešavanjima prodavnice. Porudžbine, isporuke, servisni zahtevi, istorije, interni audit i postojeći administratorski nalozi se ne prenose. Napravite nov administratorski nalog kroz instalacioni čarobnjak. Baza i slike su u privatnom direktorijumu van web root-a. ZIP čuvajte van javnog direktorijuma.

Lokalne prijave i sesije se ne prenose. Instalacija aktivira samo administratorski email i lozinku koje unesete. Stari poslovi za slanje i privremeni keš se ne izvršavaju na novom hostingu. Lokalni `.env`, MerchantPro i SMTP kredencijali nisu u ZIP-u.

## Provera nakon instalacije

- U privatnom `gamestore/.env` unesite SMTP i MerchantPro podatke. U administraciji proverite SMTP i MerchantPro konekciju. Postavite `PLAYWORLD_RESELLER_TOKEN` samo ako je reseller gateway zaista spreman.
- Dodajte cPanel Cron komandu koju prikazuje instalacija. Koristite putanju PHP 8.5 CLI-ja sa vašeg hostinga.
- Proverite podatke prodavca, uslove prodaje, kontakt, prodajne cene i probnu isporuku. Kada ste spremni za prve porudžbine, postavite `SHOP_ACCEPT_ORDERS=true` u privatnom `.env`.
- Nakon instalacije možete ukloniti `public_html/install.php` i premestiti ili ukloniti otpremljeni ZIP iz File Managera.

Za sledeća ažuriranja raspoređujte kod i javne resurse odvojeno. Sačuvajte postojeće `.env`, privatni `storage` i produkcijsku SQLite bazu, napravite rezervnu kopiju i pokrenite migracije za novu verziju. Ponovno raspakivanje paketa za početni prenos nije postupak za ažuriranje aktivne prodavnice.
