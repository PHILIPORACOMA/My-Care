<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reports\DemoFeature;
use App\Domain\Reports\LocalConditionAdvisor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A local-demo patient view of constrained Qwen labels; never persisted. */
final class DevicePossibleIllnessController extends Controller
{
    public function __invoke(Request $request, LocalConditionAdvisor $advisor): JsonResponse
    {
        abort_unless(DemoFeature::enabled(), 404);

        // This route has no reason to accept raw words, identifiers, or a tier.
        $allowed = ['positiveSymptomCodes', 'negatedSymptomCodes', 'clarificationAnswers'];
        abort_if(array_diff(array_keys($request->all()), $allowed) !== [], 422, 'Only coded symptoms and fixed answers are accepted.');

        $data = $request->validate([
            'positiveSymptomCodes' => ['required', 'array', 'max:20'],
            'positiveSymptomCodes.*' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,79}$/'],
            'negatedSymptomCodes' => ['sometimes', 'array', 'max:20'],
            'negatedSymptomCodes.*' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,79}$/'],
            'clarificationAnswers' => ['sometimes', 'array', 'max:20'],
            'clarificationAnswers.*' => ['required', 'array:questionKey,answer'],
            'clarificationAnswers.*.questionKey' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,79}$/'],
            'clarificationAnswers.*.answer' => ['required', 'string', 'max:80'],
        ]);

        $negated = $data['negatedSymptomCodes'] ?? [];
        $positive = array_values(array_diff($data['positiveSymptomCodes'], $negated));

        return response()->json([
            'suggestions' => $advisor->suggestForCodes($positive, $negated, $data['clarificationAnswers'] ?? []),
            'note' => 'Unvalidated suggestions. Percent is a symptom match, not a diagnosis or a reason to delay care.',
        ]);
    }
}
