<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Everything a notification about a failure shows. The trace never contains call arguments,
 * so tokens and passwords passed to a function cannot end up in a notification.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class FailureData extends Data
{
    private const int MAX_TRACE_FRAMES = 10;

    /**
     * @param list<string> $causes
     * @param list<string> $trace
     */
    public function __construct(
        public readonly string $source,
        public readonly string $message,
        public readonly ?int $statusCode,
        public readonly ?string $exceptionClass,
        public readonly ?string $exceptionMessage,
        public readonly ?string $location,
        public readonly array $causes,
        public readonly array $trace,
        public readonly CarbonImmutable $occurredAt,
    ) {
    }

    public static function fromThrowable(string $source, string $message, ?\Throwable $exception = null): self
    {
        $causes = [];
        $previous = $exception?->getPrevious();

        while ($previous !== null) {
            $causes[] = \sprintf('%s: %s', $previous::class, $previous->getMessage());
            $previous = $previous->getPrevious();
        }

        return new self(
            source: $source,
            message: $message,
            statusCode: $exception === null ? null : self::statusCodeOf($exception),
            exceptionClass: $exception === null ? null : $exception::class,
            exceptionMessage: $exception?->getMessage(),
            location: $exception === null ? null : \sprintf('%s:%d', self::relativePath($exception->getFile()), $exception->getLine()),
            causes: $causes,
            trace: $exception === null ? [] : self::traceOf($exception),
            occurredAt: CarbonImmutable::now(),
        );
    }

    /**
     * Autorola and freecurrencyapi.com exceptions carry the HTTP status as their code; other
     * codes, such as database error codes, are no status code.
     */
    private static function statusCodeOf(\Throwable $exception): ?int
    {
        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode();
        }

        if ($exception instanceof RequestException) {
            return $exception->response->status();
        }

        $code = $exception->getCode();

        return \is_int($code) && $code >= 100 && $code <= 599 ? $code : null;
    }

    /**
     * @return list<string>
     */
    private static function traceOf(\Throwable $exception): array
    {
        $trace = [];

        foreach (\array_slice($exception->getTrace(), 0, self::MAX_TRACE_FRAMES) as $frame) {
            $function = (\array_key_exists('class', $frame) ? $frame['class'] . ($frame['type'] ?? '::') : '') . $frame['function'] . '()';
            $trace[] = \array_key_exists('file', $frame)
                ? \sprintf('%s:%d %s', self::relativePath($frame['file']), ($frame['line'] ?? 0), $function)
                : $function;
        }

        return $trace;
    }

    private static function relativePath(string $path): string
    {
        $basePath = \rtrim(base_path(), '/') . '/';

        return \str_starts_with($path, $basePath) ? \substr($path, \strlen($basePath)) : $path;
    }
}
