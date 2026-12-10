<?php

namespace App\Domain\Reports;

use App\Domain\Aggregation\AggregateReader;
use App\Domain\Aggregation\DateRange;
use App\Domain\Aggregation\SuppressionRule;
use App\Domain\Auth\BarangayScope;
use App\Domain\DomainActionException;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\Report;
use App\Models\SymptomCode;
use App\Models\TriageSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Data & Reports export, CSV or PDF (Figure 34, UT-018), and the de-identified
 * audit log export (Figure 41).
 *
 * "Every export inherits the same privacy guarantees as the live dashboard":
 * every count is written through SuppressionRule, every query is scoped through
 * BarangayScope, and no row identifies a patient — there is nothing in the
 * aggregate tables that could. The REPORT row (Table 18) is created through the
 * model, so the export itself is audited ("data exports", Figure 41).
 *
 * Deliberately absent: an all-barangay total row beneath per-barangay rows.
 * With one barangay suppressed, subtracting the others from that total would
 * reveal it.
 */
final class ReportGenerator
{
    public const TYPES = [
        'tier_summary' => 'Triage outcomes by barangay',
        'symptom_summary' => 'Sessions by symptom',
        'daily_volume' => 'Daily triage volume',
        'demo_demographics' => 'Demographics',
        'demo_conditions' => 'Possible conditions',
        'demo_outcomes_by_group' => 'Triage outcomes by demographic group',
        'audit_log' => 'Audit log (de-identified)',
        'forensic' => 'Forensic report',
    ];

    /** Reports about staff activity rather than patients: super-admin only. */
    public const SUPER_ADMIN_ONLY = ['audit_log', 'forensic'];

    /** Reports built on the optional profile fields and possible conditions: shown only while that feature is on. */
    public const DEMO_TYPES = ['demo_demographics', 'demo_conditions', 'demo_outcomes_by_group'];

    public const FORMATS = ['csv', 'pdf'];

    public function __construct(
        private readonly AggregateReader $reader,
        private readonly DemographicSummary $demographics,
        private readonly ReportPdf $pdf,
        private readonly ForensicReport $forensic,
        private readonly DemographicOutcomes $outcomesByGroup,
    )
    {
    }

