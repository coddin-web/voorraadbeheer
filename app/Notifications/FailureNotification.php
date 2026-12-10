<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Data\FailureData;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;

/**
 * Tells someone that something failed. The channels come from config/notifications.php. To add
 * a service, such as Slack or Microsoft Teams: install its notification channel, add the
 * channel name to FAILURE_NOTIFICATION_CHANNELS, add its route to the config and write a
 * to<Channel>() method here, next to toMail().
 *
 * The notification is not queued on purpose: it also has to arrive when the queue is what fails.
 */
final class FailureNotification extends Notification
{
    public function __construct(
        public readonly FailureData $failure,
    ) {
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return \array_values(\array_filter(Config::array('notifications.failure.channels'), \is_string(...)));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $failure = $this->failure;
        $mail = (new MailMessage())
            ->error()
            ->subject(__('Failure in :source: :message', ['source' => $failure->source, 'message' => ($failure->exceptionMessage ?? $failure->message)]))
            ->greeting(__('Failure in :source', ['source' => $failure->source]))
            ->line(__('Status code: :code', ['code' => $failure->statusCode === null ? __('unknown') : (string) $failure->statusCode]))
            ->line(__('Message: :message', ['message' => $failure->message]));

        if ($failure->exceptionClass !== null) {
            $mail->line(__('Exception: :class', ['class' => $failure->exceptionClass]))
                ->line(__('Exception message: :message', ['message' => (string) $failure->exceptionMessage]))
                ->line(__('Location: :location', ['location' => (string) $failure->location]));
        }

        foreach ($failure->causes as $cause) {
            $mail->line(__('Caused by: :cause', ['cause' => $cause]));
        }

        $mail->line(__('Occurred at: :time', ['time' => $failure->occurredAt->format('Y-m-d H:i:s T')]));

        if ($failure->trace !== []) {
            $mail->line(__('Stack trace:'));

            foreach ($failure->trace as $frame) {
                $mail->line('`' . $frame . '`');
            }
        }

        return $mail->salutation(__(
            'The same failure is mailed at most once per :minutes minutes; later occurrences are only logged.',
            [
                'minutes' => (string) Config::integer('notifications.failure.throttle_minutes'),
            ],
        ));
    }
}
