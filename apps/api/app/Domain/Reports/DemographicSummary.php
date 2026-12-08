<?php

namespace App\Domain\Reports;

use App\Domain\Aggregation\DateRange;
use App\Domain\Aggregation\SuppressionRule;
use App\Domain\Auth\BarangayScope;
use App\Models\TriageSession;
use App\Models\User;

/** Session counts by optional profile category; never unique-patient counts. */
final class DemographicSummary
{
    public const CATEGORIES = [
        'age_band' => ['18-29', '30-44', '45-59', '60+'],
        'gender' => ['female', 'male', 'self_described'],
        'economic_group' => ['low', 'middle', 'high'],
    ];

    /** @return array<string, array<string, int>> */
    public function counts(User $user, DateRange $range, ?int $barangayId): array
    {
        $result = [];
        foreach (self::CATEGORIES as $column => $categories) {
            $query = TriageSession::query()
                ->where('completed_at', '>=', $range->startUtc())
                ->where('completed_at', '<', $range->endExclusiveUtc());
            BarangayScope::apply($query, $user);
            if ($barangayId !== null) {
                $query->where('barangay_id', $barangayId);
            }
            $found = $query->selectRaw("{$column} AS category, COUNT(*) AS total")
                ->groupBy($column)->pluck('total', 'category');
            foreach ([...$categories, 'Not stated'] as $category) {
                $result[$column][$category] = (int) ($found[$category === 'Not stated' ? '' : $category] ?? 0);
            }
        }

        return $result;
    }

    /** @return array<string, array<string, array{display: string, suppressed: bool, value: int|null}>> */
    public function dashboard(User $user, DateRange $range, ?int $barangayId): array
    {
        return array_map(SuppressionRule::partition(...), $this->counts($user, $range, $barangayId));
    }
}