    /**
     * @param  array{actorId?: int|null, category?: string|null, targetTable?: string|null, targetId?: int|null}  $filters  Forensic report only.
     *
     * @throws DomainActionException
     */
    public function generate(User $user, string $type, DateRange $range, string $format, ?int $barangayId, array $filters = []): Report
    {
        if (! array_key_exists($type, self::TYPES) || ! in_array($format, self::FORMATS, true)) {
            throw DomainActionException::invalid(['type' => ['Unknown report type or format.']]);
        }
        if (in_array($type, self::DEMO_TYPES, true) && ! DemoFeature::enabled()) {
            throw DomainActionException::invalid(['type' => ['This report is unavailable.']]);
        }

        if (in_array($type, self::SUPER_ADMIN_ONLY, true) && ! BarangayScope::isUnscoped($user)) {
            throw DomainActionException::conflict($type === 'forensic' ? 'Only a super-admin can generate a forensic report.' : 'Only a super-admin can export the audit log.');
        }
        if ($type === 'forensic') {
            // It covers the whole system's staff activity, not one barangay.
            $barangayId = null;
            $filters = $this->forensicFilters($filters);
        }

        // A sub-admin's report is always their own barangay's, whatever was
        // requested (UT-016). An explicit request for another barangay is an
        // error rather than a silent substitution.
        if (! BarangayScope::isUnscoped($user)) {
            if ($barangayId !== null && $barangayId !== $user->barangay_id) {
                throw DomainActionException::conflict('This account can only report on its assigned barangay.');
            }
            $barangayId = $user->barangay_id;
        }

        $barangay = $barangayId === null ? null : Barangay::find($barangayId);

        [$columns, $rows] = match ($type) {
            'tier_summary' => $this->tierSummary($user, $range, $barangayId),
            'symptom_summary' => $this->symptomSummary($user, $range, $barangayId),
            'daily_volume' => $this->dailyVolume($user, $range, $barangayId),
            'demo_demographics' => $this->demographics($user, $range, $barangayId),
            'demo_conditions' => $this->conditionSummary($user, $range, $barangayId),
            'audit_log' => $this->auditLog($range),
            'forensic', 'demo_outcomes_by_group' => [[], []],
        };

        $context = [];
        if ($type === 'forensic') {
            ['columns' => $columns, 'rows' => $rows, 'context' => $context] = $this->forensic->build($range, $filters);
        }
        if ($type === 'demo_outcomes_by_group') {
            ['columns' => $columns, 'rows' => $rows, 'skipped' => $skipped] = $this->outcomesByGroup->build($user, $range, $barangayId);
            $context = ['skipped' => $skipped];
        }

        $title = self::TYPES[$type];
        $preamble = $type === 'forensic' ? $this->forensicPreamble($title, $range, $user, $context) : $this->preamble($title, $range, $barangay);
        if ($type === 'demo_outcomes_by_group') {
            $preamble[] = 'Counts are checks (sessions), not unique patients. Age range, gender and economic group are optional and self-reported. Possible conditions are catalog associations of the reported symptoms, not diagnoses, and one check can count under several.';
            if ($context['skipped'] > 0) {
                $preamble[] = "{$context['skipped']} check(s) could not be replayed through the triage engine and are not counted.";
            }
        }
        $contents = $format === 'csv'
            ? $this->csv($preamble, $columns, $rows)
            : $this->pdf->render($type, $title, array_slice($preamble, 1), $columns, $rows,
                // The summary PDFs add a daily trend line: the same suppressed
                // rows the Daily triage volume report publishes for this scope.
                in_array($type, ['tier_summary', 'symptom_summary'], true) ? $this->dailyVolume($user, $range, $barangayId)[1] : [],
                $context);

        $report = Report::create([
            'type' => $type,
            'barangay_id' => $barangayId,
            'start_date' => $range->from->toDateString(),
            'end_date' => $range->to->toDateString(),
            'format' => $format,
            'file_size_kb' => max(1, (int) ceil(strlen($contents) / 1024)),
            'generated_by_id' => $user->getKey(),
            'generated_at' => CarbonImmutable::now('UTC'),
        ]);

        Storage::disk('local')->put(self::path($report), $contents);
        // The file's fingerprint, kept beside it: shown to staff, and checked
        // again at every download so a file changed on the server is refused.
        Storage::disk('local')->put(self::path($report).'.sha256', hash('sha256', $contents));

        return $report;
    }

