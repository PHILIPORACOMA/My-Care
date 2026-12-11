<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Domain\Auth\BarangayScope;
use App\Domain\Reports\DemoFeature;
use App\Domain\Reports\LocalConditionAdvisor;
use App\Http\Controllers\Controller;
use App\Models\TriageSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LocalConditionController extends Controller
{
    public function __invoke(Request $request, int $session, LocalConditionAdvisor $advisor): JsonResponse
    {
        abort_unless(DemoFeature::enabled(), 404);
        $query = TriageSession::query()->with(['symptoms.symptomCode', 'clarificationAnswers.question']);
        BarangayScope::apply($query, $request->user());
        $case = $query->findOrFail($session);

        return response()->json([
            'suggestions' => $advisor->suggest($case),
            'note' => 'Unvalidated suggestions for staff review only. Percent is a symptom match, not a diagnosis.',
        ]);
    }
}
