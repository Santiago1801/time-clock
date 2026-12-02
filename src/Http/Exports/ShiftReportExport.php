<?php

namespace Sd\TimeClock\Http\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Sd\TimeClock\Application\EmployeeReport;
use Sd\TimeClock\Domain\AppliedAdjustment;
use Sd\TimeClock\Domain\Shift;

/**
 * One row per shift: employee, code, date, in, out, hours, needs review,
 * adjusted, adjustment notes ("Action: reason (author)", `; `-separated).
 * Times are already in the report timezone. `out` carries its date when the
 * shift ends on another day. Open shifts have no `out` and no hours.
 */
final class ShiftReportExport implements FromArray, WithHeadings, WithColumnFormatting, ShouldAutoSize
{
    /**
     * @param  list<EmployeeReport>  $employees
     */
    public function __construct(private readonly array $employees)
    {
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(
            fn (string $column) => __('time-clock::messages.export.'.$column),
            ['employee', 'code', 'date', 'in', 'out', 'hours', 'needs_review', 'adjusted', 'adjustment_notes'],
        );
    }

    /**
     * @return list<array{string, string, string, string, string, ?float, string, string, string}>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->employees as $employee) {
            foreach ($employee->shifts as $shift) {
                $date = $shift->start->format('Y-m-d');
                $out = '';
                if ($shift->end !== null) {
                    $out = $shift->end->format('Y-m-d') === $date
                        ? $shift->end->format('H:i')
                        : $shift->end->format('Y-m-d H:i');
                }

                $rows[] = [
                    (string) $employee->name,
                    (string) $employee->employeeCode,
                    $date,
                    $shift->start->format('H:i'),
                    $out,
                    $shift->durationMinutes === null ? null : round($shift->durationMinutes / 60, 2),
                    $this->yesNo($shift->needsReview),
                    $this->yesNo($shift->isAdjusted()),
                    $this->notes($shift),
                ];
            }
        }

        return $rows;
    }

    private function yesNo(bool $value): string
    {
        return __($value ? 'time-clock::messages.export.yes' : 'time-clock::messages.export.no');
    }

    private function notes(Shift $shift): string
    {
        return implode('; ', array_map(fn (AppliedAdjustment $adjustment) => sprintf(
            '%s: %s%s',
            __('time-clock::messages.export.actions.'.$adjustment->action->value),
            $adjustment->reason,
            $adjustment->authorName === null ? '' : ' ('.$adjustment->authorName.')',
        ), $shift->adjustments()));
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return ['F' => NumberFormat::FORMAT_NUMBER_00];
    }
}
