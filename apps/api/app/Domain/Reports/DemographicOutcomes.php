<?php

namespace App\Domain\Reports;

use App\Domain\Aggregation\DateRange;
use App\Domain\Aggregation\SuppressionRule;
use App\Domain\Auth\BarangayScope;
use App\Domain\Triage\EngineReplayer;
use App\Models\TriageSession;
use App\Models\User;

/**
 * Triage outcomes by demographic group (panel recommendation: a demographic
 * report "by diagnostics").
 *
 * For each optional profile field — age range, gender, economic group — and
 * each of its groups, the report counts checks (sessions, never unique
 * patients) by the tier they resolved to, and names the possible conditions
 * most often suggested for that group.
 *
 * Tiers are not stored on a session. As in the aggregation run, each session is
 * replayed through the triage engine to recover the tier the patient saw
 * (ADR-0007); a session that cannot be replayed is left out and counted in the
 * report's notes, never guessed.
 *
 * Privacy: each group's row is a whole (home + RHU + emergency = total) and
 * each column sums, across a dimension's groups, to a total other reports
 * publish. So a single masked cell in any row or column could be recovered by
 * subtraction. protect() applies the usual "<5" rule and then keeps masking
 * the smallest visible cell of any row or column left with exactly one masked
 * cell, until none is. Possible conditions are listed only where a condition
 * reached 5 sessions in the group. Comparing this report with a different
 * breakdown of the same sessions can still narrow a range — the accepted,
 * documented limit of ADR-0007.
 */
final class DemographicOutcomes
{
    public const DIMENSIONS = [
        'age_band' => 'Age range',
        'gender' => 'Gender',
        'economic_group' => 'Economic group',
    ];

    public const NOT_STATED = 'Not stated';

    private const TIERS = ['home', 'rhu', 'emergency'];

    /** Possible conditions named per group. */
    private const TOP_CONDITIONS = 3;

    public function __construct(private readonly EngineReplayer $replayer)
    {
    }

    /**
     * @return array{columns: list<string>, rows: list<list<string>>, skipped: int}
     *               rows: [dimension, group, home, rhu, emergency, total, possible conditions]
     */
    public function build(User $user, DateRange $range, ?int $barangayId): array
    {
        $counts = [];
        $conditions = [];
        foreach (DemographicSummary::CATEGORIES as $column => $categories) {
            foreach ([...$categories, self::NOT_STATED] as $category) {
                $counts[$column][$category] = array_fill_keys(self::TIERS, 0);
                $conditions[$column][$category] = [];
            }
        }
        $skipped = 0;

        $query = TriageSession::query()
            ->with(['symptoms.symptomCode', 'clarificationAnswers.question', 'rulesetVersion', 'matchedRule'])
            ->where('completed_at', '>=', $range->startUtc())
            ->where('completed_at', '<', $range->endExclusiveUtc());
        BarangayScope::apply($query, $user);
        if ($barangayId !== null) {
            $query->where('barangay_id', $barangayId);
        }

        $query->chunkById((int) config('mycare.replay.chunk_size'), function ($chunk) use (&$counts, &$conditions, &$skipped): void {
            $outcomes = $this->replayer->replay($chunk);
            foreach ($chunk as $session) {
                $outcome = $outcomes[$session->getKey()] ?? null;
                if ($outcome === null || $outcome->failed() || ! in_array($outcome->tier, self::TIERS, true)) {
                    $skipped++;

                    continue;
                }
                $labels = DemoConditionSuggestions::forSession($session);
                foreach (DemographicSummary::CATEGORIES as $column => $categories) {
                    $value = (string) ($session->{$column} ?? '');
                    // An unrecognised value counts as not stated, so every
                    // dimension still adds up to the same total.
                    $category = in_array($value, $categories, true) ? $value : self::NOT_STATED;
                    $counts[$column][$category][$outcome->tier]++;
                    foreach ($labels as $label) {
                        $conditions[$column][$category][$label] = ($conditions[$column][$category][$label] ?? 0) + 1;
                    }
                }
            }
        });

        $rows = [];
        foreach ($counts as $column => $groups) {
            $cells = self::protect($groups);
            foreach ($groups as $category => $tiers) {
                $rows[] = [
                    self::DIMENSIONS[$column],
                    self::groupLabel($category),
                    ...$cells[$category],
                    self::topConditions($conditions[$column][$category]),
                ];
            }
        }

        return [
            'columns' => ['Dimension', 'Group', 'Home management', 'RHU referral', 'Emergency referral', 'Total sessions', 'Most common possible conditions (5 or more sessions)'],
            'rows' => $rows,
            'skipped' => $skipped,
        ];
    }

    /**
     * Suppress a group × tier table whose rows and columns both have published
     * totals.
     *
     * @param  array<string, array<string, int>>  $groups  group => [home, rhu, emergency]
     * @return array<string, list<string>> group => [home, rhu, emergency, total] as displayed
     */
    public static function protect(array $groups): array
    {
        $keys = [...self::TIERS, 'total'];
        $value = [];
        $masked = [];
        foreach ($groups as $group => $tiers) {
            foreach (self::TIERS as $tier) {
                $value[$group][$tier] = $tiers[$tier];
            }
            $value[$group]['total'] = array_sum($tiers);
            foreach ($keys as $key) {
                $masked[$group][$key] = SuppressionRule::isSuppressed($value[$group][$key]);
            }
        }

        // Every line that sums to a figure a reader can see: each group's row
        // (three tiers and its total) and each column across the groups.
        $lines = [];
        foreach (array_keys($groups) as $group) {
            $lines[] = array_map(fn (string $key): array => [$group, $key], $keys);
        }
        foreach ($keys as $key) {
            $lines[] = array_map(fn ($group): array => [$group, $key], array_keys($groups));
        }

        do {
            $changed = false;
            foreach ($lines as $line) {
                $hidden = array_filter($line, fn (array $c): bool => $masked[$c[0]][$c[1]]);
                if (count($hidden) !== 1) {
                    continue;
                }
                $open = array_values(array_filter($line, fn (array $c): bool => ! $masked[$c[0]][$c[1]]));
                if ($open === []) {
                    continue;
                }
                usort($open, fn (array $a, array $b): int => $value[$a[0]][$a[1]] <=> $value[$b[0]][$b[1]]);
                $masked[$open[0][0]][$open[0][1]] = true;
                $changed = true;
            }
        } while ($changed);

        $cells = [];
        foreach (array_keys($groups) as $group) {
            $cells[$group] = array_map(
                fn (string $key): string => $masked[$group][$key] ? SuppressionRule::MASK : (string) $value[$group][$key],
                $keys,
            );
        }

        return $cells;
    }

    /** @param array<string, int> $labels */
    private static function topConditions(array $labels): string
    {
        $shown = array_filter($labels, fn (int $count): bool => ! SuppressionRule::isSuppressed($count));
        if ($shown === []) {
            return 'None reached 5';
        }
        // Most sessions first; ties alphabetically, so the order is stable.
        uksort($shown, fn (string $a, string $b): int => [$shown[$b], $a] <=> [$shown[$a], $b]);

        return implode('; ', array_map(
            fn (string $label): string => "{$label} ({$shown[$label]})",
            array_slice(array_keys($shown), 0, self::TOP_CONDITIONS),
        ));
    }

    private static function groupLabel(string $category): string
    {
        return [
            'female' => 'Female',
            'male' => 'Male',
            'self_described' => 'Self-described',
            'low' => 'Low',
            'middle' => 'Middle',
            'high' => 'High',
        ][$category] ?? $category;
    }
}
