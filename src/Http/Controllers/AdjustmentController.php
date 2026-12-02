<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Sd\TimeClock\Application\AdjustmentAudit;
use Sd\TimeClock\Application\CorrectPunches;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\Exceptions\AdjustmentRejected;
use Sd\TimeClock\Http\AdjustmentErrorResponse;
use Sd\TimeClock\Http\Requests\ReportRequest;
use Sd\TimeClock\Http\Requests\StoreAdjustmentRequest;
use Sd\TimeClock\Http\Time;

/**
 * Admin corrections (append-only) and their audit log.
 */
final class AdjustmentController
{
    public function store(StoreAdjustmentRequest $request, CorrectPunches $correctPunches): JsonResponse
    {
        try {
            $stored = $correctPunches->handle(
                employeeId: $request->employeeId(),
                authorId: (int) $request->user()->getAuthIdentifier(),
                reason: $request->reason(),
                corrections: $request->corrections(),
            );
        } catch (AdjustmentRejected $rejected) {
            return AdjustmentErrorResponse::from($rejected);
        }

        return new JsonResponse(['adjustments' => array_map(fn (Adjustment $a) => self::toArray($a), $stored)], 201);
    }

    /** Corrections made in the date range (`start`/`end`, like the report), newest first. */
    public function index(ReportRequest $request, AdjustmentAudit $audit): JsonResponse
    {
        return new JsonResponse([
            'start' => $request->startDate(),
            'end' => $request->endDate(),
            'timezone' => $request->period()->timezone->getName(),
            'adjustments' => array_map(fn (array $row) => self::toArray($row['adjustment']) + [
                'employee' => $row['employee'],
                'author' => $row['author'],
                'target' => $row['target'] === null ? null : [
                    'type' => $row['target']['type']->value,
                    'occurred_at' => Time::iso($row['target']['occurred_at']),
                ],
            ], $audit->forPeriod($request->period(), $request->userId())),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function toArray(Adjustment $adjustment): array
    {
        return [
            'id' => $adjustment->id,
            'action' => $adjustment->action->value,
            'user_id' => $adjustment->userId,
            'punch_event_id' => $adjustment->punchEventId,
            'adjustment_id' => $adjustment->targetAdjustmentId,
            'type' => $adjustment->type?->value,
            'occurred_at' => Time::iso($adjustment->occurredAt),
            'reason' => $adjustment->reason,
            'created_by' => $adjustment->createdBy,
            'created_at' => Time::iso($adjustment->createdAt),
        ];
    }
}
