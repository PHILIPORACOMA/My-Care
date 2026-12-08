<?php

namespace App\Domain\Reports;

use App\Domain\Aggregation\DateRange;
use App\Domain\Auth\BarangayScope;
use App\Models\TriageSession;
use App\Models\User;

final class DemoCaseReader
{
    /** @return list<array<string, mixed>> */
    public function read(User $user, DateRange $range, ?int $barangayId = null): array
    {
        $query = TriageSession::query()
            ->with(['barangay', 'symptoms.symptomCode'])
            ->where('completed_at', '>=', $range->startUtc())
            ->where('completed_at', '<', $range->endExclusiveUtc());
        BarangayScope::apply($query, $user);
        if ($barangayId !== null) {
            $query->where('barangay_id', $barangayId);
        }

        return $query->orderByDesc('completed_at')->orderByDesc('id')->limit(100)->get()
            ->map(fn (TriageSession $session): array => [
                'patientNumber' => $session->patient_number,
                'sessionId' => $session->id,
                'barangay' => $session->barangay?->name,
                'completedAt' => $session->completed_at?->toIso8601String(),
                'ageBand' => $session->age_band,
                'gender' => $session->gender,
                'economicGroup' => $session->economic_group,
                'possibleConditions' => DemoConditionSuggestions::forSession($session),
            ])->all();
    }
}
