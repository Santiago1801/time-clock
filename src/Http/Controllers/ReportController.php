<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;
use Sd\TimeClock\Application\EmployeeReport;
use Sd\TimeClock\Application\ShiftReport;
use Sd\TimeClock\Domain\Shift;
use Sd\TimeClock\Http\Exports\ShiftReportExport;
use Sd\TimeClock\Http\Requests\ReportRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Admin hours report (JSON) and its XLSX export. Hours are computed on the
 * server only.
 */
final class ReportController
{
    public function __construct(private readonly ShiftReport $report)
    {
    }

    public function index(ReportRequest $request): JsonResponse
    {
        return new JsonResponse([
            'start' => $request->startDate(),
            'end' => $request->endDate(),
            'timezone' => $request->period()->timezone->getName(),
            'employees' => array_map(fn (EmployeeReport $employee) => [
                'user_id' => $employee->userId,
                'name' => $employee->name,
                'employee_code' => $employee->employeeCode,
                'total_minutes' => $employee->totalMinutes,
                'shifts' => array_map(fn (Shift $shift) => [
                    'start' => $shift->start->format(DATE_ATOM),
                    'end' => $shift->end?->format(DATE_ATOM),
                    'minutes' => $shift->durationMinutes,
                    'needs_review' => $shift->needsReview,
                ], $employee->shifts),
            ], $this->employees($request)),
        ]);
    }

    public function export(ReportRequest $request): BinaryFileResponse
    {
        $fileName = sprintf('time-clock-report_%s_%s.xlsx', $request->startDate(), $request->endDate());

        return Excel::download(new ShiftReportExport($this->employees($request)), $fileName);
    }

    /**
     * @return list<EmployeeReport>
     */
    private function employees(ReportRequest $request): array
    {
        return $this->report->forPeriod($request->period(), $request->userId());
    }
}
