<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\FailureData;
use App\Notifications\FailureNotification;
use App\Services\Autorola\Exceptions\AutorolaException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(FailureNotification::class)]
final class FailureNotificationTest extends TestCase
{
    public function test_the_channels_come_from_the_config(): void
    {
        Config::set('notifications.failure.channels', ['mail', 'slack']);

        self::assertSame(['mail', 'slack'], (new FailureNotification($this->failure()))->via(new AnonymousNotifiable()));
    }

    public function test_the_mail_shows_the_status_code_and_the_content_of_the_exception(): void
    {
        $this->app->setLocale('nl');

        $mail = (new FailureNotification($this->failure()))->toMail(new AnonymousNotifiable());
        $lines = \implode("\n", \array_map(fn (mixed $line): string => \is_string($line) ? $line : '', $mail->introLines));

        self::assertSame('Storing in Autorola: Autorola responded with HTTP status 503.', $mail->subject);
        self::assertSame('error', $mail->level);
        self::assertStringContainsString('Statuscode: 503', $lines);
        self::assertStringContainsString('Melding: Importing Autorola purchase 1000001 failed.', $lines);
        self::assertStringContainsString('Exceptie: ' . AutorolaException::class, $lines);
        self::assertStringContainsString('Inhoud van de exceptie: Autorola responded with HTTP status 503.', $lines);
        self::assertStringContainsString('Locatie: app/Services/Autorola/Exceptions/AutorolaException.php:', $lines);
        self::assertStringContainsString('Stacktrace:', $lines);
    }

    public function test_an_unknown_status_code_says_so(): void
    {
        $this->app->setLocale('nl');
        $failure = FailureData::fromThrowable('Autorola', 'Something broke.', new \RuntimeException('Something broke.'));

        $mail = (new FailureNotification($failure))->toMail(new AnonymousNotifiable());

        self::assertContains('Statuscode: onbekend', $mail->introLines);
    }

    private function failure(): FailureData
    {
        return FailureData::fromThrowable('Autorola', 'Importing Autorola purchase 1000001 failed.', AutorolaException::fromStatus(503));
    }
}
