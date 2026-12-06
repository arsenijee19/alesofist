# GameStore na cPanelu

1. U **MultiPHP Manager** proverite da domen koristi PHP 8.5 i da radi preko HTTPS-a. Za automatsku bazu mora biti uključena ekstenzija **PDO SQLite**.
2. U **File Manager** otpremite ZIP u početni direktorijum svog cPanel naloga, jedan nivo iznad `public_html`. Raspakujte ga tu. Paket je namenjen praznom `public_html` i novom direktorijumu `gamestore`. Za postojeći sajt koristite drugi cPanel nalog ili postojeći sajt prethodno premestite i sačuvajte.
3. U File Manageru iz privatnog `gamestore/storage/app/install-token.txt` kopirajte instalacioni token. Otvorite domen, unesite token i kreirajte administratora. Izaberite **Automatska SQLite baza** i kliknite **Instaliraj GameStore**.

Instalacija sama kreira SQLite fajl, tabele, ključ aplikacije, konfiguraciju i administratorski nalog. SQLite baza ostaje u privatnom direktorijumu `gamestore/storage/app`. Nakon instalacije se token uklanja i instalaciona stranica se zaključava.

## MySQL

Ako planirate da koristite MySQL, u cPanelu kreirajte praznu bazu i korisnika sa pristupom, pa izaberite **Postojeća prazna MySQL baza**. Instalacija sama izvršava migracije i pravi sve tabele. Sačuvajte punu kopiju baze i privatnog `.env` fajla pri izradi rezervne kopije.

## Dodatna podešavanja

- Admin stranica je na `/admin`. Dodajte kategorije, proizvode, poslovne podatke i način uplate.
- Cron je potreban za periodični MerchantPro sync i obradu email reda nakon što podesite SMTP. Instalacija prikazuje putanju do `artisan`; putanju do PHP CLI-ja potvrđuje hosting.
- Ako početna stranica ne može da otvori instalaciju, proverite da je domen vezan za `public_html` i da su `public_html` i `gamestore` susedni direktorijumi.

## Provera pre otvaranja prodavnice

1. U privatnom `.env` podesite `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` i, za implicitni TLS, `MAIL_SCHEME=smtps`. U admin pregledu pošaljite probni email i proverite inbox. Adresa primaoca je adresa prijavljenog administratora.
2. Podesite Cron Jobs prema instalacionom uputstvu. Porudžbine i digitalna isporuka koriste red `shop-delivery`. Za neposrednu proveru reda preko PHP CLI-ja pokrenite `php artisan queue:work shop-delivery --queue=shop-delivery --stop-when-empty`.
3. Unesite `MERCHANTPRO_KEY` i `MERCHANTPRO_SECRET` za ovlašćeni PlayWorld pristup. U administraciji otvorite MerchantPro, testirajte konekciju i uvezite jedan proizvod po ID-u. Potvrdite varijante, cenu i dostupnost pre aktiviranja.
4. Objavite sopstvene uslove prodaje i kontakt podatke. Za produkcijski checkout postavite `SHOP_ACCEPT_ORDERS=true`. Napravite probnu porudžbinu, potvrdite uplatu u administraciji, unesite testni sadržaj i proverite email kupca. Nakon prihvatanja poruke od email transporta porudžbina prelazi u „Isporučeno“.
5. Ostavite `PLAYWORLD_RESELLER_TOKEN` praznim dok PlayWorld B2B gateway nije konfigurisan i verifikovan. MerchantPro katalog i reseller nabavka koriste odvojene integracije.

Za postojeću instalaciju primenite migracije komandom `php artisan migrate --force` uz prethodni backup. Ovaj ZIP je za čistu instalaciju.
