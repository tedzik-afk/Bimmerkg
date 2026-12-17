<?php
/**
 * Słownik kodów typu BMW (znaki 4–7 numeru VIN, tzw. VDS / Typschlüssel) → dane modelu.
 *
 * Wpisy ręczne: uzupełniaj wyłącznie danymi sprawdzonymi w katalogu (ETK/ISTA/Bawaria Motors).
 * Format klucza: 4 znaki z VIN (pozycje 4–7), np. dla WBAABCD0…… → 'ABCD'. Przykładowy wpis (wartości poglądowe):
 *
 *   'ABCD' => ['model' => '…', 'body' => 'G20', 'engine_code' => 'B47D20B',
 *              'power' => '… kW / … KM', 'drive' => 'xDrive', 'gearbox' => 'ZF 8HP'],
 *
 * Dodatkowo dekoder sam uczy się kodów typu z odpowiedzi katalogu Bawaria Motors
 * (api/cache/type-codes.json) — wpisy ręczne mają pierwszeństwo.
 */
declare(strict_types=1);

return [
];
