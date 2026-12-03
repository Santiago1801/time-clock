<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Http\Controllers\CsrfTokenController;
use Sd\TimeClock\Tests\Support\EnforcedCsrfToken;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\TestCase;

final class CsrfTokenEndpointTest extends TestCase
{
    use InteractsWithTimeClock;

    private const PUNCH = ['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
    }

    #[Test]
    public function it_returns_the_session_csrf_token_without_login_or_device(): void
    {
        $response = $this->asDevice(null)->getJson('/time-clock/csrf-token');

        $response->assertOk()->assertJsonStructure(['token']);
        $token = $response->json('token');

        $this->assertIsString($token);
        $this->assertNotSame('', $token);
        $this->assertSame($this->app['session.store']->token(), $token);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertGuest();
    }

    #[Test]
    public function a_punch_with_a_stale_or_missing_token_gets_419_and_the_refreshed_token_passes(): void
    {
        $this->app->bind(ValidateCsrfToken::class, EnforcedCsrfToken::class);
        $device = $this->enrollDevice();
        $this->employee('Ana', 'E-100', '1234');

        $this->punch(self::PUNCH, $device)->assertStatus(419);

        $stale = $this->asDevice($device)->getJson('/time-clock/csrf-token')->json('token');

        // The kiosk sat idle past the session lifetime: the old token is dead.
        $this->app['session.store']->invalidate();

        $this->asDevice($device)
            ->withHeader('X-CSRF-TOKEN', $stale)
            ->postJson('/time-clock/punch', self::PUNCH)
            ->assertStatus(419);
        $this->assertDatabaseCount('punch_events', 0);

        $fresh = $this->asDevice($device)->getJson('/time-clock/csrf-token')->json('token');
        $this->assertNotSame($stale, $fresh);

        $this->asDevice($device)
            ->withHeader('X-CSRF-TOKEN', $fresh)
            ->postJson('/time-clock/punch', self::PUNCH)
            ->assertCreated();
        $this->assertDatabaseCount('punch_events', 1);
    }

    #[Test]
    public function the_route_is_named_and_cacheable(): void
    {
        $route = Route::getRoutes()->getByName('time-clock.csrf-token');

        $this->assertNotNull($route);
        $this->assertSame('time-clock/csrf-token', $route->uri());
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame(CsrfTokenController::class.'@__invoke', $route->getAction('uses'));
        $this->assertContains('web', $route->gatherMiddleware());

        // Throws for closure routes, which `route:cache` cannot store.
        $route->prepareForSerialization();
    }
}
