<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Autorola\AutorolaWriteGuard;
use App\Services\Autorola\Exceptions\AutorolaException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(AutorolaWriteGuard::class)]
#[CoversClass(AutorolaException::class)]
final class AutorolaWriteGuardTest extends TestCase
{
    public function test_reads_and_the_login_are_allowed(): void
    {
        $this->expectNotToPerformAssertions();
        $guard = $this->app->make(AutorolaWriteGuard::class);

        $guard->assertAllowed('GET', 'rest/users/jwt');
        $guard->assertAllowed('GET', 'api/v1/trades/purchases');
        $guard->assertAllowed('post', '/rest/users/login');
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function writeProvider(): iterable
    {
        yield 'placing a bid' => ['POST', 'api/bids/v1/123/456'];
        yield 'changing the account' => ['PUT', 'rest/users/4242'];
        yield 'removing a favourite' => ['DELETE', 'rest/favorites/1'];
        yield 'another login step' => ['POST', 'rest/users/login/otp'];
    }

    #[DataProvider('writeProvider')]
    public function test_every_other_write_is_refused(string $method, string $path): void
    {
        $this->expectException(AutorolaException::class);
        $this->expectExceptionMessage(\sprintf('Refused to send %s %s to Autorola, because the integration may only read.', $method, $path));

        $this->app->make(AutorolaWriteGuard::class)->assertAllowed($method, $path);
    }
}
