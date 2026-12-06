# GameStore

Laravel 13 aplikacija za digitalne igre, fizičke proizvode i servis konzola. Prodajni i nabavni iznosi u bazi su u parama. PlayWorld katalog se čita kroz autorizovani MerchantPro API.

## Lokalna provera

1. Koristite PHP 8.5 ili noviji. Na razvojnom računaru pokrenite `composer install`, kopirajte `.env.example` u `.env`, pokrenite `php artisan key:generate` i napravite prazan `database/database.sqlite`.
2. Pokrenite `php artisan migrate`.
3. Po želji učitajte demonstracioni katalog komandom `php artisan db:seed --class=DemoStoreSeeder`. Seeder radi samo kada je `APP_ENV` podešen na `local` ili `testing`. Koristite posebnu demonstracionu bazu.
4. Kreirajte administratora komandom `php artisan shop:admin admin@example.test`.
5. Pokrenite `php artisan serve`. Administracija je na `/admin`.
6. Pokrenite `php artisan test` za automatizovane provere na SQLite memorijskoj bazi.

## Instalacija na cPanel

Potrebni su PHP 8.5+ za domen i Cron CLI, PDO MySQL, cURL, OpenSSL, mbstring, DOM, Fileinfo i standardne Laravel PHP ekstenzije. Preporučeni su najmanje 256 MB PHP memorije, MySQL 8 ili MariaDB 10.6+, Apache/LiteSpeed sa pravilima prepisivanja, HTTPS i izlazni HTTPS kada se koristi dobavljački API. MySQL/MariaDB na ciljnom hostingu nisu testirani u razvoju ove distribucije.

1. U File Manageru raspakujte arhivu u privatni direktorijum, na primer `/home/CPANEL_USER/gamestore`.
2. Kreirajte praznu bazu i posebnog korisnika u **MySQL Databases**. Povežite korisnika sa tom bazom i dodelite mu dozvole za migracije i redovan rad.
3. Podesite document root na `/home/CPANEL_USER/gamestore/public`. Ako domen mora da koristi `public_html`, kopirajte samo sadržaj `public`, uključujući `.htaccess`, u `public_html`. U kopiji `index.php` usmerite svaku putanju koja polazi od `__DIR__.'/../` ka privatnom `/home/CPANEL_USER/gamestore/`. U kopiji `install.php` podesite `$root = '/home/CPANEL_USER/gamestore';`. Nemojte kopirati ostatak projekta u javni direktorijum.
4. U privatnom `storage/app/install-token.txt` sačuvajte jednokratnu nasumičnu vrednost od najmanje 32 karaktera. Otvorite `https://VAŠ-DOMEN/install.php` i unesite token, podatke baze i administratora. `storage`, `bootstrap/cache` i privatni direktorijum aplikacije moraju biti upisivi za PHP tokom instalacije. Posle uspešne instalacije uklonite javni `install.php`. Nikad ne brišite `.env` ili oznaku `storage/app/installed` radi ponovne instalacije postojećeg sistema.
5. U administraciji unesite poslovne podatke, bankovni račun i uslove. Kreirajte kategorije i uvezite ili dodajte proizvode. Ručno proverite prikaz, isporuku i uplate pre otvaranja za kupce.
6. U Cron Jobs dodajte `*/5 * * * * /PUTANJA/DO/PHP85 /home/CPANEL_USER/gamestore/artisan schedule:run`. Koristite putanju koju prikazuje hosting. Sinhronizacija se pokreće na 15 minuta u malim serijama, a queue worker na 5 minuta sa vremenskim ograničenjem.
7. Za SMTP podesite privatni `.env`: `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` i `MAIL_FROM_NAME`. Za implicitni TLS postavite `MAIL_SCHEME=smtps`; inače koristite vrednosti koje zahteva SMTP provajder. Email potvrda porudžbine koristi database queue.

Proverite da `/.env`, privatni direktorijumi i logovi vraćaju 403 ili 404. Produkcioni paket sadrži Composer pakete i gotove CSS/JS resurse. Node.js nije potreban na hostingu.

## Administracija

- **Kategorije** upravljaju lokalnim nazivima i vidljivošću u prodavnici.
- **Proizvodi** uređuju lokalnu prezentaciju, tip proizvoda, varijante, prodajne i nabavne cene i količinu. U polju procentualnog dodatka 100 znači 1%. Ako upišete nabavnu cenu i dodatak, sistem računa prodajnu cenu. U ostalim slučajevima koristi se ručna cena. Kalkulator prikazuje razliku, markup i bruto maržu.
- **Porudžbine** omogućavaju potvrdu uplate i ručnu isporuku. Kupac otvara privatni link koji dobija na potvrdi porudžbine. Otkazivanje neplaćene porudžbine vraća rezervisanu zalihu.
- **Servis** prikazuje zahteve i ažurira kupčev privatni pregled statusa.
- **Podešavanja** uređuju kontakt, platne instrukcije i osnovne informativne stranice.

## MerchantPro

U privatni `.env` unesite `MERCHANTPRO_KEY` i `MERCHANTPRO_SECRET` dobijene od ovlašćenog vlasnika dobavljačkog naloga. U administraciji pokrenite test konekcije i uvezite izabrani proizvod po API identifikatoru. Direktni adapter koristi MerchantPro REST v2 Basic Auth i `GET /api/v2/products/{id}`. API varijante i dostupnost se čuvaju lokalno. Uvoz kreira nacrt. Uvezene varijante bez ručne prodajne cene koriste PlayWorld cenu sa fiksnim dodatkom od 800 RSD. Dodatak je podesiv u administraciji. Dogovorena reseller nabavna cena ostaje odvojeno polje za nabavku i operativne izveštaje.

