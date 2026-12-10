<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Autorola\AutorolaRequestThrottle;
use App\Services\Autorola\Exceptions\AutorolaException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AutorolaRequestThrottle::class)]
#[CoversClass(AutorolaException::class)]
final class AutorolaRequestThrottleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_it_only_waits_for_the_rest_of_the_interval(): void
    {
        $throttle = $this->app->make(AutorolaRequestThrottle::class);

        $throttle->throttle(fn (): bool => true);
        $this->travel(500)->milliseconds();
        $throttle->throttle(fn (): bool => true);

        Sleep::assertSequence([Sleep::for(1500)->milliseconds()]);
    }

    public function test_it_does_not_wait_when_the_interval_has_already_passed(): void
    {
        $throttle = $this->app->make(AutorolaRequestThrottle::class);

        $throttle->throttle(fn (): bool => true);
        $this->travel(3)->seconds();
        $throttle->throttle(fn (): bool => true);

        Sleep::assertNeverSlept();
    }

    public function test_the_interval_counts_from_the_end_of_the_previous_request(): void
    {
        $throttle = $this->app->make(AutorolaRequestThrottle::class);

        $throttle->throttle(function (): bool {
            $this->travel(5)->seconds();

            return true;
        });
        $throttle->throttle(fn (): bool => true);

        Sleep::assertSequence([Sleep::for(2000)->milliseconds()]);
    }

    public function test_a_throttle_in_another_process_waits_as_well(): void
    {
        $this->app->make(AutorolaRequestThrottle::class)->throttle(fn (): bool => true);
        $this->app->make(AutorolaRequestThrottle::class)->throttle(fn (): bool => true);

        Sleep::assertSequence([Sleep::for(2000)->milliseconds()]);
    }

    public function test_it_returns_what_the_request_returns(): void
    {
        self::assertSame('response', $this->app->make(AutorolaRequestThrottle::class)->throttle(fn (): string => 'response'));
    }

    public function test_no_request_is_sent_while_another_one_is_running(): void
    {
        $lock = Cache::lock('autorola:request', 120);
        self::assertTrue((bool) $lock->get());
        $sent = false;

        try {
            $this->app->make(AutorolaRequestThrottle::class)->throttle(function () use (&$sent): bool {
                $sent = true;

                return true;
            });
            self::fail('The request should have waited for the running one.');
        } catch (AutorolaException $exception) {
            self::assertSame('Another Autorola request is still running.', $exception->getMessage());
        }

        self::assertFalse($sent);
    }
}
