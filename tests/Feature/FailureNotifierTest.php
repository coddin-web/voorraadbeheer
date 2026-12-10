<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\FailureData;
use App\Notifications\FailureNotification;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Notifications\FailureNotifier;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(FailureNotifier::class)]
final class FailureNotifierTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Notification::fake();
    }

    public function test_it_sends_the_failure_to_the_configured_address(): void
    {
        $this->app->make(FailureNotifier::class)->notify($this->failure('Autorola responded with HTTP status 503.'));

        Notification::assertSentOnDemand(
            FailureNotification::class,
            fn (FailureNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['mail']
                && $notifiable->routes['mail'] === ['failures@voorraadbeheer.test']
                && $notification->failure->statusCode === 503,
        );
    }

    public function test_the_same_failure_is_sent_once_per_hour(): void
    {
        $notifier = $this->app->make(FailureNotifier::class);

        $notifier->notify($this->failure('Autorola responded with HTTP status 503.', 'Importing Autorola purchase 1 failed.'));
        $notifier->notify($this->failure('Autorola responded with HTTP status 503.', 'Importing Autorola purchase 2 failed.'));
        Notification::assertSentOnDemandTimes(FailureNotification::class, 1);

        $this->travel(61)->minutes();
        $notifier->notify($this->failure('Autorola responded with HTTP status 503.'));
        Notification::assertSentOnDemandTimes(FailureNotification::class, 2);
    }

    public function test_a_different_failure_is_sent_as_well(): void
    {
        $notifier = $this->app->make(FailureNotifier::class);

        $notifier->notify($this->failure('Autorola responded with HTTP status 503.'));
        $notifier->notify($this->failure('Autorola responded with HTTP status 500.'));

        Notification::assertSentOnDemandTimes(FailureNotification::class, 2);
    }

    public function test_nothing_is_sent_without_an_address(): void
    {
        Config::set('notifications.failure.routes.mail', []);

        $this->app->make(FailureNotifier::class)->notify($this->failure('Autorola responded with HTTP status 503.'));

        Notification::assertNothingSent();
    }

    public function test_a_failing_mail_server_does_not_break_the_caller(): void
    {
        $dispatcher = Mockery::mock(Dispatcher::class);
        $dispatcher->expects('send')->twice()->andThrow(new \RuntimeException('Connection refused.'));
        $this->app->instance(Dispatcher::class, $dispatcher);
        Log::shouldReceive('error')->twice()->withArgs(
            fn (string $message): bool => \str_ends_with($message, 'failed: Connection refused.'),
        );
        $notifier = $this->app->make(FailureNotifier::class);

        $notifier->notify($this->failure('Autorola responded with HTTP status 503.'));
        $notifier->notify($this->failure('Autorola responded with HTTP status 503.'));
    }

    private function failure(string $exceptionMessage, string $message = 'Importing Autorola purchase 1 failed.'): FailureData
    {
        $code = (int) \preg_replace('/\D/', '', $exceptionMessage);

        return FailureData::fromThrowable('Autorola', $message, AutorolaException::fromStatus($code));
    }
}
