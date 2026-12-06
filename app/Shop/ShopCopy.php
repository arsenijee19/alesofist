<?php

namespace App\Shop;

final class ShopCopy
{
    public static function clean(string $text): string
    {
        return str_replace('—', ' · ', $text);
    }

    public static function defaultPolicy(string $key): string
    {
        return match ($key) {
            'terms' => "Poručivanje\nProverite izabrani proizvod, varijantu, cenu i email adresu pre slanja porudžbine. Za kupovinu nije potrebna registracija.\n\nPlaćanje i isporuka\nDostupni načini plaćanja prikazuju se pri poručivanju. Digitalnu isporuku šaljemo na email nakon potvrde uplate. Za fizičke proizvode uslovi dostave dogovaraju se sa kupcem.\n\nPodrška i prava kupca\nZa pitanja o porudžbini, reklamacije ili odustanak javite se preko stranice Kontakt i navedite broj porudžbine. Prava kupca ostvaruju se u skladu sa važećim propisima.",
            'privacy' => "Za obradu porudžbine koristimo email i telefon. Za fizičku dostavu tražimo i podatke primaoca i adresu. Za pitanja o podacima ili zahtev za ostvarivanje prava koristite stranicu Kontakt.",
            'claims' => "Za reklamaciju se javite preko stranice Kontakt. Navedite broj porudžbine i opišite problem kako bismo mogli da proverimo kupovinu. Sačuvajte potvrdu porudžbine i relevantnu komunikaciju.",
            default => '',
        };
    }
}
