<?php

use App\Domain\Aggregation\DateRange;
use App\Domain\Reports\ReportPdf;
use App\Models\TriageSession;
use Tests\Support\SessionFixtures;
use Tests\Support\StaffHelpers;

uses(StaffHelpers::class, SessionFixtures::class);

/*
 * Panel recommendation: the PDF must be graphical and different from the CSV.
 * The CSV keeps the full table; the PDF charts only already-suppressed values.
 */

$meta = ['Barangay: All barangays in scope', 'Period: 2026-11-10 to 2026-12-10 (Asia/Manila)'];
$tierColumns = ['Barangay', 'Home management', 'RHU referral', 'Emergency referral', 'Total sessions'];

it('charts tier outcomes instead of repeating the CSV table', function () use ($meta, $tierColumns) {
    $html = (new ReportPdf)->html('tier_summary', 'Triage outcomes by barangay', $meta, $tierColumns, [
        ['Valladolid', '27', '<5', '<5', '31'],
        ['Bolinawan', '<5', '<5', '<5', '<5'],
    ]);

    expect($html)->toContain('At a glance')
        ->toContain('Most sessions: Valladolid (31).')
        ->toContain('class="bars"')
        ->toContain('Fewer than 5 sessions in total (not charted):</b> Bolinawan.')
        ->toContain('download the CSV version')
        ->not->toContain('class="grid"')
        ->not->toContain('<th>Home management</th>');
});

it('never draws a masked count to scale', function () use ($meta) {
    $html = (new ReportPdf)->html('symptom_summary', 'Sessions by symptom', $meta, ['Symptom code', 'Symptom', 'Sessions'], [
        ['cough', 'Cough', '40'],
        ['fever', 'Fever', '10'],
        ['rash', 'Rash', '<5'],
    ]);

    expect($html)->toContain('width:100%;background:')
        ->toContain('width:25%;background:')
        ->not->toContain('>Rash<')
        ->toContain('2 of 3 symptom codes had 5 or more sessions.');
});

it('limits the symptom chart to the top 15 while the CSV keeps every code', function () use ($meta) {
    $rows = array_map(fn (int $i): array => ["code_{$i}", "Symptom {$i}", (string) (5 + $i)], range(1, 30));
    $html = (new ReportPdf)->html('symptom_summary', 'Sessions by symptom', $meta, ['Symptom code', 'Symptom', 'Sessions'], $rows);

    expect($html)->toContain('Most reported symptoms (top 15)')
        ->toContain('>Symptom 30<')->toContain('>Symptom 16<')
        ->not->toContain('>Symptom 15<');
});

it('explains an all-masked period instead of drawing an empty chart', function () use ($meta, $tierColumns) {
    $html = (new ReportPdf)->html('daily_volume', 'Daily triage volume', $meta, $tierColumns, [
        ['2026-12-01', '<5', '<5', '<5', '<5'],
    ]);

    expect($html)->toContain('No day reached 5 sessions')->not->toContain('class="cols"');
});

it('draws daily volume as a line graph that skips masked days', function () use ($meta, $tierColumns) {
    $html = (new ReportPdf)->html('daily_volume', 'Daily triage volume', $meta, $tierColumns, [
        ['2026-12-01', '20', '9', '<5', '31'],
        ['2026-12-02', '<5', '<5', '<5', '<5'],
        ['2026-12-03', '25', '8', '<5', '36'],
        ['2026-12-04', '22', '<5', '<5', '30'],
    ]);
    preg_match('/data:image\/svg\+xml;base64,([^"]+)/', $html, $m);
    $svg = base64_decode($m[1]);

    // Total and home each break at 12-02, so no polyline crosses the masked day;
    // only 12-03 to 12-04 joins up, for total and for home.
    expect($svg)->toContain('<polyline')
        ->and(substr_count($svg, '<polyline'))->toBe(2)
        ->and(substr_count($svg, '<circle'))->toBe(3 + 3 + 2)
        ->and($html)->toContain('Below 5 (not plotted)')->not->toContain('class="cols"');
});

