<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\FailureNotification;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Loggers\AutorolaLogger;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AutorolaLogger::class)]
final class AutorolaLoggerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('logging.channels.autorola', Config::array('logging.channels.null'));
        Notification::fake();
    }

    public function test_an_error_sends_a_failure_notification_with_the_exception(): void
    {
        AutorolaLogger::error('Importing Autorola purchase 1000001 failed.', AutorolaException::fromStatus(503));

        Notification::assertSentOnDemand(
            FailureNotification::class,
            fn (FailureNotification $notification): bool => $notification->failure->source === 'Autorola'
                && $notification->failure->statusCode === 503
                && $notification->failure->exceptionMessage === 'Autorola responded with HTTP status 503.',
        );
    }

    public function test_info_and_warnings_send_no_notification(): void
    {
        AutorolaLogger::info('GET rest/users/jwt answered HTTP 200.');
        AutorolaLogger::warning('GET rest/users/jwt could not connect.');

        Notification::assertNothingSent();
    }
}
