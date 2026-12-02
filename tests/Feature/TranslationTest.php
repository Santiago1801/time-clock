<?php

namespace Sd\TimeClock\Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class TranslationTest extends TestCase
{
    use InteractsWithTimeClock;

    private const LANG = __DIR__.'/../../lang';

    #[Test]
    public function spanish_defines_every_english_key(): void
    {
        $en = array_keys(Arr::dot(require self::LANG.'/en/messages.php'));
        $es = array_keys(Arr::dot(require self::LANG.'/es/messages.php'));

        $this->assertNotEmpty($en);
        $this->assertEqualsCanonicalizing($en, $es);
    }

    #[Test]
    public function every_key_resolves_in_spanish(): void
    {
        $this->app->setLocale('es');

        foreach (array_keys(Arr::dot(require self::LANG.'/en/messages.php')) as $key) {
            $line = __('time-clock::messages.'.$key);
            $this->assertNotSame('time-clock::messages.'.$key, $line, $key);
        }

        $this->assertSame('Código de empleado o PIN inválido.', __('time-clock::messages.errors.invalid_credentials'));
    }

    #[Test]
    public function punch_errors_are_translated_to_the_app_locale(): void
    {
        $this->freezeClock();
        $this->app->setLocale('es');
        $token = $this->enrollDevice();
        $this->employee('Ana', 'E-100', '1234');

        $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $token)
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Código de empleado o PIN inválido.', 'code' => 'invalid_credentials']);

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'out'], $token)
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_clocked_in')
            ->assertJsonPath('message', 'No hay una entrada abierta para registrar la salida.');

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], null)
            ->assertForbidden()
            ->assertJsonPath('message', 'Este dispositivo no está registrado para el reloj marcador.');
    }

    #[Test]
    public function english_is_the_default(): void
    {
        $this->freezeClock();
        $this->employee('Ana', 'E-100', '1234');

        $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->enrollDevice())
            ->assertExactJson(['message' => 'Invalid employee code or PIN.', 'code' => 'invalid_credentials']);
    }

    #[Test]
    public function admin_validation_messages_are_translated(): void
    {
        $this->app->setLocale('es');
        $admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($admin));
        $ana = User::named('Ana');

        $this->actingAs($admin)
            ->putJson("/time-clock/credentials/{$ana->id}", ['employee_code' => 'E-100', 'pin' => '12'])
            ->assertJsonPath('errors.pin.0', 'El PIN debe tener entre 4 y 8 dígitos.');

        $this->actingAs($admin)
            ->getJson('/time-clock/report?start=2026-01-01&end=2026-12-31')
            ->assertJsonPath('errors.end.0', 'El rango no puede superar 93 días.');
    }
}
