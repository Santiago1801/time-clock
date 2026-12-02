<?php

namespace Sd\TimeClock\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sd\TimeClock\Domain\DeviceToken;
use Sd\TimeClock\Domain\PinPolicy;

final class DeviceTokenAndPinPolicyTest extends TestCase
{
    #[Test]
    public function it_generates_long_unique_tokens(): void
    {
        $a = DeviceToken::generate();
        $b = DeviceToken::generate();

        $this->assertNotSame($a, $b);
        // 40 random bytes, hex encoded.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{80}$/', $a);
    }

    #[Test]
    public function it_hashes_tokens_with_sha256(): void
    {
        $this->assertSame(hash('sha256', 'token'), DeviceToken::hash('token'));
        $this->assertSame(64, strlen(DeviceToken::hash(DeviceToken::generate())));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function pins(): iterable
    {
        yield 'four digits' => ['1234', true];
        yield 'eight digits' => ['12345678', true];
        yield 'leading zeros' => ['0007', true];
        yield 'too short' => ['123', false];
        yield 'too long' => ['123456789', false];
        yield 'letters' => ['12a4', false];
        yield 'spaces' => ['12 34', false];
        yield 'trailing newline' => ["1234\n", false];
        yield 'empty' => ['', false];
    }

    #[Test]
    #[DataProvider('pins')]
    public function it_accepts_only_digit_pins_within_the_length_range(string $pin, bool $valid): void
    {
        $policy = new PinPolicy(minLength: 4, maxLength: 8);

        $this->assertSame($valid, $policy->isValid($pin));
        $this->assertSame($valid, preg_match($policy->pattern(), $pin) === 1);
    }
}
