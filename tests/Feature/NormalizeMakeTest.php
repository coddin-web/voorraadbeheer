<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Lots\NormalizeMake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(NormalizeMake::class)]
final class NormalizeMakeTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string|null, 1: string|null}>
     */
    public static function makeProvider(): iterable
    {
        yield 'an abbreviation' => ['VW', 'Volkswagen'];
        yield 'an abbreviation with dots' => ['V.W.', 'Volkswagen'];
        yield 'uppercase' => ['VOLKSWAGEN', 'Volkswagen'];
        yield 'without accents' => ['CITROEN', 'Citroën'];
        yield 'without a hyphen' => ['ROLLS ROYCE', 'Rolls-Royce'];
        yield 'with a space in the name' => ['MC LAREN', 'McLaren'];
        yield 'without spaces around the ampersand' => ['LYNK&CO', 'Lynk & Co'];
        yield 'a short name' => ['Mercedes', 'Mercedes-Benz'];
        yield 'a manufacturer entity name' => ['TESLA MOTORS', 'Tesla'];
        yield 'surrounding whitespace' => ['  bmw ', 'BMW'];
        yield 'an ambiguous abbreviation' => ['RR', 'RR'];
        yield 'a model line' => ['RANGE ROVER', 'RANGE ROVER'];
        yield 'an unknown make' => [' KOENIGSEGG ', 'KOENIGSEGG'];
        yield 'an empty make' => ['  ', null];
        yield 'no make' => [null, null];
    }

    #[DataProvider('makeProvider')]
    public function test_it_gives_a_known_make_its_canonical_name(?string $make, ?string $expected): void
    {
        self::assertSame($expected, (new NormalizeMake())->handle($make));
    }

    public function test_no_name_points_to_two_makes(): void
    {
        $makesByKey = [];

        foreach (NormalizeMake::aliasesByMake() as $make => $aliases) {
            foreach ([$make, ...$aliases] as $name) {
                $key = NormalizeMake::key($name);
                self::assertNotSame('', $key, $name);
                self::assertSame($make, ($makesByKey[$key] ?? $make), \sprintf('"%s" points to both %s and %s.', $name, ($makesByKey[$key] ?? ''), $make));
                $makesByKey[$key] = $make;
            }
        }
    }
}
