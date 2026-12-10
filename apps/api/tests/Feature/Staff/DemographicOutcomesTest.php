<?php

use App\Domain\Aggregation\DateRange;
use App\Domain\Aggregation\SuppressionRule;
use App\Domain\Reports\DemographicOutcomes;
use App\Domain\Reports\ReportPdf;
use App\Models\SymptomCode;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SessionFixtures;
use Tests\Support\StaffHelpers;

uses(StaffHelpers::class, SessionFixtures::class);

beforeEach(function () {
    config()->set('mycare.demo_reports', true);
    Storage::fake('local');
    $this->version = $this->publishedFixtureVersion();
    $this->first = $this->fixtureBarangay('Valladolid');
    $this->second = $this->fixtureBarangay('Bolinawan');
    SymptomCode::firstOrCreate(['code' => 'painful_urination'], ['display_name' => 'Painful urination', 'needs_clarification' => false]);
    $day = DateRange::today()->subDay()->setTime(9, 0)->utc()->toIso8601String();

    $profile = function ($session, array $fields): void {
        $session->forceFill($fields)->save();
    };
    // Valladolid: 6 RHU referrals (women 30-44, low), 7 home (men 18-29,
    // middle), 2 emergencies with no profile stated.
    for ($i = 0; $i < 6; $i++) {
        $profile($this->storedSession($this->version, $this->first, $day, ['code_b', 'painful_urination']),
            ['gender' => 'female', 'age_band' => '30-44', 'economic_group' => 'low']);
    }
    for ($i = 0; $i < 7; $i++) {
        $profile($this->storedSession($this->version, $this->first, $day, ['code_a']),
            ['gender' => 'male', 'age_band' => '18-29', 'economic_group' => 'middle']);
    }
    for ($i = 0; $i < 2; $i++) {
        $profile($this->storedSession($this->version, $this->first, $day, ['code_b'], ['severity' => 'worst']), ['gender' => 'female']);
    }
    // Another barangay, which a Valladolid account must never see.
    for ($i = 0; $i < 5; $i++) {
        $profile($this->storedSession($this->version, $this->second, $day, ['code_a']), ['gender' => 'self_described']);
    }

    $this->from = DateRange::today()->subDays(3)->toDateString();
    $this->to = DateRange::today()->toDateString();
});

function outcomesCsv(object $test, string $format = 'csv'): string
{
    $id = $test->postJson('/api/v1/staff/reports', [
        'type' => 'demo_outcomes_by_group', 'format' => $format, 'from' => $test->from, 'to' => $test->to,
    ])->assertCreated()->json('report.id');

    return $test->get("/api/v1/staff/reports/{$id}/download")->streamedContent();
}

it('breaks triage outcomes down by gender, age range and economic group, in the staff barangay only', function () {
    $this->actingAsStaff($this->subAdmin($this->first));
    $csv = outcomesCsv($this);

    expect($csv)
        ->toContain('Dimension,Group,"Home management","RHU referral","Emergency referral","Total sessions"')
        // Women: 6 RHU referrals, 8 checks in all; their 0 home and 2
        // emergencies stay masked.
        ->toContain('Gender,Female,<5,6,<5,8,"Kidney stones (6); Sexually transmitted infection (6); Urethritis (6)"')
        ->toContain('Gender,Male,7,<5,<5,7,"None reached 5"')
        ->toContain('"Age range",18-29,7,<5,<5,7')
        ->toContain('"Age range",30-44,<5,6,<5,6')
        ->toContain('"Economic group",Low,<5,6,<5,6')
        // Bolinawan's five self-described checks are out of scope.
        ->toContain('Gender,Self-described,<5,<5,<5,<5')
        ->not->toContain('Bolinawan');
});

it('combines every barangay in scope for a super-admin', function () {
    $this->actingAsStaff($this->superAdmin());
    // Bolinawan's five home checks now count. Their total is masked too: it
    // is the only other open cell in a total column with one masked group.
    expect(outcomesCsv($this))->toContain('Gender,Self-described,5,<5,<5,<5');
});

it('never leaves a single masked cell in any row or column', function () {
    mt_srand(20261210);
    for ($run = 0; $run < 300; $run++) {
        $groups = [];
        foreach (['a', 'b', 'c', 'd'] as $group) {
            $groups[$group] = ['home' => mt_rand(0, 14), 'rhu' => mt_rand(0, 14), 'emergency' => mt_rand(0, 9)];
        }
        $cells = DemographicOutcomes::protect($groups);

        $masked = fn (string $d): bool => $d === SuppressionRule::MASK;
        foreach ($groups as $group => $tiers) {
            foreach (array_values([...$tiers, array_sum($tiers)]) as $i => $value) {
                if ($value < SuppressionRule::THRESHOLD) {
                    expect($cells[$group][$i])->toBe(SuppressionRule::MASK);
                } elseif (! $masked($cells[$group][$i])) {
                    expect($cells[$group][$i])->toBe((string) $value);
                }
            }
            expect(count(array_filter($cells[$group], $masked)))->not->toBe(1);
        }
        for ($i = 0; $i < 4; $i++) {
            expect(count(array_filter(array_column($cells, $i), $masked)))->not->toBe(1);
        }
    }
});

it('draws a graphical PDF with a chart per dimension', function () {
    $this->actingAsStaff($this->subAdmin($this->first));
    expect(substr(outcomesCsv($this, 'pdf'), 0, 5))->toBe('%PDF-');

    $rows = array_slice(array_map('str_getcsv', explode("\n", trim(outcomesCsv($this)))), 8);
    $html = app(ReportPdf::class)->html('demo_outcomes_by_group', 'Triage outcomes by demographic group', [], [], $rows);
    expect($html)->toContain('By gender')->toContain('By age range')->toContain('By economic group')
        ->toContain('Kidney stones (6)')
        ->toContain('Most RHU referrals: 30-44 (Age range), 6.');
});

it('is hidden with the other demographic reports when that feature is off', function () {
    config()->set('mycare.demo_reports', false);
    $this->actingAsStaff($this->subAdmin($this->first));
    $this->getJson('/api/v1/staff/reports')->assertJsonMissing(['key' => 'demo_outcomes_by_group']);
    $this->postJson('/api/v1/staff/reports', [
        'type' => 'demo_outcomes_by_group', 'format' => 'csv', 'from' => $this->from, 'to' => $this->to,
    ])->assertUnprocessable();
});
