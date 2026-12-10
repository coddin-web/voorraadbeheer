<?php

declare(strict_types=1);

namespace App\Services\Autorola;

use App\Data\AutorolaSessionData;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;

/**
 * Keeps the Autorola session between jobs, so one import run logs in once instead of once per
 * purchase. The token is encrypted, because the cache lives in the database. A rejected login
 * is remembered as well, so no later job tries the same wrong credentials again.
 */
final class AutorolaSessionStore
{
    public const string LOGIN_REJECTED_KEY = 'autorola:login-rejected';

    private const string SESSION_KEY = 'autorola:session';

    private const int LOGIN_PAUSE_HOURS = 24;

    public function __construct(
        private readonly Repository $cache,
        private readonly Encrypter $encrypter,
    ) {
    }

    public function get(): ?AutorolaSessionData
    {
        $encrypted = $this->cache->get(self::SESSION_KEY);

        if (!\is_string($encrypted)) {
            return null;
        }

        try {
            $stored = $this->encrypter->decrypt($encrypted);
        } catch (DecryptException) {
            $this->forget();

            return null;
        }

        $userId = \is_array($stored) && \array_key_exists('user_id', $stored) ? $stored['user_id'] : null;
        $token = \is_array($stored) && \array_key_exists('token', $stored) ? $stored['token'] : null;
        $expiresAt = \is_array($stored) && \array_key_exists('expires_at', $stored) ? $stored['expires_at'] : null;

        if (!\is_int($userId) || !\is_string($token) || !\is_int($expiresAt)) {
            $this->forget();

            return null;
        }

        return new AutorolaSessionData(
            userId: $userId,
            token: $token,
            expiresAt: CarbonImmutable::createFromTimestamp($expiresAt, 'UTC'),
        );
    }

    public function put(AutorolaSessionData $session): void
    {
        $this->cache->put(
            self::SESSION_KEY,
            $this->encrypter->encrypt([
                'user_id' => $session->userId,
                'token' => $session->token,
                'expires_at' => $session->expiresAt->getTimestamp(),
            ]),
            $session->expiresAt,
        );
    }

    public function forget(): void
    {
        $this->cache->forget(self::SESSION_KEY);
    }

    public function markLoginRejected(): void
    {
        $this->forget();
        $this->cache->put(self::LOGIN_REJECTED_KEY, true, CarbonImmutable::now()->addHours(self::LOGIN_PAUSE_HOURS));
    }

    public function isLoginRejected(): bool
    {
        return $this->cache->get(self::LOGIN_REJECTED_KEY) === true;
    }
}
