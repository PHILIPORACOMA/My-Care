<?php

namespace App\Domain\Reports;

use App\Models\TriageSession;
use Illuminate\Support\Facades\Http;

/** Temporary Qwen ranking and likelihood estimate of existing demo labels; no diagnosis. */
final class LocalConditionAdvisor
{
    private const MIN_LABELS = 3;

    private const MAX_LABELS = 5;

    /** @return list<array{label: string, evidenceCodes: list<string>, matchedCount: int, symptomCount: int, matchPercent: int, aiPercent: int}> */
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
     *  @return list<array{label: string, evidenceCodes: list<string>, matchedCount: int, symptomCount: int, matchPercent: int, aiPercent: int}>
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

        // Three to five labels when the catalog has that many; fewer only when it does not.
        $scores = DemoConditionSuggestions::matchScores($positiveCodes);
        $min = min(self::MIN_LABELS, count($scores));
        $max = min(self::MAX_LABELS, count($scores));
        $symptomCount = count(array_unique(array_merge(...array_values($evidence))));

        $input = [
            'positiveSymptomCodes' => array_values(array_unique($positiveCodes)),
            'negatedSymptomCodes' => array_values(array_unique($negatedCodes)),
            'clarificationAnswers' => $answers,
            'allowedLabels' => array_keys($scores),
            'symptomMatches' => array_map(fn (array $score) => $score['matchedCount'], $scores),
        ];
        $prompt = "Select {$min} to {$max} possible-condition labels for this whole set of positive symptom codes and answers. "
            .'Use only allowedLabels. For each, give likelihood: a whole number from 1 to 100 for how likely it is '
            .'relative to the others, considering all the symptoms together, the answers, and how common the condition is. '
            .'Give the most likely label the highest number and avoid equal numbers unless they are truly equal. '
            .'Labels ending in ", cause unclear" only restate a symptom: rank a specific condition above them when the symptoms fit it, '
            .'and include them only as a fallback. For an injury label, include it without inventing a disease. '
            .'Input: '.json_encode($input, JSON_UNESCAPED_SLASHES);
        $schema = [
            'type' => 'object',
            'properties' => ['conditions' => [
                'type' => 'array', 'minItems' => $min, 'maxItems' => $max,
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'label' => ['type' => 'string', 'enum' => array_keys($scores)],
                        'likelihood' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                    'required' => ['label', 'likelihood'],
                    'additionalProperties' => false,
                ],
            ]],
            'required' => ['conditions'],
            'additionalProperties' => false,
        ];

        // A CPU-only Qwen reply with per-label likelihoods can pass PHP's default 30 s;
        // allow the HTTP timeout below plus a margin for this demo-only request.
        set_time_limit(150);

        try {
            $response = Http::timeout(120)->post('http://127.0.0.1:11434/api/generate', [
                'model' => $model,
                'system' => 'You are a constrained JSON ranker for an unvalidated health demo. Reply only with the requested JSON object. Never repeat the input, diagnose, prescribe, or assign urgency.',
                'prompt' => $prompt,
                'stream' => false,
                'format' => $schema,
                'think' => false,
                'options' => ['temperature' => 0, 'num_predict' => 256],
            ]);
        } catch (\Throwable) {
            abort(503, 'Suggestion service is unavailable. Try again later.');
        }
        abort_unless($response->successful(), 503, 'Could not generate suggestions. Try again later.');

        $result = json_decode((string) $response->json('response'), true);
        abort_unless(is_array($result) && isset($result['conditions']) && is_array($result['conditions']), 502, 'Suggestion service returned invalid data.');

        $likelihood = [];
        foreach ($result['conditions'] as $item) {
            $label = is_array($item) ? ($item['label'] ?? null) : null;
            $weight = is_array($item) ? ($item['likelihood'] ?? null) : null;
            abort_unless(is_string($label) && array_key_exists($label, $evidence), 502, 'Suggestion service returned an unsupported label.');
            abort_unless(is_int($weight) && $weight >= 1 && $weight <= 100, 502, 'Suggestion service returned an invalid likelihood.');
            abort_if(array_key_exists($label, $likelihood), 502, 'Suggestion service repeated a label.');
            $likelihood[$label] = $weight;
        }
        abort_if(count($likelihood) < $min || count($likelihood) > $max, 502, 'Suggestion service returned an invalid number of labels.');

        // Qwen's weights become shares of the listed conditions; the server, not the model, does the division.
        $total = array_sum($likelihood);
        $suggestions = [];
        foreach ($likelihood as $label => $weight) {
            $suggestions[] = [
                'label' => $label,
                'evidenceCodes' => array_values(array_unique($evidence[$label])),
                'matchedCount' => $scores[$label]['matchedCount'],
                'symptomCount' => $symptomCount,
                'matchPercent' => $scores[$label]['matchPercent'],
                'aiPercent' => (int) round($weight * 100 / $total),
            ];
        }

        // Highest AI estimate first, then more matching symptoms, then Qwen's order.
        $qwenOrder = array_flip(array_keys($likelihood));
        usort($suggestions, fn (array $a, array $b) => $b['aiPercent'] <=> $a['aiPercent']
            ?: $b['matchedCount'] <=> $a['matchedCount']
            ?: $qwenOrder[$a['label']] <=> $qwenOrder[$b['label']]);

        return $suggestions;    }
}
