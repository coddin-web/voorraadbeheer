<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Data\FailureData;
use App\Notifications\FailureNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

/**
 * Sends a failure notification through every configured channel. The same failure is sent at
 * most once per throttle period, so an outage that fails many jobs sends one notification.
 * Reporting a failure never throws: a broken mail server must not break the job that failed.
 * Problems are logged to the default log channel, never to a logger that notifies again.
 */
final class FailureNotifier
{
    private const string THROTTLE_KEY_PREFIX = 'failure-notification:';

    public function __construct(
        private readonly Dispatcher $notifications,
        private readonly Repository $cache,
    ) {
    }

    public function notify(FailureData $failure): void
    {
        $notifiable = $this->notifiable();

        if ($notifiable === null) {
            Log::warning(\sprintf('No failure notification was sent for "%s", because no notification route is configured.', $failure->message));

            return;
        }

        $throttleKey = $this->throttleKey($failure);

        if (!$this->cache->add($throttleKey, true, CarbonImmutable::now()->addMinutes(Config::integer('notifications.failure.throttle_minutes')))) {
            Log::info(\sprintf('No failure notification was sent for "%s", because the same failure was sent recently.', $failure->message));

            return;
        }

        try {
            $this->notifications->send($notifiable, new FailureNotification($failure));
        } catch (\Throwable $exception) {
            $this->cache->forget($throttleKey);
            Log::error(\sprintf('Sending the failure notification for "%s" failed: %s', $failure->message, $exception->getMessage()));
        }
    }

    private function notifiable(): ?AnonymousNotifiable
    {
        $routes = Config::array('notifications.failure.routes');
        $notifiable = new AnonymousNotifiable();
        $hasRoute = false;

        foreach (Config::array('notifications.failure.channels') as $channel) {
            $route = \is_string($channel) && \array_key_exists($channel, $routes) ? $routes[$channel] : null;

            if ($route === null || $route === '' || $route === []) {
                continue;
            }

            $notifiable->route($channel, $route);
            $hasRoute = true;
        }

        return $hasRoute ? $notifiable : null;
    }

    /**
     * A failure is the same when its source, exception, status code and exception message are,
     * so the same outage on different purchases counts as one failure.
     */
    private function throttleKey(FailureData $failure): string
    {
        return self::THROTTLE_KEY_PREFIX . \hash(
            'sha256',
            \implode(
                '|',
                [
                    $failure->source,
                    ($failure->exceptionClass ?? ''),
                    (string) $failure->statusCode,
                    ($failure->exceptionMessage ?? $failure->message),
                ],
            ),
        );
    }
}
