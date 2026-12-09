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
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"labels":["Urinary tract infection"]}'])]);

    $response = $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)
        ->assertOk()
        ->assertJsonPath('suggestions.0.label', 'Urinary tract infection');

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
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"labels":["Invented illness"]}'])]);
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)->assertStatus(502);
});

it('rejects an empty model selection when the coded symptom has a catalog label', function () {
    Http::fake(['http://127.0.0.1:11434/api/generate' => Http::response(['response' => '{"labels":[]}'])]);
    $this->withHeaders($this->asDevice($this->device))
        ->postJson('/api/v1/demo/possible-illness', $this->payload)->assertStatus(502);
});
