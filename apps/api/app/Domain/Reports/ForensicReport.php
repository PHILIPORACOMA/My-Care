<?php

namespace App\Domain\Reports;

use App\Domain\Aggregation\DateRange;
use App\Models\AuditLog;
use App\Models\Barangay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The forensic report (panel recommendation, CAPSTONE-30 minutes: "Add a
 * forensic report"): an investigator's view of the audit trail.
 *
 * It answers who did what, to which record, when, and what the record looked
 * like before and after, for one account, one category, one table or one
 * record. It also carries the evidence an investigator needs to trust it:
 *
 *  - an evidence seal: a SHA-256 hash chain over every entry in the report,
 *    computed from the stored values. Generating the same report again gives
 *    the same seal only if none of those entries changed since;
 *  - the entry numbers skipped in the period. The app never deletes audit
 *    entries, but the database also skips a number when a save is rolled
 *    back, so a skip is a lead to check, not proof of tampering.
 *
 * "After" values come from the log itself, without a new_value column (the
 * team rejected one, data dictionary Table 19): an update stores only the
 * changed fields' previous values, so a field's value after one change is its
 * "before" value in the next change to the same record, or, when there is no
 * later change, its value in the record now.
 *
 * Super-admin only, and internal: it names staff accounts. Patient data is
 * never in the audit log. Secrets stay hidden and an attempted sign-in
 * address stays removed, as in the audit log export.
 */
final class ForensicReport
{
    public const SIGN_IN = ['login', 'logout', 'login_failed', 'login_throttled'];

    private const SECRETS = ['password_hash', 'api_token', 'remember_token'];

    private const MAX_VALUE = 120;

    /**
     * @param  array{actorId?: int|null, category?: string|null, targetTable?: string|null, targetId?: int|null}  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, context: array<string, mixed>}
     */
    public function build(DateRange $range, array $filters): array
    {
        // Time order, then entry number: the order the actions happened in.
        $entries = $this->query($range, $filters)->orderBy('created_at')->orderBy('id')->get();
        $users = User::with(['role', 'barangay'])->get()->keyBy('id');
        $later = $this->laterEntries($entries);

        $seal = hash('sha256', 'mycare-forensic-v1');
        $rows = [];
        foreach ($entries as $entry) {
            $seal = hash('sha256', $seal."\n".$this->canonical($entry));
            $rows[] = [
                (string) $entry->id,
                $this->local($entry)->format('Y-m-d H:i:s'),
                $this->actor($entry->actor_id, $users),
                AuditCategory::of($entry),
                $entry->action_type,
                $entry->target_table,
                (string) ($entry->target_id ?? ''),
                implode("\n", $this->changes($entry, $later)),
                substr($seal, 0, 12),
            ];
        }

        return [
            'columns' => ['Entry', 'Recorded (Asia/Manila)', 'Actor', 'Category', 'Action', 'Table', 'Row', 'What changed (before → after)', 'Seal'],
            'rows' => $rows,
            'context' => [
                'scope' => $this->scope($filters, $users),
                'accounts' => $this->accounts($entries, $users),
                'daily' => $this->daily($range, $entries),
                'seal' => $seal,
                'entries' => count($rows),
                ...$this->skipped($range),
                'changes' => $entries->whereIn('action_type', ['created', 'updated', 'deleted'])->count(),
                'deletions' => $entries->where('action_type', 'deleted')->count(),
                'failedSignIns' => $entries->whereIn('action_type', ['login_failed', 'login_throttled'])->count(),
            ],
        ];
    }

    /** @param array{actorId?: int|null, category?: string|null, targetTable?: string|null, targetId?: int|null} $filters */
    private function query(DateRange $range, array $filters)
    {
        $query = AuditLog::query()
            ->where('created_at', '>=', $range->startUtc())
            ->where('created_at', '<', $range->endExclusiveUtc());

        if (($filters['actorId'] ?? null) !== null) {
            $query->where('actor_id', $filters['actorId']);
        }
        if (($filters['category'] ?? null) === 'sign-in') {
            $query->whereIn('action_type', self::SIGN_IN);
        } elseif (($filters['category'] ?? null) !== null) {
            $query->whereIn('target_table', AuditCategory::tables($filters['category']))->whereNotIn('action_type', self::SIGN_IN);
        }
        if (($filters['targetTable'] ?? null) !== null) {
            $query->where('target_table', $filters['targetTable']);
        }
        if (($filters['targetId'] ?? null) !== null) {
            $query->where('target_id', $filters['targetId']);
        }

        return $query;
    }

    /**
     * Every entry after the first one in the report, on the records the
     * report touches, whatever the period or filters: the next change to a
     * record may fall outside them.
     *
     * @param  iterable<AuditLog>  $entries
     * @return array<string, list<AuditLog>> keyed "table#id"
     */
    private function laterEntries(iterable $entries): array
    {
        $targets = [];
        foreach ($entries as $entry) {
            if ($entry->action_type === 'updated' && $entry->target_id !== null) {
                $targets[$entry->target_table][$entry->target_id] = true;
            }
        }
        $later = [];
        foreach ($targets as $table => $ids) {
            AuditLog::query()
                ->where('target_table', $table)
                ->whereIn('target_id', array_keys($ids))
                ->whereIn('action_type', ['updated', 'deleted'])
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->each(function (AuditLog $e) use (&$later): void {
                    $later[$e->target_table.'#'.$e->target_id][] = $e;
                });
        }

        return $later;
    }

    /**
     * @param  array<string, list<AuditLog>>  $later
     * @return list<string>
     */
    private function changes(AuditLog $entry, array $later): array
    {
        $old = is_array($entry->old_value) ? $entry->old_value : [];

        return match ($entry->action_type) {
            'created' => ['Record created'],
            'login' => ['Signed in'],
            'logout' => ['Signed out'],
            'login_failed' => ['Failed sign-in (the address typed is not kept)'],
            'login_throttled' => ['Sign-in blocked after repeated failures'],
            'deleted' => ['Record deleted. Last state: '.implode(', ', array_map(
                fn (string $k): string => $k.' = '.$this->show($k, $old[$k]),
                array_keys($old),
            ))],
            'updated' => $old === [] ? ['Updated (no field values kept)'] : array_map(
                fn (string $k): string => in_array($k, self::SECRETS, true)
                    ? $k.': changed (values are never shown)'
                    : $k.': '.$this->show($k, $old[$k]).' → '.$this->after($entry, $k, $later),
                array_keys($old),
            ),
            default => $old === [] ? [str_replace('_', ' ', ucfirst($entry->action_type))] : array_map(
                fn (string $k): string => $k.': '.$this->show($k, $old[$k]),
                array_keys($old),
            ),
        };
    }

    /** @param array<string, list<AuditLog>> $later */
    private function after(AuditLog $entry, string $key, array $later): string
    {
        foreach ($later[$entry->target_table.'#'.$entry->target_id] ?? [] as $next) {
            if ($this->position($next) > $this->position($entry) && is_array($next->old_value) && array_key_exists($key, $next->old_value)) {
                return $this->show($key, $next->old_value[$key]).' (until entry '.$next->id.')';
            }
        }
        $record = $this->record($entry->target_table, $entry->target_id);
        if ($record === null) {
            return '(record no longer exists)';
        }

        return array_key_exists($key, $record) ? $this->show($key, $record[$key]).' (current)' : '(not stored now)';
    }

    /** @var array<string, array<string, mixed>|null> */
    private array $records = [];

    /** @return array<string, mixed>|null The record's current values, cast as the audit log stores them. */
    private function record(string $table, ?int $id): ?array
    {
        if ($id === null || ! in_array($table, AuditCategory::knownTables(), true)) {
            return null;
        }
        $key = $table.'#'.$id;
        if (! array_key_exists($key, $this->records)) {
            $class = $this->models()[$table] ?? null;
            $this->records[$key] = $class === null ? null : $class::query()->find($id)?->getOriginal();
        }

        return $this->records[$key];
    }

    /** @var array<string, class-string<Model>>|null */
    private ?array $models = null;

    /** @return array<string, class-string<Model>> table => model class */
    private function models(): array
    {
        if ($this->models === null) {
            $this->models = [];
            foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
                $class = 'App\\Models\\'.basename($file, '.php');
                if (class_exists($class) && is_subclass_of($class, Model::class)) {
                    $this->models[(new $class)->getTable()] = $class;
                }
            }
        }

        return $this->models;
    }

    private function show(string $key, mixed $value): string
    {
        if (in_array($key, self::SECRETS, true)) {
            return '[secret]';
        }
        if ($key === 'attempted_email') {
            return '[removed]';
        }
        $text = match (true) {
            $value === null => '(empty)',
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => CarbonImmutable::instance($value)->toIso8601String(),
            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };

        return mb_strlen($text) > self::MAX_VALUE ? mb_substr($text, 0, self::MAX_VALUE - 1).'…' : $text;
    }

    /** Sorts by time, then entry number. */
    private function position(AuditLog $entry): string
    {
        return $entry->getRawOriginal('created_at').'#'.sprintf('%012d', $entry->id);
    }

    /** The stored values the seal covers, exactly as the database holds them. */
    private function canonical(AuditLog $entry): string
    {
        return (string) json_encode([
            $entry->id,
            (string) $entry->getRawOriginal('created_at'),
            $entry->actor_id,
            $entry->actor_label,
            $entry->action_type,
            $entry->target_table,
            $entry->target_id,
            $entry->getRawOriginal('old_value'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function local(AuditLog $entry): CarbonImmutable
    {
        return CarbonImmutable::parse($entry->getRawOriginal('created_at'), 'UTC')->setTimezone(DateRange::timezone());
    }

    /** @param \Illuminate\Support\Collection<int, User> $users */
    private function actor(?int $id, $users): string
    {
        if ($id === null) {
            return 'system';
        }

        return ($users->get($id)?->role?->name ?? 'account').' #'.$id;
    }

    /**
     * @param  array{actorId?: int|null, category?: string|null, targetTable?: string|null, targetId?: int|null}  $filters
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return list<string>
     */
    private function scope(array $filters, $users): array
    {
        $scope = [];
        if (($filters['actorId'] ?? null) !== null) {
            $scope[] = 'Account: '.$this->actor($filters['actorId'], $users).' ('.($users->get($filters['actorId'])?->email ?? 'unknown').')';
        }
        if (($filters['category'] ?? null) !== null) {
            $scope[] = 'Category: '.$filters['category'];
        }
        if (($filters['targetTable'] ?? null) !== null) {
            $scope[] = 'Record: '.$filters['targetTable'].(($filters['targetId'] ?? null) !== null ? ' #'.$filters['targetId'] : ' (every row)');
        }

        return $scope === [] ? ['Every account, category and record'] : $scope;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, AuditLog>  $entries
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return list<list<string>> [account, email, barangay, entries, first, last]
     */
    private function accounts($entries, $users): array
    {
        return $entries->groupBy(fn (AuditLog $e): string => (string) ($e->actor_id ?? 'system'))
            ->map(function ($group, string $id) use ($users): array {
                $user = $id === 'system' ? null : $users->get((int) $id);

                return [
                    $this->actor($id === 'system' ? null : (int) $id, $users),
                    $id === 'system' ? 'Automatic (no account)' : ($user?->email ?? 'account removed'),
                    $id === 'system' ? '—' : ($user?->barangay?->name ?? 'All barangays'),
                    (string) $group->count(),
                    $this->local($group->first())->format('Y-m-d H:i'),
                    $this->local($group->last())->format('Y-m-d H:i'),
                ];
            })
            ->sortByDesc(fn (array $r): int => (int) $r[3])
            ->values()
            ->all();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, AuditLog>  $entries
     * @return list<list<string>> [date, record changes, sign-ins, failed sign-ins, total]
     */
    private function daily(DateRange $range, $entries): array
    {
        $counts = array_fill_keys($range->dates(), [0, 0, 0]);
        foreach ($entries as $entry) {
            $date = $this->local($entry)->toDateString();
            if (! isset($counts[$date])) {
                continue;
            }
            $i = match ($entry->action_type) {
                'login', 'logout' => 1,
                'login_failed', 'login_throttled' => 2,
                default => 0,
            };
            $counts[$date][$i]++;
        }

        return array_map(
            fn (string $date, array $c): array => [$date, (string) $c[0], (string) $c[1], (string) $c[2], (string) array_sum($c)],
            array_keys($counts),
            $counts,
        );
    }

    /**
     * Entry numbers missing between the first and last entry of the period,
     * across the whole log (not only the filtered entries).
     *
     * @return array{skipped: list<string>, skippedCount: int} ranges such as "63–64", and how many numbers
     */
    private function skipped(DateRange $range): array
    {
        $ids = AuditLog::query()
            ->where('created_at', '>=', $range->startUtc())
            ->where('created_at', '<', $range->endExclusiveUtc())
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $ranges = [];
        $count = 0;
        for ($i = 1; $i < count($ids); $i++) {
            if ($ids[$i] > $ids[$i - 1] + 1) {
                $from = $ids[$i - 1] + 1;
                $to = $ids[$i] - 1;
                $ranges[] = $from === $to ? (string) $from : $from.'–'.$to;
                $count += $to - $from + 1;
            }
        }

        return ['skipped' => $ranges, 'skippedCount' => $count];
    }
}
