<?php

use App\Domain\Aggregation\DateRange;
use App\Domain\Reports\DemoConditionSuggestions;
use App\Models\SymptomCode;
use Tests\Support\SessionFixtures;
use Tests\Support\StaffHelpers;

uses(StaffHelpers::class, SessionFixtures::class);

beforeEach(function () {
    config()->set('mycare.demo_reports', true);
    $this->version = $this->publishedFixtureVersion();
    $this->first = $this->fixtureBarangay('Valladolid');
    $this->second = $this->fixtureBarangay('Bolinawan');
    SymptomCode::firstOrCreate(['code' => 'painful_urination'], ['display_name' => 'Painful urination', 'needs_clarification' => false]);
    $day = DateRange::today()->subDay()->setTime(9, 0)->utc()->toIso8601String();
    $case = $this->storedSession($this->version, $this->first, $day, ['painful_urination']);
    $case->forceFill(['patient_number' => '1234567890123456', 'age_band' => '30-44', 'gender' => 'female', 'economic_group' => 'low'])->save();
    $other = $this->storedSession($this->version, $this->second, $day, ['painful_urination']);
    $other->forceFill(['patient_number' => '9876543210987654'])->save();
    $this->from = DateRange::today()->subDays(3)->toDateString();
    $this->to = DateRange::today()->toDateString();
});

it('shows possible conditions only in the signed-in staff barangay', function () {
    $this->getJson('/api/v1/staff/demo-cases')->assertUnauthorized();
    $this->actingAsStaff($this->subAdmin($this->first));
    $cases = $this->getJson("/api/v1/staff/demo-cases?from={$this->from}&to={$this->to}")
        ->assertOk()->json('cases');
    expect($cases)->toHaveCount(1)
        ->and($cases[0]['patientNumber'])->toBe('1234567890123456')
        ->and($cases[0]['possibleConditions'])->toBe(['Urinary tract infection', 'Urethritis', 'Kidney stones', 'Sexually transmitted infection']);
    $this->getJson("/api/v1/staff/demo-cases?from={$this->from}&to={$this->to}&barangayId={$this->second->id}")
        ->assertJsonCount(0, 'cases');
});

it('does not suggest a condition from a negated symptom', function () {
    $day = DateRange::today()->subDay()->setTime(9, 0)->utc()->toIso8601String();
    $session = $this->storedSession($this->version, $this->first, $day, [], [], null, ['painful_urination']);
    expect(DemoConditionSuggestions::forSession($session->load('symptoms.symptomCode')))->toBe([]);
});

it('uses the expanded demo catalog only for supported positive codes', function () {
    $examples = [
        'headache_mild_moderate' => ['Tension headache', 'Migraine', 'Sinusitis', 'Dehydration'],
        'cough_persistent' => ['Pulmonary tuberculosis', 'Chronic bronchitis', 'Asthma', 'Gastroesophageal reflux', 'Postnasal drip'],
        'vaginal_discharge_itching' => ['Vaginal yeast infection', 'Bacterial vaginosis', 'Trichomoniasis'],
        'chest_pain_unspecified' => ['Chest pain, cause unclear', 'Muscle strain', 'Gastroesophageal reflux', 'Angina', 'Anxiety'],
    ];
    $day = DateRange::today()->subDay()->setTime(9, 0)->utc()->toIso8601String();
    foreach ($examples as $code => $expected) {
        SymptomCode::firstOrCreate(['code' => $code], ['display_name' => $code, 'needs_clarification' => false]);
        $session = $this->storedSession($this->version, $this->first, $day, [$code]);
        expect(DemoConditionSuggestions::forSession($session->load('symptoms.symptomCode')))->toBe($expected);
    }
});

it('covers every symptom code in the 50-code draft bundle', function () {
    $codes = [
        'fever_mild', 'cold_cough_no_sob', 'headache_mild_moderate', 'minor_wound_no_infection', 'diarrhea_mild_no_dehydration',
        'muscle_pain_post_exertion', 'fever_persistent', 'cough_persistent', 'diarrhea_mild_dehydration', 'elevated_bp_mild_stable',
        'wound_early_infection', 'spotting_first_trimester_mild', 'animal_bite_stable', 'excessive_thirst_urination', 'difficulty_breathing',
        'chest_pain_severe_radiating', 'stroke_signs', 'abdominal_pain_severe_rigidity', 'vaginal_bleeding_heavy_pregnancy', 'seizure_loss_of_consciousness',
        'allergic_reaction_severe', 'bleeding_severe_uncontrolled', 'fever_high_stiff_neck_altered_consciousness', 'abdominal_pain_ordinary', 'nausea_vomiting',
        'heartburn_acid_reflux', 'constipation', 'blood_in_stool', 'sore_throat', 'runny_blocked_nose',
        'ear_pain_discharge', 'toothache_swollen_gums', 'red_itchy_eyes', 'skin_rash_itching', 'boil_abscess',
        'burns', 'sprain_joint_injury', 'back_pain', 'joint_pain_swelling', 'painful_urination',
        'dizziness_fainting', 'palpitations', 'numbness_tingling', 'swollen_feet_legs', 'tiredness_weakness',
        'fever_with_rash_or_bleeding', 'insect_sting', 'snake_bite', 'vaginal_discharge_itching', 'chest_pain_unspecified',
    ];

    expect($codes)->toHaveCount(50);
    foreach ($codes as $code) {
        $this->assertNotEmpty(DemoConditionSuggestions::evidenceForCodes([$code]), $code);
    }
});

