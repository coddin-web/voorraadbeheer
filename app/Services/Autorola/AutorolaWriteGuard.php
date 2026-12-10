<?php

declare(strict_types=1);

namespace App\Services\Autorola;

use App\Services\Autorola\Exceptions\AutorolaException;

/**
 * A bid on Autorola is binding, so the integration may only read. Every request passes this
 * guard first: reads are allowed, and a write only when it is the login itself.
 */
final class AutorolaWriteGuard
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_WRITES = [
        'POST rest/users/login',
    ];

    /**
     * @throws AutorolaException
     */
    public function assertAllowed(string $method, string $path): void
    {
        $method = \strtoupper($method);

        if ($method === 'GET') {
            return;
        }

        if (\in_array($method . ' ' . \ltrim($path, '/'), self::ALLOWED_WRITES, true)) {
            return;
        }

        throw AutorolaException::writeNotAllowed($method, $path);
    }
}
