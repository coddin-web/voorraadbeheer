<?php

declare(strict_types=1);

namespace App\Services\Autorola;

use App\Data\AutorolaSessionData;
use App\Data\PurchasedLotData;
use App\Services\Autorola\Exceptions\AutorolaException;
use App\Services\Loggers\AutorolaLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\LazyCollection;

/**
 * Talks to Autorola the way the Autorola web app does: it logs in with an anonymous token first,
 * and then reads the purchases with the tokens the web app asks for. Every request goes through
 * the write guard and the throttle, so the integration only reads and never sends more than one
 * request per interval. Requests only go to the configured hosts; URLs in a response are never
 * followed.
 */
final class AutorolaClient
{
    private const string ANONYMOUS_TOKEN_PATH = 'rest/users/jwt';

    private const string LOGIN_PATH = 'rest/users/login';

    private const string TRADE_SERVICE_TOKEN_PATH = 'rest/tradeservice/jwt';

    private const string PURCHASES_PATH = 'api/v1/trades/purchases';

    private const string PURCHASE_DETAILS_PATH = 'api/v1/trades/purchases/auction/%d';

    private const string VEHICLE_DESCRIPTION_TOKEN_PATH = 'api/v1/trades/jwt/vehicledescription/purchases/%d';

    private const string VEHICLE_PRESENTATION_PATH = 'api/v1/vehiclepresentations/%s/%s';

    private const string APP_HOST_HEADER = 'X-Autorola-App-Host';

    private const int PAGE_SIZE = 50;

    private const int SESSION_REUSE_MARGIN_MINUTES = 5;

    /**
     * Only these fields of a purchases list row are needed to read the purchase later, so a
     * queued import carries nothing else.
     */
    private const array TRADE_FIELDS = [
        'enrollId',
        'guid',
        'carHeading',
        'carSubHeading',
        'date',
    ];

    public function __construct(
        private readonly AutorolaWriteGuard $writeGuard,
        private readonly AutorolaRequestThrottle $throttle,
        private readonly AutorolaDeviceFingerprint $deviceFingerprint,
        private readonly AutorolaSessionStore $sessionStore,
    ) {
    }

    /**
     * Returns the stored session while it stays valid for a few more minutes, and logs in
     * otherwise. Jobs that run one after another therefore share one login.
     *
     * @throws AutorolaException
     */
    public function session(): AutorolaSessionData
    {
        $session = $this->sessionStore->get();

        if ($session !== null && $session->expiresAt->isAfter(CarbonImmutable::now()->addMinutes(self::SESSION_REUSE_MARGIN_MINUTES))) {
            return $session;
        }

        $session = $this->login();
        $this->sessionStore->put($session);

        return $session;
    }

    /**
     * A rejected login is not retried, because repeated failed logins can lock the account: it
     * pauses every later login until someone clears it.
     *
     * @throws AutorolaException
     */
    public function login(): AutorolaSessionData
    {
        if ($this->sessionStore->isLoginRejected()) {
            throw AutorolaException::loginPaused(AutorolaSessionStore::LOGIN_REJECTED_KEY);
        }

        $username = Config::string('services.autorola.username');
        $password = Config::string('services.autorola.password');

        if ($username === '' || $password === '') {
            throw AutorolaException::missingCredentials();
        }

        $anonymousToken = $this->anonymousToken();
        $response = $this->send(
            'POST',
            $this->apiUrl(),
            self::LOGIN_PATH,
            $anonymousToken,
            [
                'json' => [
                    'username' => $username,
                    'password' => $password,
                    'fingerprint' => $this->deviceFingerprint->fingerprint(),
                ],
            ],
        );

        if (\in_array($response->status(), [401, 403], true)) {
            $this->sessionStore->markLoginRejected();

            throw AutorolaException::invalidCredentials($response->status());
        }

        if ($response->status() !== 200) {
            throw AutorolaException::fromStatus($response->status(), $this->errorCode($response));
        }

        $body = $response->json();

        if (!\is_array($body)) {
            throw AutorolaException::malformedResponse();
        }

        $session = AutorolaSessionData::fromResponse($body);
        AutorolaLogger::info(\sprintf('Logged in as user %d.', $session->userId));

        return $session;
    }