it('adds the daily trend line graph to the summary PDFs', function () use ($meta, $tierColumns) {
    $trend = [['2026-12-01', '20', '9', '<5', '31'], ['2026-12-02', '22', '8', '<5', '33']];
    $tier = (new ReportPdf)->html('tier_summary', 'Triage outcomes by barangay', $meta, $tierColumns, [['Valladolid', '42', '17', '<5', '64']], $trend);
    $symptom = (new ReportPdf)->html('symptom_summary', 'Sessions by symptom', $meta, ['Symptom code', 'Symptom', 'Sessions'], [['cough', 'Cough', '40']], $trend);

    foreach ([$tier, $symptom] as $html) {
        expect($html)->toContain('Sessions per day in this period')->toContain('data:image/svg+xml;base64,');
    }
    expect((new ReportPdf)->html('tier_summary', 'T', $meta, $tierColumns, [['Valladolid', '42', '17', '<5', '64']]))
        ->not->toContain('data:image/svg+xml');
});

it('keeps the audit log entries in its PDF, with charts by category', function () use ($meta) {
    $html = (new ReportPdf)->html('audit_log', 'Audit log (de-identified)', $meta, ['Recorded', 'Actor', 'Category', 'Action', 'Table', 'Row', 'State before'], [
        ['2026-12-01 10:00:00', 'super_admin #1', 'Data exports', 'created', 'reports', '4', ''],
    ]);

    expect($html)->toContain('Entries by category')->toContain('class="grid"')->toContain('Data exports');
});

it('uses complementary masking for demographics, as the dashboard does', function () {
    config()->set('mycare.demo_reports', true);
    \Illuminate\Support\Facades\Storage::fake('local');
    $version = $this->publishedFixtureVersion();
    $barangay = $this->fixtureBarangay('Valladolid');
    $day = DateRange::today()->subDay()->setTime(9, 0)->utc()->toIso8601String();
    // female 6, male 5, self-described 1, not stated 5: one category below 5.
    foreach (['female' => 6, 'male' => 5, 'self_described' => 1, null => 5] as $gender => $n) {
        for ($i = 0; $i < $n; $i++) {
            $this->storedSession($version, $barangay, $day, [])->forceFill(['gender' => $gender === '' ? null : $gender])->save();
        }
    }
    expect(TriageSession::count())->toBe(17);

    $this->actingAsStaff($this->subAdmin($barangay));
    $from = DateRange::today()->subDays(3)->toDateString();
    $to = DateRange::today()->toDateString();
    $id = $this->postJson('/api/v1/staff/reports', ['type' => 'demo_demographics', 'format' => 'csv', 'from' => $from, 'to' => $to])
        ->assertCreated()->json('report.id');
    $csv = $this->get("/api/v1/staff/reports/{$id}/download")->streamedContent();

    // The smallest visible group (male 5 or not stated 5) is masked too, so the
    // session total from the tier report cannot reveal self-described = 1.
    expect($csv)->toContain('Valladolid,gender,female,6')
        ->and(substr_count($csv, ',gender,') - substr_count($csv, ',gender,female,6'))->toBe(3)
        ->and(preg_match_all('/,gender,[^,]+,<5/', $csv))->toBe(2);
});

it('renders every report type as a PDF without running out of memory', function () {
    config()->set('mycare.demo_reports', true);
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->publishedFixtureVersion();
    foreach (range(1, 15) as $i) {
        $this->fixtureBarangay("Barangay {$i}");
    }
    $this->actingAsStaff($this->superAdmin());
    $from = DateRange::today()->subDays(30)->toDateString();
    $to = DateRange::today()->toDateString();

    foreach (array_keys(\App\Domain\Reports\ReportGenerator::TYPES) as $type) {
        $id = $this->postJson('/api/v1/staff/reports', ['type' => $type, 'format' => 'pdf', 'from' => $from, 'to' => $to])
            ->assertCreated()->json('report.id');
        expect(substr($this->get("/api/v1/staff/reports/{$id}/download")->streamedContent(), 0, 5))->toBe('%PDF-');
    }
});
