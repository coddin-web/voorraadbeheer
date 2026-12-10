<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Autorola\AutorolaRequestThrottle;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AutorolaRequestThrottle::class)]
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

        $throttle->wait();
        $this->travel(500)->milliseconds();
        $throttle->wait();

        Sleep::assertSequence([Sleep::for(1500)->milliseconds()]);
    }

    public function test_it_does_not_wait_when_the_interval_has_already_passed(): void
    {
        $throttle = $this->app->make(AutorolaRequestThrottle::class);

        $throttle->wait();
        $this->travel(3)->seconds();
        $throttle->wait();

        Sleep::assertNeverSlept();
    }

    public function test_every_client_in_the_process_shares_one_throttle(): void
    {
        $this->app->make(AutorolaRequestThrottle::class)->wait();
        $this->app->make(AutorolaRequestThrottle::class)->wait();

        Sleep::assertSequence([Sleep::for(2000)->milliseconds()]);
    }
}
