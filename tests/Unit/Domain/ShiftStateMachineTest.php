<?php

namespace Sd\TimeClock\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sd\TimeClock\Domain\Exceptions\AlreadyClockedIn;
use Sd\TimeClock\Domain\Exceptions\NotClockedIn;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ShiftStateMachine;

final class ShiftStateMachineTest extends TestCase
{
    private ShiftStateMachine $machine;

    protected function setUp(): void
    {
        $this->machine = new ShiftStateMachine();
    }

    #[Test]
    public function it_allows_clocking_in_when_there_is_no_previous_punch(): void
    {
        $this->machine->assertCanPunch(null, PunchType::In);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function it_allows_clocking_in_after_clocking_out(): void
    {
        $this->machine->assertCanPunch(PunchType::Out, PunchType::In);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function it_allows_clocking_out_after_clocking_in(): void
    {
        $this->machine->assertCanPunch(PunchType::In, PunchType::Out);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function it_rejects_a_double_clock_in(): void
    {
        $this->expectException(AlreadyClockedIn::class);

        $this->machine->assertCanPunch(PunchType::In, PunchType::In);
    }

    #[Test]
    public function it_rejects_clocking_out_without_any_previous_punch(): void
    {
        $this->expectException(NotClockedIn::class);

        $this->machine->assertCanPunch(null, PunchType::Out);
    }

    #[Test]
    public function it_rejects_clocking_out_twice(): void
    {
        $this->expectException(NotClockedIn::class);

        $this->machine->assertCanPunch(PunchType::Out, PunchType::Out);
    }
}
