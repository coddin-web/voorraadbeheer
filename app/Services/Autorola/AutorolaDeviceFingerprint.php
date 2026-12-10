<?php

declare(strict_types=1);

namespace App\Services\Autorola;

use App\Services\Autorola\Exceptions\AutorolaException;
use Illuminate\Contracts\Filesystem\Factory;

/**
 * The Autorola web app sends a fingerprint with every login: the SHA-256 of a random device token
 * that the browser keeps in a cookie. The integration keeps its token on disk, so Autorola sees
 * the same device every morning instead of a new one.
 */
final class AutorolaDeviceFingerprint
{
    private const string DISK = 'local';

    private const string TOKEN_PATH = 'autorola/device-token';

    private const int TOKEN_BYTES = 32;

    public function __construct(
        private readonly Factory $filesystem,
    ) {
    }

    /**
     * @throws AutorolaException
     */
    public function fingerprint(): string
    {
        return \hash('sha256', $this->deviceToken());
    }

    /**
     * @throws AutorolaException
     */
    private function deviceToken(): string
    {
        $disk = $this->filesystem->disk(self::DISK);
        $storedToken = $disk->exists(self::TOKEN_PATH) ? $disk->get(self::TOKEN_PATH) : null;

        if (\is_string($storedToken) && \trim($storedToken) !== '') {
            return \trim($storedToken);
        }

        $token = \rtrim(\strtr(\base64_encode(\random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');

        if (!$disk->put(self::TOKEN_PATH, $token)) {
            throw AutorolaException::couldNotStoreDeviceToken();
        }

        return $token;
    }
}