    /**
     * @throws AutorolaException
     */
    private function anonymousToken(): string
    {
        return $this->token($this->send('GET', $this->apiUrl(), self::ANONYMOUS_TOKEN_PATH));
    }

    /**
     * Reads the list of purchases traded between both dates, newest first, the way the purchases
     * page lists them. Only the list is requested; each row holds what purchase() needs later.
     *
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function purchaseList(AutorolaSessionData $session, CarbonImmutable $from, CarbonImmutable $to): LazyCollection
    {
        return LazyCollection::make(function () use ($session, $from, $to): \Generator {
            $tradeToken = $this->tradeServiceToken($session);
            $offset = 0;

            do {
                $page = $this->purchasesPage($tradeToken, $from, $to, $offset);

                foreach ($page['trades'] as $trade) {
                    $this->assertTradeIdentifiers($trade);

                    yield Arr::only($trade, self::TRADE_FIELDS);
                }

                $offset += self::PAGE_SIZE;
            } while ($page['trades'] !== [] && $offset < $page['count']);
        });
    }

    /**
     * Requests what the web app requests when a purchase is opened: the trade details for the
     * price, and the vehicle presentation with its own token. Invoices, documents and contact
     * details in the trade details are ignored.
     *
     * @param array<mixed> $trade a row from purchaseList()
     *
     * @throws AutorolaException
     */
    public function purchase(AutorolaSessionData $session, array $trade): PurchasedLotData
    {
        [
            $enrollId,
            $guid,
        ] = $this->assertTradeIdentifiers($trade);

        $tradeToken = $this->tradeServiceToken($session);
        $localeQuery = ['query' => ['locale' => $this->locale()]];
        $details = $this->jsonBody($this->send('GET', $this->tradeServiceUrl(), \sprintf(self::PURCHASE_DETAILS_PATH, $enrollId), $tradeToken, $localeQuery));
        $vehicleToken = $this->token($this->send('GET', $this->tradeServiceUrl(), \sprintf(self::VEHICLE_DESCRIPTION_TOKEN_PATH, $enrollId), $tradeToken, $localeQuery));
        $presentation = $this->jsonBody($this->send(
            'GET',
            $this->vehicleDescriptionUrl(),
            \sprintf(self::VEHICLE_PRESENTATION_PATH, $guid, $this->locale()),
            $vehicleToken,
        ));

        return PurchasedLotData::fromAutorolaResponse($trade, $details, $presentation);
    }

    /**
     * A refused trade service token means the stored session is no longer accepted, so it is
     * forgotten and the next attempt logs in again.
     *
     * @throws AutorolaException
     */
    private function tradeServiceToken(AutorolaSessionData $session): string
    {
        $response = $this->send('GET', $this->apiUrl(), self::TRADE_SERVICE_TOKEN_PATH, $session->token);

        if (\in_array($response->status(), [401, 403], true)) {
            $this->sessionStore->forget();
        }

        return $this->token($response);
    }

    /**
     * The ids end up in request paths, so only plain values are accepted.
     *
     * @param array<mixed> $trade
     * @return array{0: int, 1: string}
     *
     * @throws AutorolaException
     */
    private function assertTradeIdentifiers(array $trade): array
    {
        $enrollId = \array_key_exists('enrollId', $trade) ? $trade['enrollId'] : null;
        $guid = \array_key_exists('guid', $trade) ? $trade['guid'] : null;

        if (!\is_int($enrollId) || $enrollId <= 0 || !\is_string($guid) || \preg_match('/^[A-Za-z0-9\-]{1,64}$/', $guid) !== 1) {
            throw AutorolaException::malformedResponse();
        }

        return [
            $enrollId,
            $guid,
        ];
    }

