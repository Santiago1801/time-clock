<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Whole local days, inclusive, expressed as the half-open UTC interval
 * [from, until). Local midnights follow the timezone (DST included).
 */
final class ReportPeriod
{
    private function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $until,
        public readonly DateTimeZone $timezone,
        private readonly int $days,
    ) {
    }

    /**
     * @param  string  $startDate  Y-m-d, first local day (inclusive)
     * @param  string  $endDate  Y-m-d, last local day (inclusive)
     *
     * @throws InvalidArgumentException on malformed dates or end before start
     */
    public static function fromLocalDates(string $startDate, string $endDate, string $timezone): self
    {
        $zone = new DateTimeZone($timezone);
        $start = self::localMidnight($startDate, $zone);
        $end = self::localMidnight($endDate, $zone);

        if ($end < $start) {
            throw new InvalidArgumentException('The end date must not be before the start date.');
        }

        $utc = new DateTimeZone('UTC');
        $days = (int) $start->diff($end)->days + 1;

        return new self(
            $start->setTimezone($utc),
            $end->modify('+1 day')->setTimezone($utc),
            $zone,
            $days,
        );
    }

    public function days(): int
    {
        return $this->days;
    }

    public function contains(DateTimeImmutable $instant): bool
    {
        return $instant >= $this->from && $instant < $this->until;
    }

    private static function localMidnight(string $date, DateTimeZone $zone): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException("Invalid date [{$date}], expected Y-m-d.");
        }

        return $parsed;
    }
}
