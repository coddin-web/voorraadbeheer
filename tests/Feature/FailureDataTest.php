<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\FailureData;
use App\Services\Autorola\Exceptions\AutorolaException;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

#[CoversClass(FailureData::class)]
final class FailureDataTest extends TestCase
{
    /**
     * @return iterable<string, array{0: \Throwable, 1: int|null}>
     */
    public static function statusCodeProvider(): iterable
    {
        yield 'an Autorola error status' => [AutorolaException::fromStatus(503), 503];
        yield 'an HTTP exception' => [new HttpException(404), 404];
        yield 'a failed HTTP client request' => [new RequestException(new Response(new Psr7Response(429))), 429];
        yield 'an exception without a code' => [new \RuntimeException('Something broke.'), null];
        yield 'a code that is no HTTP status' => [new \RuntimeException('Database error.', 2002), null];
    }

    #[DataProvider('statusCodeProvider')]
    public function test_it_reads_the_status_code_of_the_exception(\Throwable $exception, ?int $expectedStatusCode): void
    {
        self::assertSame($expectedStatusCode, FailureData::fromThrowable('Autorola', 'Importing failed.', $exception)->statusCode);
    }

    public function test_it_keeps_the_content_of_the_exception_and_its_causes(): void
    {
        $cause = new \RuntimeException('cURL error 28: timed out');
        $exception = new \LogicException('Could not connect to Autorola.', 0, $cause);
        $line = (__LINE__ - 1);

        $failure = FailureData::fromThrowable('Autorola', 'Importing Autorola purchase 1000001 failed.', $exception);

        self::assertSame('Autorola', $failure->source);
        self::assertSame('Importing Autorola purchase 1000001 failed.', $failure->message);
        self::assertSame(\LogicException::class, $failure->exceptionClass);
        self::assertSame('Could not connect to Autorola.', $failure->exceptionMessage);
        self::assertSame('tests/Feature/FailureDataTest.php:' . $line, $failure->location);
        self::assertSame(['RuntimeException: cURL error 28: timed out'], $failure->causes);
    }

    public function test_the_trace_shows_where_but_never_the_arguments(): void
    {
        $failure = FailureData::fromThrowable('Autorola', 'Logging in failed.', $this->exceptionThrownWith('secret-password'));

        self::assertNotSame([], $failure->trace);
        self::assertLessThanOrEqual(10, \count($failure->trace));
        self::assertStringContainsString('FailureDataTest->exceptionThrownWith()', $failure->trace[0]);
        self::assertStringNotContainsString('secret-password', \implode("\n", $failure->trace));
    }

    public function test_a_failure_without_an_exception_only_has_the_message(): void
    {
        $failure = FailureData::fromThrowable('Autorola', 'Something needs attention.');

        self::assertNull($failure->statusCode);
        self::assertNull($failure->exceptionClass);
        self::assertSame([], $failure->trace);
    }

    private function exceptionThrownWith(string $password): \RuntimeException
    {
        try {
            throw new \RuntimeException(\sprintf('Rejected a password of %d characters.', \strlen($password)));
        } catch (\RuntimeException $exception) {
            return $exception;
        }
    }
}
