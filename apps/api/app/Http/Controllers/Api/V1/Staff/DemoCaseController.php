<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Domain\Aggregation\DateRange;
use App\Domain\Reports\DemoCaseReader;
use App\Domain\Reports\DemoFeature;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DemoCaseController extends Controller
{
    public function __invoke(Request $request, DemoCaseReader $reader): JsonResponse
    {
        abort_unless(DemoFeature::enabled(), 404);

        return response()->json(['cases' => $reader->read(
            $request->user(),
            DateRange::fromInput($request->query('from'), $request->query('to')),
            $request->query('barangayId') === null ? null : (int) $request->query('barangayId'),
        )]);
    }
}
