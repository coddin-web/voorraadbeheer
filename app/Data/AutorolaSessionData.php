<?php

declare(strict_types=1);

namespace App\Data;

use App\Services\Autorola\Exceptions\AutorolaException;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\Hidden;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class AutorolaSessionData extends Data
{
    /**
     * The token is hidden, so it never ends up in an array, JSON or log line made from this object.
     */
    public function __construct(
        public readonly int $userId,
        #[Hidden]
        public readonly string $token,
        public readonly CarbonImmutable $expiresAt,
    ) {
    }

    /**
     * The login response is validated here, so the rest of the application can trust the typed
     * session. The expiry is read from the token itself; its signature is Autorola's to check.
     *
     * @param array<mixed> $response
     *
     * @throws AutorolaException
     */
    public static function fromResponse(array $response): self
    {
        $userId = self::value($response, 'userId');
        $token = self::value($response, 'authenticationToken');

        if (\is_string($userId) && \ctype_digit($userId)) {
            $userId = (int) $userId;
        }

        if (!\is_int($userId) || !\is_string($token) || $token === '') {
            throw AutorolaException::malformedResponse();
        }

        $expiresAt = self::expiryOf($token);

        if (!$expiresAt->isFuture()) {
            throw AutorolaException::malformedResponse();
        }

        return new self(
            userId: $userId,
            token: $token,
            expiresAt: $expiresAt,
        );
    }

    /**
     * @throws AutorolaException
     */
    private static function expiryOf(string $token): CarbonImmutable
    {
        $parts = \explode('.', $token);

        if (\count($parts) !== 3) {
            throw AutorolaException::malformedResponse();
        }

        $encodedPayload = \strtr($parts[1], '-_', '+/');
        $payload = \base64_decode(\str_pad($encodedPayload, (\strlen($encodedPayload) + (4 - \strlen($encodedPayload) % 4) % 4), '='), true);

        if ($payload === false) {
            throw AutorolaException::malformedResponse();
        }

        try {
            $claims = \json_decode($payload, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw AutorolaException::malformedResponse($exception);
        }

        $expiry = \is_array($claims) ? self::value($claims, 'exp') : null;

        if (!\is_int($expiry)) {
            throw AutorolaException::malformedResponse();
        }

        return CarbonImmutable::createFromTimestamp($expiry, 'UTC');
    }

    /**
     * @param array<mixed> $response
     */
    private static function value(array $response, string $key): mixed
    {
        return \array_key_exists($key, $response) ? $response[$key] : null;
    }
}
