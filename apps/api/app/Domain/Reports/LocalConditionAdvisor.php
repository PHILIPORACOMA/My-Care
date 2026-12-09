<?php

namespace App\Domain\Reports;

use App\Models\TriageSession;
use Illuminate\Support\Facades\Http;

/** Temporary Qwen ranking of existing demo labels; no diagnosis. */
final class LocalConditionAdvisor
{
    /** @return list<array{label: string, evidenceCodes: list<string>}> */
    public function suggest(TriageSession $session): array
    {
        return $this->suggestForCodes(
            $session->symptoms->reject(fn ($s) => $s->negated)->map(fn ($s) => $s->symptomCode?->code)->filter()->values()->all(),
            $session->symptoms->filter(fn ($s) => $s->negated)->map(fn ($s) => $s->symptomCode?->code)->filter()->values()->all(),
            $session->clarificationAnswers->map(fn ($a) => [
                'questionKey' => $a->question?->question_key,
                'answer' => $a->answer,
            ])->values()->all(),
        );
    }

    /** @param list<string> $positiveCodes
     *  @param list<string> $negatedCodes
     *  @param list<array{questionKey: string, answer: string}> $answers
     *  @return list<array{label: string, evidenceCodes: list<string>}>
     */
    public function suggestForCodes(array $positiveCodes, array $negatedCodes = [], array $answers = []): array
    {
        $evidence = DemoConditionSuggestions::evidenceForCodes($positiveCodes);
        if ($evidence === []) {
            return [];
        }

        $model = (string) config('mycare.local_ai_model');
        abort_if($model === '', 503, 'Suggestion service is not configured.');
        abort_if(str_ends_with($model, ':cloud'), 503, 'Suggestion service configuration is unsupported.');

        $input = [
            'positiveSymptomCodes' => array_values(array_unique($positiveCodes)),
            'negatedSymptomCodes' => array_values(array_unique($negatedCodes)),
            'clarificationAnswers' => $answers,
            'allowedLabels' => array_keys($evidence),
        ];
        $prompt = 'Select one to three possible-condition labels supported by the positive symptom codes. '
            .'Use only allowedLabels. When a code has a cause-unclear or injury label, select it without inventing a disease. '
            .'Input: '.json_encode($input, JSON_UNESCAPED_SLASHES);
        $schema = [
            'type' => 'object',
            'properties' => ['labels' => [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'uniqueItems' => true,
                'items' => ['type' => 'string', 'enum' => array_keys($evidence)],
            ]],
            'required' => ['labels'],
            'additionalProperties' => false,
        ];

        try {
            $response = Http::timeout(120)->post('http://127.0.0.1:11434/api/generate', [
                'model' => $model,
                'system' => 'You are a constrained JSON selector for an unvalidated health demo. Reply only with the requested JSON object. Never repeat the input, diagnose, prescribe, or assign urgency.',
                'prompt' => $prompt,
                'stream' => false,
                'format' => $schema,
                'think' => false,
                'options' => ['temperature' => 0, 'num_predict' => 128],
            ]);
        } catch (\Throwable) {
            abort(503, 'Suggestion service is unavailable. Try again later.');
        }
        abort_unless($response->successful(), 503, 'Could not generate suggestions. Try again later.');

        $result = json_decode((string) $response->json('response'), true);
        abort_unless(is_array($result) && isset($result['labels']) && is_array($result['labels']), 502, 'Suggestion service returned invalid data.');

        $suggestions = [];
        foreach ($result['labels'] as $label) {
            abort_unless(is_string($label) && array_key_exists($label, $evidence), 502, 'Suggestion service returned an unsupported label.');
            $suggestions[$label] = ['label' => $label, 'evidenceCodes' => array_values(array_unique($evidence[$label]))];
        }
        abort_if(count($suggestions) === 0 || count($suggestions) > 3, 502, 'Suggestion service returned an invalid number of labels.');

        return array_values($suggestions);
    }
}