    /** The SHA-256 of a report file as generated, or null for files made before fingerprints. */
    public static function fingerprint(Report $report): ?string
    {
        $path = self::path($report).'.sha256';

        return Storage::disk('local')->exists($path) ? trim((string) Storage::disk('local')->get($path)) : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{actorId: int|null, category: string|null, targetTable: string|null, targetId: int|null}
     *
     * @throws DomainActionException
     */
    private function forensicFilters(array $filters): array
    {
        $clean = [
            'actorId' => isset($filters['actorId']) ? (int) $filters['actorId'] : null,
            'category' => $filters['category'] ?? null ?: null,
            'targetTable' => $filters['targetTable'] ?? null ?: null,
            'targetId' => isset($filters['targetId']) ? (int) $filters['targetId'] : null,
        ];
        $errors = [];
        if ($clean['actorId'] !== null && ! User::query()->whereKey($clean['actorId'])->exists()) {
            $errors['actorId'] = ['No such account.'];
        }
        if ($clean['category'] !== null && ! in_array($clean['category'], AuditCategory::CATEGORIES, true)) {
            $errors['category'] = ['Unknown category.'];
        }
        if ($clean['targetTable'] !== null && ! in_array($clean['targetTable'], AuditCategory::knownTables(), true)) {
            $errors['targetTable'] = ['Unknown record type.'];
        }
        if ($clean['targetId'] !== null && $clean['targetTable'] === null) {
            $errors['targetId'] = ['Choose a record type for this record number.'];
        }
        if ($errors !== []) {
            throw DomainActionException::invalid($errors);
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<string>
     */
    private function forensicPreamble(string $title, DateRange $range, User $user, array $context): array
    {
        return [
            "My Care — {$title}",
            'Scope: '.implode('; ', $context['scope']),
            "Period: {$range->from->toDateString()} to {$range->to->toDateString()} (Asia/Manila)",
            'Generated: '.CarbonImmutable::now(DateRange::timezone())->format('Y-m-d H:i').' (Asia/Manila) by '.($user->role?->name ?? 'account').' #'.$user->getKey(),
            'Evidence seal (SHA-256 chain over '.$context['entries'].' entries): '.$context['seal'],
            'Internal: names staff accounts. Contains no patient data. Passwords and tokens are never shown.',
        ];
    }

    public static function path(Report $report): string
    {
        return "reports/{$report->getKey()}.{$report->format}";
    }

    /** @return array{0: list<string>, 1: list<list<string>>} */
    private function tierSummary(User $user, DateRange $range, ?int $barangayId): array
    {
        $barangays = Barangay::query()->orderBy('name');
        BarangayScope::apply($barangays, $user, 'id');
        if ($barangayId !== null) {
            $barangays->whereKey($barangayId);
        }

        $rows = [];
        foreach ($barangays->get() as $barangay) {
            $tiers = $this->reader->tierTotals($user, $range, $barangay->id);
            $cells = SuppressionRule::partition($tiers);
            $rows[] = [
                $barangay->name,
                $cells['home']['display'],
                $cells['rhu']['display'],
                $cells['emergency']['display'],
                SuppressionRule::render(array_sum($tiers)),
            ];
        }

        return [['Barangay', 'Home management', 'RHU referral', 'Emergency referral', 'Total sessions'], $rows];
    }

    /** @return array{0: list<string>, 1: list<list<string>>} */
    private function symptomSummary(User $user, DateRange $range, ?int $barangayId): array
    {
        $totals = $this->reader->symptomTotals($user, $range, $barangayId);

        // Every code is listed, including those with no sessions, so a masked
        // "<5" does not reveal that a symptom occurred at all.
        $rows = SymptomCode::orderBy('code')->get()
            ->map(fn (SymptomCode $code): array => [
                $code->code,
                $code->display_name,
                SuppressionRule::render($totals[$code->code] ?? 0),
            ])
            ->all();

        return [['Symptom code', 'Symptom', 'Sessions'], $rows];
    }

    /** @return array{0: list<string>, 1: list<list<string>>} */
    private function dailyVolume(User $user, DateRange $range, ?int $barangayId): array
    {
        $rows = [];
        foreach ($this->reader->dailyTiers($user, $range, $barangayId) as $date => $tiers) {
            $cells = SuppressionRule::partition($tiers);
            $rows[] = [$date, $cells['home']['display'], $cells['rhu']['display'], $cells['emergency']['display'], SuppressionRule::render(array_sum($tiers))];
        }

        return [['Date', 'Home management', 'RHU referral', 'Emergency referral', 'Total sessions'], $rows];
    }

    /** @return array{0: list<string>, 1: list<list<string>>} */
    private function demographics(User $user, DateRange $range, ?int $barangayId): array
    {
        $barangays = Barangay::query()->orderBy('name');
        BarangayScope::apply($barangays, $user, 'id');
        if ($barangayId !== null) {
            $barangays->whereKey($barangayId);
        }

        $rows = [];
        foreach ($barangays->get() as $barangay) {
            // partition(), as on the dashboard: each dimension sums to the
            // barangay's session total in the tier report, so a single masked
            // category could otherwise be recovered by subtraction.
            foreach ($this->demographics->dashboard($user, $range, $barangay->id) as $column => $cells) {
                foreach ($cells as $category => $cell) {
                    $rows[] = [$barangay->name, str_replace('_', ' ', $column), $category, $cell['display']];
                }
            }
        }

        return [['Barangay', 'Dimension', 'Category', 'Sessions'], $rows];
    }

    /** @return array{0: list<string>, 1: list<list<string>>} */
    private function conditionSummary(User $user, DateRange $range, ?int $barangayId): array
    {
        $barangays = Barangay::query()->orderBy('name');
        BarangayScope::apply($barangays, $user, 'id');
        if ($barangayId !== null) {
            $barangays->whereKey($barangayId);
        }

        $rows = [];
        foreach ($barangays->get() as $barangay) {
            $counts = array_fill_keys(DemoConditionSuggestions::labels(), 0);
            $query = TriageSession::query()
                ->with('symptoms.symptomCode')
                ->where('barangay_id', $barangay->id)
                ->where('completed_at', '>=', $range->startUtc())
                ->where('completed_at', '<', $range->endExclusiveUtc());
            BarangayScope::apply($query, $user);
            $query->chunkById(500, function ($sessions) use (&$counts): void {
                foreach ($sessions as $session) {
                    foreach (DemoConditionSuggestions::forSession($session) as $label) {
                        $counts[$label]++;
                    }
                }
            });
            foreach ($counts as $label => $count) {
                $rows[] = [$barangay->name, $label, SuppressionRule::render($count)];
            }
        }

        return [['Barangay', 'Possible condition', 'Sessions'], $rows];
    }

    /**
     * "The log itself can be exported in de-identified form for external
     * review" (Figure 41). Staff email addresses are replaced by account ids
     * and roles; an attempted login address is removed from old_value.
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    private function auditLog(DateRange $range): array
    {
        $roles = User::with('role')->get()->mapWithKeys(fn (User $u): array => [$u->id => $u->role?->name ?? 'account']);

        $rows = AuditLog::query()
            ->where('created_at', '>=', $range->startUtc())
            ->where('created_at', '<', $range->endExclusiveUtc())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(function (AuditLog $entry) use ($roles): array {
                $old = $entry->old_value;
                if (is_array($old) && array_key_exists('attempted_email', $old)) {
                    $old['attempted_email'] = '[removed]';
                }

                return [
                    CarbonImmutable::parse($entry->created_at, 'UTC')->setTimezone(DateRange::timezone())->format('Y-m-d H:i:s'),
                    $entry->actor_id === null ? 'system' : ($roles[$entry->actor_id] ?? 'account').' #'.$entry->actor_id,
                    AuditCategory::of($entry),
                    $entry->action_type,
                    $entry->target_table,
                    (string) ($entry->target_id ?? ''),
                    $old === null ? '' : json_encode($old, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ];
            })
            ->all();

        return [['Recorded (Asia/Manila)', 'Actor', 'Category', 'Action', 'Table', 'Row', 'State before'], $rows];
    }

    /**
     * @param  list<string>  $preamble
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     */
    private function csv(array $preamble, array $columns, array $rows): string
    {
        $out = fopen('php://temp', 'r+');

        foreach ($preamble as $line) {
            fputcsv($out, [$line], escape: '\\');
        }
        fputcsv($out, [], escape: '\\');
        fputcsv($out, $columns, escape: '\\');
        foreach ($rows as $row) {
            fputcsv($out, $row, escape: '\\');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /** @return list<string> */
    private function preamble(string $title, DateRange $range, ?Barangay $barangay): array
    {
        return [
            "My Care — {$title}",
            'Barangay: '.($barangay?->name ?? 'All barangays in scope'),
            "Period: {$range->from->toDateString()} to {$range->to->toDateString()} (Asia/Manila)",
            'Generated: '.CarbonImmutable::now(DateRange::timezone())->format('Y-m-d H:i').' (Asia/Manila)',
            'De-identified and aggregated. Any count below '.SuppressionRule::THRESHOLD.' is shown as "'.SuppressionRule::MASK.'".',
        ];
    }
}
