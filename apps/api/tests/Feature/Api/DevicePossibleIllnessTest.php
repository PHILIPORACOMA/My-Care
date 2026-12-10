<?php

use App\Models\TriageSession;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Api\ApiTestHelpers;

uses(ApiTestHelpers::class);

beforeEach(function () {
    config()->set('mycare.demo_reports', true);
    config()->set('mycare.local_ai_model', 'qwen3:4b');
    $this->device = $this->makeDevice();
    $this->payload = [
        'positiveSymptomCodes' => ['painful_urination'],
        'negatedSymptomCodes' => [],
        'clarificationAnswers' => [],
    ];
});

it('shows only constrained Qwen labels to an enrolled demo device without storing a result', function () {
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"conditions":[{"label":"Urethritis","likelihood":20},{"label":"Urinary tract infection","likelihood":60},{"label":"Kidney stones","likelihood":20}]}'])]);

    $response = $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)
        ->assertOk()
        ->assertJsonCount(3, 'suggestions')
        ->assertJsonPath('suggestions.0.label', 'Urinary tract infection')
        ->assertJsonPath('suggestions.0.aiPercent', 60)
        ->assertJsonPath('suggestions.1.label', 'Urethritis')
        ->assertJsonPath('suggestions.0.matchPercent', 25)
        ->assertJsonPath('suggestions.0.matchedCount', 1)
        ->assertJsonPath('suggestions.0.symptomCount', 1);

    expect(TriageSession::count())->toBe(0);
    expect(collect($response->headers->getCookies())->pluck('name')->all())->not->toContain('XSRF-TOKEN');
    Http::assertSent(fn ($request): bool =>
        $request->url() === 'http://127.0.0.1:11434/api/generate'
        && str_contains($request['prompt'], 'painful_urination')
        && ! str_contains($request['prompt'], 'patient_number')
        && ! str_contains($request['prompt'], 'outcome_tier')
    );
});

it('requires a device token and the local demo flag', function () {
    $this->postJson('/api/v1/demo/possible-illness', $this->payload)->assertUnauthorized();
    config()->set('mycare.demo_reports', false);
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)->assertNotFound();
});

it('rejects extra patient fields and ignores a negated code', function () {
    Http::fake();
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload + ['patient_number' => '1234567890123456'])
        ->assertUnprocessable();

    $this->postJson('/api/v1/demo/possible-illness', [
        'positiveSymptomCodes' => ['painful_urination'],
        'clarificationAnswers' => [['questionKey' => 'severity', 'answer' => 'yes', 'rawText' => 'private words']],
    ])->assertUnprocessable();

    $this->postJson('/api/v1/demo/possible-illness', [
        'positiveSymptomCodes' => ['painful_urination'],
        'negatedSymptomCodes' => ['painful_urination'],
        'clarificationAnswers' => [],
    ])->assertOk()->assertJsonCount(0, 'suggestions');
    Http::assertNothingSent();
});

it('rejects a condition invented by Qwen', function () {
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"conditions":[{"label":"Invented illness","likelihood":50},{"label":"Urethritis","likelihood":30},{"label":"Kidney stones","likelihood":20}]}'])]);
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)->assertStatus(502);
});

it('rejects an empty model selection when the coded symptom has a catalog label', function () {
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"conditions":[]}'])]);
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)->assertStatus(502);
});

it('ranks by the AI estimate and keeps the catalog symptom match alongside it', function () {
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"conditions":[{"label":"Strep throat","likelihood":10},{"label":"Influenza","likelihood":30},{"label":"Common cold","likelihood":60}]}'])]);

    $suggestions = $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', [
            'positiveSymptomCodes' => ['cold_cough_no_sob', 'sore_throat'],
            'negatedSymptomCodes' => [],
            'clarificationAnswers' => [],
        ])->assertOk()->json('suggestions');

    expect(array_column($suggestions, 'label'))->toBe(['Common cold', 'Influenza', 'Strep throat'])
        ->and(array_column($suggestions, 'aiPercent'))->toBe([60, 30, 10])
        ->and(array_column($suggestions, 'matchPercent'))->toBe([22, 22, 11])
        ->and($suggestions[0]['matchedCount'])->toBe(2)
        ->and($suggestions[0]['symptomCount'])->toBe(2);
    Http::assertSent(fn ($request): bool => $request['format']['properties']['conditions']['minItems'] === 3
        && $request['format']['properties']['conditions']['maxItems'] === 5);
});

it('rejects fewer than three labels when the catalog has three or more', function () {
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"conditions":[{"label":"Urinary tract infection","likelihood":90}]}'])]);
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)->assertStatus(502);
});

it('allows a single label when the catalog has only one for an injury', function () {
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"conditions":[{"label":"Minor cut or abrasion","likelihood":100}]}'])]);
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', [
            'positiveSymptomCodes' => ['minor_wound_no_infection'],
            'negatedSymptomCodes' => [],
            'clarificationAnswers' => [],
        ])->assertOk()->assertJsonPath('suggestions.0.matchPercent', 100)->assertJsonPath('suggestions.0.aiPercent', 100);
});

it('rejects an out-of-range likelihood or a repeated label from Qwen', function () {
    foreach ([
        '{"conditions":[{"label":"Urinary tract infection","likelihood":0},{"label":"Urethritis","likelihood":30},{"label":"Kidney stones","likelihood":20}]}',
        '{"conditions":[{"label":"Urinary tract infection","likelihood":150},{"label":"Urethritis","likelihood":30},{"label":"Kidney stones","likelihood":20}]}',
        '{"conditions":[{"label":"Urethritis","likelihood":40},{"label":"Urethritis","likelihood":30},{"label":"Kidney stones","likelihood":20}]}',
    ] as $reply) {
        Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => $reply])]);
        $this->withHeaders($this->asDevice($this->device))
            ->postJson('/api/v1/demo/possible-illness', $this->payload)->assertStatus(502);
    }
});
