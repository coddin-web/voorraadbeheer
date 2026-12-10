<?php

declare(strict_types=1);

namespace App\Services\Lots;

use Illuminate\Support\Str;

/**
 * Auction platforms write the same make in different ways: Autorola sends both "VW" and
 * "VOLKSWAGEN", the Dutch vehicle register writes "CITROEN" and "MC LAREN". A make is compared
 * without case, accents, spaces and punctuation, and a known make gets one canonical name, so
 * lots from every platform can be filtered on the same make. Only unambiguous abbreviations are
 * listed: "RR" (Rolls-Royce or Range Rover), "Merc" (Mercedes or Mercury), model lines such as
 * Range Rover and sub-brands such as Mercedes-AMG are deliberately left as delivered. An unknown
 * make is stored as delivered as well.
 */
final class NormalizeMake
{
    /**
     * The canonical name as the manufacturer writes it, with the abbreviations and other names
     * that platforms and the Dutch vehicle register (RDW) use for it. Spellings that only differ
     * in case, accents, spaces or punctuation need no alias.
     *
     * @var array<string, list<string>>
     */
    private const array ALIASES_BY_MAKE = [
        'Abarth' => ['Fiat Abarth'],
        'Alfa Romeo' => ['Alfa'],
        'Alpina' => ['BMW Alpina'],
        'Alpine' => [
            'Alpine Renault',
            'Renault Alpine',
        ],
        'Aston Martin' => [],
        'Audi' => ['Quattro'],
        'Bentley' => [],
        'BMW' => ['BMW i'],
        'Bugatti' => [],
        'Buick' => [],
        'BYD' => [],
        'Cadillac' => [],
        'Caterham' => ['Caterham Cars Ltd'],
        'Chery' => [],
        'Chevrolet' => ['Chevy'],
        'Chrysler' => [],
        'Citroën' => ['Automobiles Citroën'],
        'CUPRA' => [],
        'Dacia' => [],
        'Daihatsu' => [],
        'Dodge' => [],
        'Donkervoort' => [],
        'DS Automobiles' => ['DS'],
        'Ferrari' => [],
        'Fiat' => [],
        'Ford' => ['Ford CNG Technik'],
        'Geely' => [],
        'Genesis' => [],
        'GMC' => ['General Motors GMC'],
        'GWM' => [
            'Great Wall',
            'Great Wall Motor',
            'Great Wall Motor Company',
        ],
        'Honda' => [],
        'Hyundai' => [],
        'Infiniti' => ['Infinity'],
        'INEOS' => [],
        'Isuzu' => [],
        'Jaecoo' => [],
        'Jaguar' => ['Jaguar Cars'],
        'Jeep' => [],
        'KGM' => ['KG Mobility'],
        'Kia' => ['Kia Motors'],
        'Lada' => [
            'Lada VAZ',
            'VAZ',
        ],
        'Lamborghini' => [
            'Automobili Lamborghini',
            'Automobili Lamborghini S.',
        ],
        'Lancia' => [],
        'Land Rover' => [],
        'Leapmotor' => [],
        'LEVC' => [],
        'Lexus' => [],
        'Lincoln' => [],
        'Lotus' => [],
        'Lucid' => ['Lucid Motors'],
        'Lynk & Co' => [],
        'Maserati' => [],
        'Mazda' => [],
        'McLaren' => [],
        'Mercedes-Benz' => [
            'Mercedes',
            'MB',
            'Benz',
            'Daimler-Benz',
            'DaimlerChrysler AG',
        ],
        'MG' => ['MG Motor'],
        'MINI' => [],
        'Mitsubishi' => [],
        'Morgan' => [
            'Morgan Motor Company',
            'Morgan Motor Company Ltd',
        ],
        'NIO' => [],
        'Nissan' => [],
        'Omoda' => [],
        'Opel' => [],
        'Peugeot' => [],
        'Polestar' => [],
        'Porsche' => [],
        'RAM' => [],
        'Renault' => ['Renault Sport'],
        'Rolls-Royce' => [],
        'Saab' => [],
        'SEAT' => [],
        'Škoda' => [],
        'smart' => ['Micro Compact Car smart'],
        'Subaru' => [],
        'Suzuki' => [],
        'Tesla' => ['Tesla Motors'],
        'Toyota' => [],
        'Volkswagen' => ['VW'],
        'Volvo' => [],
        'XPENG' => [],
        'Zeekr' => [],
    ];

    /**
     * @var array<string, string>|null
     */
    private ?array $makesByKey = null;

    public function handle(?string $make): ?string
    {
        if ($make === null || \trim($make) === '') {
            return null;
        }

        $makesByKey = $this->makesByKey();
        $key = self::key($make);

        if (\array_key_exists($key, $makesByKey)) {
            return $makesByKey[$key];
        }

        return \trim($make);
    }

    /**
     * Uppercase without accents, spaces and punctuation, so "Citroën", "CITROEN" and "citroen"
     * are the same make, as are "LYNK&CO" and "Lynk & Co".
     */
    public static function key(string $make): string
    {
        return (string) \preg_replace('/[^A-Z0-9]/', '', \strtoupper(Str::ascii($make)));
    }

    /**
     * @return array<string, list<string>>
     */
    public static function aliasesByMake(): array
    {
        return self::ALIASES_BY_MAKE;
    }

    /**
     * @return array<string, string>
     */
    private function makesByKey(): array
    {
        if ($this->makesByKey !== null) {
            return $this->makesByKey;
        }

        $makesByKey = [];

        foreach (self::ALIASES_BY_MAKE as $make => $aliases) {
            foreach ([$make, ...$aliases] as $name) {
                $makesByKey[self::key($name)] = $make;
            }
        }

        return $this->makesByKey = $makesByKey;
    }
}
