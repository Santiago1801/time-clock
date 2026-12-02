<?php

namespace Sd\TimeClock\Application;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Credential;
use Sd\TimeClock\Domain\CredentialRepository;
use Sd\TimeClock\Domain\EmployeeDirectory;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ReportPeriod;
use Sd\TimeClock\Domain\Shift;
use Sd\TimeClock\Domain\ShiftCalculator;

/**
 * Query: shifts per employee for whole local days.
 *
 * A shift belongs to the period when it STARTS inside it; an overnight shift
 * is reported whole, with the `out` that falls after the period. Open shifts
 * are flagged against the server Clock.
 */
final class ShiftReport
{
    public function __construct(
        private readonly PunchEventRepository $punches,
        private readonly ShiftCalculator $calculator,
        private readonly Clock $clock,
        private readonly EmployeeDirectory $employees,
        private readonly CredentialRepository $credentials,
        private readonly string $timezone,
    ) {
    }

    /**
     * @param  string  $startDate  Y-m-d in the report timezone (inclusive)
     * @param  string  $endDate  Y-m-d in the report timezone (inclusive)
     * @return list<EmployeeReport> ordered by name
     *
     * @throws InvalidArgumentException on malformed dates or end before start
     */
    public function forDates(string $startDate, string $endDate, ?int $userId = null): array
    {
        return $this->forPeriod(ReportPeriod::fromLocalDates($startDate, $endDate, $this->timezone), $userId);
    }

    /**
     * @return list<EmployeeReport> ordered by name
     */
    public function forPeriod(ReportPeriod $period, ?int $userId = null): array
    {
        $now = $this->clock->now();
        $reports = [];

        foreach ($this->punchesByUser($period, $userId) as $id => $punches) {
            $shifts = array_values(array_filter(
                $this->calculator->calculate($punches, $now),
                fn (Shift $shift) => $period->contains($shift->start),
            ));

            if ($shifts !== []) {
                $reports[$id] = array_map(fn (Shift $shift) => $this->localize($shift, $period->timezone), $shifts);
            }
        }

        return $this->present($reports);
    }

    /**
     * @return array<int, list<Punch>>
     */
    private function punchesByUser(ReportPeriod $period, ?int $userId): array
    {
        $byUser = [];
        foreach ($this->punches->between($period->from, $period->until, $userId) as $punch) {
            $byUser[(int) $punch->userId][] = $punch;
        }

        // A shift still open at the end of the period is closed (or proven
        // abandoned) by the user's next punch, wherever it falls.
        foreach ($byUser as $id => $punches) {
            if ($punches[array_key_last($punches)]->type === PunchType::In) {
                $next = $this->punches->firstForUserFrom($id, $period->until);
                if ($next !== null) {
                    $byUser[$id][] = $next;
                }
            }
        }

        return $byUser;
    }

    /**
     * @param  array<int, list<Shift>>  $shiftsByUser
     * @return list<EmployeeReport>
     */
    private function present(array $shiftsByUser): array
    {
        if ($shiftsByUser === []) {
            return [];
        }

        $employees = $this->employees->findMany(array_keys($shiftsByUser));
        $codes = [];
        foreach ($this->credentials->all() as $credential) {
            /** @var Credential $credential */
            $codes[$credential->userId] = $credential->employeeCode;
        }

        $reports = [];
        foreach ($shiftsByUser as $id => $shifts) {
            $reports[] = new EmployeeReport(
                userId: $id,
                name: $employees[$id]->name ?? null,
                employeeCode: $codes[$id] ?? null,
                shifts: $shifts,
                totalMinutes: array_sum(array_map(fn (Shift $shift) => $shift->durationMinutes ?? 0, $shifts)),
            );
        }

        usort($reports, fn (EmployeeReport $a, EmployeeReport $b) => [mb_strtolower((string) $a->name), $a->userId]
            <=> [mb_strtolower((string) $b->name), $b->userId]);

        return $reports;
    }

    private function localize(Shift $shift, DateTimeZone $zone): Shift
    {
        return new Shift(
            $this->inZone($shift->start, $zone),
            $shift->end === null ? null : $this->inZone($shift->end, $zone),
            $shift->durationMinutes,
            $shift->needsReview,
        );
    }

    private function inZone(DateTimeImmutable $instant, DateTimeZone $zone): DateTimeImmutable
    {
        return $instant->setTimezone($zone);
    }
}
