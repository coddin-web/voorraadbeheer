<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\CheckAutorolaLoginCommand;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CheckAutorolaLoginCommand::class)]
final class CheckAutorolaLoginCommandTest extends TestCase
{
    private const string TOKEN_URL = 'https://autorola-api.test/rest/users/jwt';

    private const string LOGIN_URL = 'https://autorola-api.test/rest/users/login';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
        Storage::fake('local');
        Config::set('logging.channels.autorola', Config::array('logging.channels.null'));
        $this->app->setLocale('nl');
    }

    public function test_it_reports_the_user_and_when_the_session_expires(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('anonymous-jwt.json')),
            self::LOGIN_URL => Http::response($this->fixture('login-success.json')),
        ]);

        $this->artisan('autorola:check-login')
            ->expectsOutputToContain('Ingelogd op Autorola als gebruiker 4242. De sessie is geldig tot 2100-01-01 00:00 UTC.')
            ->assertSuccessful();
    }

    public function test_a_failed_login_is_reported_and_fails_the_command(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response($this->fixture('anonymous-jwt.json')),
            self::LOGIN_URL => Http::response(status: 401),
        ]);

        $this->artisan('autorola:check-login')
            ->expectsOutputToContain('Inloggen op Autorola is mislukt: Autorola rejected the username or password (HTTP status 401).')
            ->assertFailed();
    }

    /**
     * @return array<mixed>
     */
    private function fixture(string $name): array
    {
        $contents = \file_get_contents(\dirname(__DIR__) . '/Fixtures/Autorola/' . $name);
        self::assertIsString($contents);

        $decoded = \json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
