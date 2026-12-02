<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Sd\TimeClock\Application\EmployeeListing;
use Sd\TimeClock\Http\Requests\EmployeeSearchRequest;

/**
 * Admin employee search, used to assign employee codes.
 */
final class EmployeeController
{
    public function index(EmployeeSearchRequest $request, EmployeeListing $listing): JsonResponse
    {
        return new JsonResponse(['employees' => $listing->search($request->term())]);
    }
}