it('masks small demographic counts in CSV and creates a graphical PDF', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $this->actingAsStaff($this->subAdmin($this->first));
    $input = ['type' => 'demo_demographics', 'from' => $this->from, 'to' => $this->to];
    $csvId = $this->postJson('/api/v1/staff/reports', $input + ['format' => 'csv'])->assertCreated()->json('report.id');
    $csv = $this->get("/api/v1/staff/reports/{$csvId}/download")->streamedContent();
    expect($csv)->toContain('<5')->not->toContain('Bolinawan');

    $pdfId = $this->postJson('/api/v1/staff/reports', $input + ['format' => 'pdf'])->assertCreated()->json('report.id');
    $pdf = $this->get("/api/v1/staff/reports/{$pdfId}/download")->streamedContent();
    expect(substr($pdf, 0, 5))->toBe('%PDF-');

    $conditionsId = $this->postJson('/api/v1/staff/reports', [
        'type' => 'demo_conditions', 'format' => 'csv', 'from' => $this->from, 'to' => $this->to,
    ])->assertCreated()->json('report.id');
    $conditions = $this->get("/api/v1/staff/reports/{$conditionsId}/download")->streamedContent();
    expect($conditions)->toContain('"Urinary tract infection",<5')->not->toContain('Bolinawan');
});

it('hides demo reports when disabled', function () {
    config()->set('mycare.demo_reports', false);
    $this->actingAsStaff($this->subAdmin($this->first));
    $this->getJson('/api/v1/staff/demo-cases')->assertNotFound();
    $this->getJson('/api/v1/staff/reports')->assertJsonMissing(['key' => 'demo_demographics']);
    $this->getJson('/api/v1/staff/reports')->assertJsonMissing(['key' => 'demo_conditions']);
    $this->postJson('/api/v1/staff/reports', [
        'type' => 'demo_demographics', 'format' => 'csv', 'from' => $this->from, 'to' => $this->to,
    ])->assertUnprocessable();
});

it('shows scoped and suppressed demographics on both staff dashboards', function () {
    for ($i = 0; $i < 4; $i++) {
        $session = $this->storedSession($this->version, $this->first, DateRange::today()->subDay()->setTime(9, 0)->utc()->toIso8601String(), ['painful_urination']);
        $session->forceFill(['age_band' => '30-44', 'gender' => 'female', 'economic_group' => 'low'])->save();
    }
    $this->artisan('mycare:aggregate')->assertSuccessful();

    $this->actingAsStaff($this->subAdmin($this->first));
    $staff = $this->getJson("/api/v1/staff/dashboard?from={$this->from}&to={$this->to}")->assertOk()->json();
    expect($staff['demographics']['age_band']['30-44']['value'])->toBe(5)
        ->and($staff['demographics']['age_band']['18-29']['value'])->toBeNull()
        ->and($staff['demographics']['age_band']['Not stated']['display'])->toBe('<5');

    $this->actingAsStaff($this->superAdmin());
    $console = $this->getJson('/api/v1/console/system-health')->assertOk()->json();
    expect($console['demographics']['age_band']['30-44']['value'])->toBe(5)
        ->and($console['demographics']['age_band']['Not stated']['value'])->toBeNull();

    config()->set('mycare.demo_reports', false);
    $this->getJson('/api/v1/console/system-health')->assertJsonMissingPath('demographics');
    $this->getJson('/api/v1/staff/dashboard')->assertJsonMissingPath('demographics');
});

it('asks only the loopback model for allowed staff suggestions', function () {
    config()->set('mycare.local_ai_model', 'local-demo-model');
    Illuminate\Support\Facades\Http::fake([
        'http://127.0.0.1:11434/api/generate' => Illuminate\Support\Facades\Http::response(['response' => '{"conditions":[{"label":"Urinary tract infection","likelihood":50},{"label":"Urethritis","likelihood":30},{"label":"Kidney stones","likelihood":20}]}']),
    ]);
    $this->actingAsStaff($this->subAdmin($this->first));

    $case = \App\Models\TriageSession::where('barangay_id', $this->first->id)->firstOrFail();
    $this->postJson("/api/v1/staff/demo-cases/{$case->id}/local-suggestions")
        ->assertOk()->assertJsonPath('suggestions.0.label', 'Urinary tract infection')
        ->assertJsonPath('suggestions.0.evidenceCodes.0', 'painful_urination')
        ->assertJsonPath('suggestions.0.matchPercent', 25)
        ->assertJsonPath('suggestions.0.aiPercent', 50);
    Illuminate\Support\Facades\Http::assertSent(function ($request): bool {
        $prompt = $request['prompt'];

        return $request->url() === 'http://127.0.0.1:11434/api/generate'
            && str_contains($prompt, 'painful_urination')
            && ! str_contains($prompt, '1234567890123456')
            && ! str_contains($prompt, '30-44');
    });

    $other = \App\Models\TriageSession::where('barangay_id', $this->second->id)->firstOrFail();
    $this->postJson("/api/v1/staff/demo-cases/{$other->id}/local-suggestions")->assertNotFound();
});

it('rejects invented labels from Qwen', function () {
    config()->set('mycare.local_ai_model', 'local-demo-model');
    Illuminate\Support\Facades\Http::fake([
        'http://127.0.0.1:11434/api/generate' => Illuminate\Support\Facades\Http::response(['response' => '{"conditions":[{"label":"Invented illness","likelihood":50},{"label":"Urethritis","likelihood":30},{"label":"Kidney stones","likelihood":20}]}']),
    ]);
    $this->actingAsStaff($this->subAdmin($this->first));
    $case = \App\Models\TriageSession::where('barangay_id', $this->first->id)->firstOrFail();
    $this->postJson("/api/v1/staff/demo-cases/{$case->id}/local-suggestions")->assertStatus(502);
});