    /**
     * @return array{count: int, trades: list<array<mixed>>}
     *
     * @throws AutorolaException
     */
    private function purchasesPage(string $tradeToken, CarbonImmutable $from, CarbonImmutable $to, int $offset): array
    {
        $body = $this->jsonBody($this->send(
            'GET',
            $this->tradeServiceUrl(),
            self::PURCHASES_PATH,
            $tradeToken,
            [
                'query' => [
                    'locale' => $this->locale(),
                    'trade_date-from' => $from->format('Y-m-d'),
                    'trade_date-to' => $to->format('Y-m-d'),
                    'sort-direction' => 'desc',
                    'sort-option' => 'trade_date',
                    'offset' => $offset,
                    'limit' => self::PAGE_SIZE,
                ],
            ],
        ));

        $count = \array_key_exists('count', $body) ? $body['count'] : null;
        $trades = \array_key_exists('trades', $body) ? $body['trades'] : null;

        if (!\is_int($count) || !\is_array($trades) || !\array_is_list($trades)) {
            throw AutorolaException::malformedResponse();
        }

        $validTrades = \array_values(\array_filter($trades, \is_array(...)));

        if (\count($validTrades) !== \count($trades)) {
            throw AutorolaException::malformedResponse();
        }

        return [
            'count' => $count,
            'trades' => $validTrades,
        ];
    }

    /**
     * Every Autorola token endpoint answers with the token in a "jwt" key.
     *
     * @throws AutorolaException
     */
    private function token(Response $response): string
    {
        $body = $this->jsonBody($response);
        $token = \array_key_exists('jwt', $body) ? $body['jwt'] : null;

        if (!\is_string($token) || $token === '') {
            throw AutorolaException::malformedResponse();
        }

        return $token;
    }

    /**
     * @return array<mixed>
     *
     * @throws AutorolaException
     */
    private function jsonBody(Response $response): array
    {
        if ($response->status() !== 200) {
            throw AutorolaException::fromStatus($response->status(), $this->errorCode($response));
        }

        $body = $response->json();

        if (!\is_array($body)) {
            throw AutorolaException::malformedResponse();
        }

        return $body;
    }

    /**
     * Only the method, path and status are logged; bodies hold credentials and tokens.
     *
     * @param array<string, mixed> $options
     *
     * @throws AutorolaException
     */
    private function send(string $method, string $baseUrl, string $path, ?string $bearerToken = null, array $options = []): Response
    {
        $this->writeGuard->assertAllowed($method, $path);

        $request = Http::baseUrl($baseUrl)
            ->timeout(Config::integer('services.autorola.timeout'))
            ->acceptJson()
            ->withUserAgent(Config::string('services.autorola.user_agent'))
            ->withHeaders([self::APP_HOST_HEADER => Config::string('services.autorola.app_host')]);

        if ($bearerToken !== null) {
            $request->withToken($bearerToken);
        }

        $response = $this->throttle->throttle(function () use ($request, $method, $path, $options): Response {
            try {
                return $request->send($method, $path, $options);
            } catch (ConnectionException $exception) {
                AutorolaLogger::warning(\sprintf('%s %s could not connect.', $method, $path));

                throw AutorolaException::couldNotConnect($exception);
            }
        });

        AutorolaLogger::info(\sprintf('%s %s answered HTTP %d.', $method, $path, $response->status()));

        return $response;
    }

    private function apiUrl(): string
    {
        return Config::string('services.autorola.api_url');
    }

    private function tradeServiceUrl(): string
    {
        return Config::string('services.autorola.trade_service_url');
    }

    private function vehicleDescriptionUrl(): string
    {
        return Config::string('services.autorola.vehicle_description_url');
    }

    private function locale(): string
    {
        return Config::string('services.autorola.locale');
    }

    /**
     * Autorola explains a failure with an error code in the body. Only a plain code is passed on,
     * so nothing else from the body reaches a log or the console.
     */
    private function errorCode(Response $response): ?string
    {
        $errorCode = $response->json('errorCode');

        if (\is_string($errorCode) && \preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $errorCode) === 1) {
            return $errorCode;
        }

        return null;
    }
}
