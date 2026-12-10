<?php

use App\Domain\Aggregation\DateRange;
use App\Domain\Reports\ReportGenerator;
use App\Models\AuditLog;
use App\Models\Report;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SessionFixtures;
use Tests\Support\StaffHelpers;

uses(StaffHelpers::class, SessionFixtures::class);

/*
 * Panel recommendation (CAPSTONE-30 minutes): "Add a forensic report".
 */
beforeEach(function () {
    Storage::fake('local');
    $this->valladolid = $this->fixtureBarangay('Valladolid');
    $this->from = DateRange::today()->subDays(10)->toDateString();
    $this->to = DateRange::today()->toDateString();
});

function forensic(array $input = []): array
{
    return test()->postJson('/api/v1/staff/reports', [
        'type' => 'forensic', 'format' => 'csv', 'from' => test()->from, 'to' => test()->to, ...$input,
    ])->assertStatus(201)->json('report');
}

it('is for super-admins only, and hidden from sub-admins', function () {
    $nurse = $this->subAdmin($this->valladolid);
    $this->actingAsStaff($nurse);

    $this->postJson('/api/v1/staff/reports', ['type' => 'forensic', 'format' => 'pdf', 'from' => $this->from, 'to' => $this->to])
        ->assertStatus(409);
    expect(collect($this->getJson('/api/v1/staff/reports')->json('types'))->pluck('key'))->not->toContain('forensic');

    $this->flushHeaders()->actingAsStaff($this->superAdmin());
    $report = forensic();
    $this->flushHeaders()->actingAsStaff($nurse);
    $this->get("/api/v1/staff/reports/{$report['id']}/download")->assertStatus(404);
});

it('shows a change before and after, scoped to one account', function () {
    $admin = $this->superAdmin('lead@mycare.example');
    $nurse = $this->subAdmin($this->valladolid);
    $this->actingAsStaff($admin);

    // Two changes to the same account: the first one's "after" is the
    // second one's "before"; the second one's "after" is the record now.
    $nurse->update(['email' => 'nurse2@example.test']);
    $nurse->update(['email' => 'nurse3@example.test']);

    $report = forensic(['actorId' => $admin->id, 'targetTable' => 'users', 'targetId' => $nurse->id]);
    $csv = $this->get("/api/v1/staff/reports/{$report['id']}/download")->assertStatus(200)->streamedContent();

    expect($csv)->toContain('Scope: Account: super_admin #'.$admin->id.' (lead@mycare.example); Record: users #'.$nurse->id)
        ->toContain('email: nurse@example.test → nurse2@example.test (until entry')
        ->toContain('email: nurse2@example.test → nurse3@example.test (current)')
        ->toContain('Evidence seal (SHA-256 chain over 2 entries)')
        ->toContain('Internal: names staff accounts');
});

it('never shows secrets or an attempted sign-in address', function () {
    $admin = $this->superAdmin();
    $nurse = $this->subAdmin($this->valladolid);
    $this->actingAsStaff($admin);
    $nurse->update(['password_hash' => bcrypt('another-test-pass')]);
    AuditLog::create(['actor_id' => null, 'actor_label' => 'system', 'action_type' => 'login_failed', 'target_table' => 'users',
        'old_value' => ['attempted_email' => 'typo@example.test'], 'created_at' => now('UTC')]);

    $csv = $this->get('/api/v1/staff/reports/'.forensic()['id'].'/download')->streamedContent();

    expect($csv)->toContain('password_hash: changed (values are never shown)')
        ->toContain('Failed sign-in (the address typed is not kept)')
        ->not->toContain('typo@example.test')
        ->not->toContain('$2y$');
});

it('gives the same seal for unchanged entries and a different one after tampering', function () {
    $admin = $this->superAdmin();
    $this->actingAsStaff($admin);
    $this->subAdmin($this->valladolid)->update(['email' => 'changed@example.test']);

    $seal = fn (): string => str($this->get('/api/v1/staff/reports/'.forensic(['category' => 'accounts'])['id'].'/download')->streamedContent())
        ->match('/entries\): ([0-9a-f]{64})/')->toString();

    $first = $seal();
    expect($seal())->toBe($first);

    AuditLog::query()->where('target_table', 'users')->where('action_type', 'updated')->update(['old_value' => json_encode(['email' => 'forged@example.test'])]);
    expect($seal())->not->toBe($first)->and(strlen($first))->toBe(64);
});

it('lists skipped entry numbers', function () {
    $this->actingAsStaff($this->superAdmin());
    $entry = fn () => AuditLog::create(['actor_id' => null, 'actor_label' => 'system', 'action_type' => 'created', 'target_table' => 'devices', 'target_id' => 1, 'created_at' => now('UTC')]);
    $entry();
    $gone = $entry();
    $entry();
    AuditLog::query()->whereKey($gone->id)->delete();

    $html = app(\App\Domain\Reports\ReportPdf::class)->html('forensic', 'Forensic report', [], [], [],
        [], app(\App\Domain\Reports\ForensicReport::class)->build(DateRange::fromInput($this->from, $this->to), [])['context']);

    expect($html)->toContain('Skipped entry numbers in this period:</b> '.$gone->id);
});

it('renders the PDF with the activity graph, and fingerprints every report file', function () {
    $this->actingAsStaff($this->superAdmin());
    $this->subAdmin($this->valladolid);

    $report = forensic(['format' => 'pdf']);
    $download = $this->get("/api/v1/staff/reports/{$report['id']}/download")->assertStatus(200);
    $pdf = $download->streamedContent();

    expect(substr($pdf, 0, 5))->toBe('%PDF-')
        ->and($report['sha256'])->toBe(hash('sha256', $pdf))
        ->and($download->headers->get('X-Content-SHA256'))->toBe($report['sha256']);

    // A file changed on the server after it was generated is refused.
    Storage::disk('local')->put(ReportGenerator::path(Report::findOrFail($report['id'])), $pdf.'tampered');
    $this->get("/api/v1/staff/reports/{$report['id']}/download")->assertStatus(409);
});

it('rejects unknown filters', function () {
    $this->actingAsStaff($this->superAdmin());

    $this->postJson('/api/v1/staff/reports', ['type' => 'forensic', 'format' => 'csv', 'from' => $this->from, 'to' => $this->to, 'targetTable' => 'triage_sessions'])
        ->assertStatus(422)->assertJsonValidationErrors('targetTable');
    $this->postJson('/api/v1/staff/reports', ['type' => 'forensic', 'format' => 'csv', 'from' => $this->from, 'to' => $this->to, 'targetId' => 3])
        ->assertStatus(422)->assertJsonValidationErrors('targetId');
});