Dokumentacija: [MerchantPro API Overview](https://www.merchantpro.bg/help/kb/api/merchantpro-api-overview), [Products API](https://www.merchantpro.bg/help/kb/api/api-products), [Orders API](https://www.merchantpro.bg/help/kb/api/api-orders).

## Reseller gateway

Ovaj ugovor je predlog za zaseban PlayWorld B2B servis. U produkciji ostavite `PLAYWORLD_RESELLER_TOKEN` praznim dok servis i ugovor nisu implementirani i potvrđeni. Nakon potvrde uplate, ručna akcija sa odgovarajućim tokenom šalje zahtev na predloženi host `https://reseller.playworld.rs`.

- `POST /v1/orders` prima Bearer token i `Idempotency-Key`. Telo sadrži `currency: RSD` i `items` sa `product_id`, opcionim `variant_id`, `quantity` i `max_unit_cost_minor`.
- Gateway u jednoj transakciji proverava autorizovane artikle, trenutne cene, raspoloživost i saldo. Ne preuzima podatke krajnjeg kupca. Na istom tokenu i ključu vraća isti rezultat za isti zahtev, odnosno konflikt ako se telo razlikuje. Uspešan odgovor sadrži stabilni tekstualni `id`.
- `GET /v1/orders/by-key/{key}` vraća `id` i `status` iz skupa `submitted`, `processing`, `fulfilled`, `rejected`. Nakon prekida komunikacije lokalna evidencija traži usaglašavanje. Ops tim proverava zahtev po istom ključu pre bilo kakve nove kupovine.
- Isporuka je ručna. Za automatizaciju dodajte odvojeni kontrolisani pristup isporuci, potpisanu notifikaciju ili polling i izolovan skladišni tok sa audit evidencijom.

## Backup i ažuriranje

Izvezite bazu iz phpMyAdmin-a i napravite privatnu kopiju `.env` sa postojećim `APP_KEY`, kao i privatnog `storage` direktorijuma. Sačuvajte backup šifrovan i van public direktorijuma. Testirajte vraćanje na odvojenom okruženju. Bez originalnog application key-a privatni sadržaj isporuke ne može da se dešifruje.

Pre ažuriranja napravite backup i probajte novu verziju na odvojenoj bazi. Zadržite `.env`, podatke i privatni storage. Za verzije koje menjaju bazu pokrenite `php artisan migrate --force` preko dostupnog PHP CLI-ja. Očistite keš komandom `php artisan optimize:clear`.

## Obuhvat ove verzije

Ovo je funkcionalna parcijalna isporuka. Implementirani su Laravel katalog, namenski Laravel admin, uvoz po ID-u i periodična sinhronizacija dostupnosti, varijante, ručna cena i kalkulator dodatka po varijanti, korpa, dve opcije naručivanja, ručna uplata i šifrovana isporuka, servisni zahtevi, osnovni operativni pregled, informativne stranice, autentifikacija sa administratorskim pristupom, sitemap i instalacioni čarobnjak.

Preostaju Filament, Tailwind/Alpine prema specifikaciji, administratorski 2FA i granularne uloge, nalog kupca i lista želja, grupni import i automatski B2B cenovnik, puna pravila cena i promocija, više modela dobavljačkog poravnanja, automatska nabavka i digitalna isporuka, detaljna evidencija zaliha, napredni CMS i SEO, IPS QR, istorijske verzije pravnih dokumenata, kompletna email pokrivenost i detaljni finansijski izveštaji. Produkcijski MerchantPro, reseller gateway, HTTPS/MySQL instalacija, cPanel i tražene širine prikaza nisu end-to-end potvrđeni.

## Digitalni checkout i email isporuka

Gost za digitalnu porudžbinu unosi email i telefon, a ime i adresa se traže za porudžbine sa fizičkim proizvodom. Potvrda porudžbine i digitalna isporuka koriste database red `shop-delivery`. Nakon potvrde uplate administrator unosi sadržaj isporuke, koji se u bazi čuva šifrovano. Status prelazi u „Isporučeno“ tek kada email transport prihvati poruku. Neuspešno slanje se vidi u administraciji i može se pokrenuti ponovo. SMTP prihvatanje ne verifikuje prijem u inbox.

Produkcijski checkout zahteva objavljene uslove prodaje, SMTP ili Sendmail i `SHOP_ACCEPT_ORDERS=true`. Za red i periodičnu sinhronizaciju potreban je scheduler. Podešavanje i provera su opisani u `deploy/cpanel/INSTALACIJA.md`.


## Interni email za porudžbine i servis

U **Admin → Podešavanja** unesite operativnu adresu za sve nove porudžbine i servisne zahteve. Dodatna adresa dobija samo nove porudžbine iz prodavnice. Interni email sadrži referencu i link do administracije. Operater može uneti sadržaj isporuke u panel nakon potvrde uplate, a isporuka kupcu ide putem konfigurisanog SMTP servera. Interna obaveštenja koriste isti `shop-delivery` red i Cron.

## Osvežavanje PlayWorld kataloga

`php artisan shop:sync` proverava strane kataloga i osvežava dostupnost i referentne cene. Za proizvode sa promenjenim datumom ili nove proizvode preuzima detalje, do 30 detaljnih zahteva po ciklusu. Cron poziva scheduler, a scheduler pokreće ovaj posao na 15 minuta. Za lokalnu proveru može se pokrenuti `php artisan schedule:work` ili direktno `php artisan shop:sync`.

`php artisan shop:apply-cached-catalog` ponovo primenjuje postojeće API snimke bez mrežnih zahteva. Osnovni proizvodi sa dodatnim opcijama uzimaju osnovnu cenu i dodatak iz API-ja. Te opcije se prikazuju u prodavnici, a za nabavku kroz reseller gateway traže posebnu podršku za dobavljačke opcije.
