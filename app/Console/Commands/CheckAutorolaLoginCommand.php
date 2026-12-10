<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Autorola\AutorolaClient;
use App\Services\Autorola\Exceptions\AutorolaException;
use Illuminate\Console\Command;

final class CheckAutorolaLoginCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'autorola:check-login';

    /**
     * @var string
     */
    protected $description = 'Log in to Autorola and report whether it worked';

    public function handle(AutorolaClient $client): int
    {
        try {
            $session = $client->login();
        } catch (AutorolaException $exception) {
            $this->error(__('Logging in to Autorola failed: :reason', ['reason' => $exception->getMessage()]));

            return self::FAILURE;
        }

        $this->info(__(
            'Logged in to Autorola as user :user. The session is valid until :expires_at.',
            [
                'user' => (string) $session->userId,
                'expires_at' => $session->expiresAt->format('Y-m-d H:i T'),
            ],
        ));

        return self::SUCCESS;
    }
}
