<?php
/**
 * Lokalne (offline) odczytanie podstawowych danych z numeru VIN zgodnie z ISO 3779.
 * Nie zawiera danych katalogowych BMW — model, silnik i kody SA pochodzą z dostawcy katalogu
 * (api/lib/bawaria.php). Ten moduł zawsze działa i służy jako zabezpieczenie.
 */
declare(strict_types=1);

function bk_vin_normalize(string $vin): string
{
    return strtoupper(preg_replace('/[\s-]+/', '', $vin) ?? '');
}

/** Akceptuje pełny 17-znakowy VIN albo 7 ostatnich znaków (krótki VIN używany w katalogach BMW, np. D967945). */
function bk_vin_valid(string $vin): bool
{
    return (bool) preg_match('/^(?:[A-HJ-NPR-Z0-9]{7}|[A-HJ-NPR-Z0-9]{17})$/', $vin);
}

function bk_vin_is_full(string $vin): bool
{
    return strlen($vin) === 17;
}

/** 7 ostatnich znaków VIN (litera zakładu + numer seryjny) — klucz w katalogu BMW, cache i historii konta. */
function bk_vin7(string $vin): string
{
    return substr($vin, -7);
}

function bk_vin_local_decode(string $vin): array
{
    if (!bk_vin_is_full($vin)) {
        // Krótki VIN nie zawiera producenta, typu ani rocznika — te dane poda dopiero katalog.
        return [
            'vin' => $vin, 'manufacturer' => '', 'is_bmw_group' => null, 'type_code' => '',
            'model_year_hint' => '', 'serial' => $vin, 'short_vin' => $vin,
        ];
    }
    $wmi = substr($vin, 0, 3);
    $makers = [
        'WBA' => 'BMW AG (samochody osobowe)',
        'WBS' => 'BMW M GmbH',
        'WBY' => 'BMW i',
        'WB1' => 'BMW Motorrad',
        '4US' => 'BMW (USA, Spartanburg)',
        '5UX' => 'BMW SAV (USA, Spartanburg)',
        '5YM' => 'BMW M SAV (USA, Spartanburg)',
        'LBV' => 'BMW Brilliance (Chiny)',
        'WMW' => 'MINI',
    ];
    $yearCodes = ['A' => 2010, 'B' => 2011, 'C' => 2012, 'D' => 2013, 'E' => 2014, 'F' => 2015, 'G' => 2016, 'H' => 2017,
        'J' => 2018, 'K' => 2019, 'L' => 2020, 'M' => 2021, 'N' => 2022, 'P' => 2023, 'R' => 2024, 'S' => 2025,
        'T' => 2026, 'V' => 2027, 'W' => 2028, 'X' => 2029, 'Y' => 2030,
        '1' => 2001, '2' => 2002, '3' => 2003, '4' => 2004, '5' => 2005, '6' => 2006, '7' => 2007, '8' => 2008, '9' => 2009];
    $yearChar = $vin[9];
    return [
        'vin' => $vin,
        'manufacturer' => $makers[$wmi] ?? 'Producent spoza listy BMW (' . $wmi . ')',
        'is_bmw_group' => isset($makers[$wmi]),
        'type_code' => substr($vin, 3, 4),
        'model_year_hint' => isset($yearCodes[$yearChar]) ? (string) $yearCodes[$yearChar] : '',
        'serial' => substr($vin, 10, 7),
        'short_vin' => substr($vin, 10, 7),
    ];
}
