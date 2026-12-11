<?php

namespace App\Domain\Reports;

use App\Domain\Aggregation\SuppressionRule;
use Dompdf\Dompdf;

/**
 * The graphical PDF version of a Data & Reports export (panel recommendation:
 * "make sure it is graphical that is different with the csv report").
 *
 * The CSV stays the complete table. The PDF is a visual summary: a header,
 * a few "at a glance" facts and charts chosen for each report type, then a
 * pointer to the CSV for the full figures. Only the audit log keeps a table,
 * because its entries are the record itself.
 *
 * Privacy: every chart is drawn from the rows the CSV writes, after
 * SuppressionRule has rendered them. A masked "<5" is drawn as a short grey
 * stub, never to scale, and no new total, share or difference is computed
 * across masked cells, so the PDF can reveal nothing the CSV does not.
 */
final class ReportPdf
{
    private const TEAL = '#0d7c6c';

    private const MASK_COLOR = '#cbd2d9';

    private const TIER_COLORS = ['home' => '#1f8a4c', 'rhu' => '#e8730c', 'emergency' => '#c62828'];

    private const TIER_LABELS = ['home' => 'Home management', 'rhu' => 'RHU referral', 'emergency' => 'Emergency referral'];

    /** Symptoms and conditions shown per chart; the CSV lists every one. */
    private const TOP = 15;

    private const TOP_PER_BARANGAY = 10;

    /**
     * @param  list<string>  $meta  Preamble lines after the title.
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @param  list<list<string>>  $trend  Daily rows [date, home, rhu, emergency, total], already suppressed, for the trend line on summary reports.
     * @param  array<string, mixed>  $context  Forensic report only: ForensicReport::build()['context'].
     */
    public function render(string $type, string $title, array $meta, array $columns, array $rows, array $trend = [], array $context = []): string
    {
        $dompdf = new Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml($this->html($type, $title, $meta, $columns, $rows, $trend, $context), 'UTF-8');
        $dompdf->setPaper('A4', in_array($type, ['audit_log', 'forensic'], true) ? 'landscape' : 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $label = $type === 'forensic' ? 'Internal · Seal '.substr((string) ($context['seal'] ?? ''), 0, 16) : 'De-identified';
        $canvas->page_text(36, $canvas->get_height() - 28, "My Care · {$title} · {$label} · Page {PAGE_NUM} of {PAGE_COUNT}", $font, 7, [0.45, 0.5, 0.55]);

        return (string) $dompdf->output();
    }

    /**
     * @param  list<string>  $meta
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @param  list<list<string>>  $trend
     * @param  array<string, mixed>  $context
     */
    public function html(string $type, string $title, array $meta, array $columns, array $rows, array $trend = [], array $context = []): string
    {
        $body = match ($type) {
            'tier_summary' => $this->tierSummary($rows, $trend),
            'symptom_summary' => $this->symptomSummary($rows, $trend),
            'daily_volume' => $this->dailyVolume($rows),
            'demo_demographics' => $this->demographics($rows),
            'demo_conditions' => $this->conditions($rows),
            'demo_outcomes_by_group' => $this->outcomesByGroup($rows, (int) ($context['skipped'] ?? 0)),
            'audit_log' => $this->auditLog($columns, $rows),
            'forensic' => $this->forensic($rows, $context),
            default => $this->empty('This report type has no chart.'),
        };

        $html = '<html><head><meta charset="utf-8"><style>'.self::CSS.'</style></head><body>';
        $html .= '<table class="band"><tr><td><div class="brand">MY CARE · DATA &amp; REPORTS</div><div class="title">'.$this->e($title).'</div></td></tr></table>';
        $html .= '<div class="meta">';
        foreach ($meta as $line) {
            $html .= '<div>'.$this->e($line).'</div>';
        }
        $html .= '</div>'.$body;
        if (! in_array($type, ['audit_log', 'forensic'], true)) {
            $html .= '<p class="foot">Full figures: download the CSV version of this report. Charts show counts only where they are 5 or more; grey stubs mark counts below 5, which are never drawn to scale.</p>';
        }

        return $html.'</body></html>';
    }

    /**
     * @param  list<list<string>>  $rows [barangay, home, rhu, emergency, total]
     * @param  list<list<string>>  $trend
     */
    private function tierSummary(array $rows, array $trend = []): string
    {
        $shown = array_values(array_filter($rows, fn (array $r): bool => $this->visible($r[4])));
        $hidden = array_map(fn (array $r): string => $r[0], array_filter($rows, fn (array $r): bool => ! $this->visible($r[4])));

        $facts = ['Barangays with 5 or more sessions: '.count($shown).' of '.count($rows).'.'];
        if ($top = $this->maxBy($shown, 4)) {
            $facts[] = "Most sessions: {$top[0]} ({$top[4]}).";
        }
        foreach (['RHU referrals' => 2, 'emergency referrals' => 3] as $label => $i) {
            if ($top = $this->maxBy($shown, $i)) {
                $facts[] = "Most {$label}: {$top[0]} ({$top[$i]}).";
            }
        }

        $html = $this->facts($facts).$this->trend($trend, 'Sessions per day in this period').'<h2>Triage outcomes per barangay</h2>'.$this->legend();
        if ($shown === []) {
            return $html.$this->empty('Every barangay had fewer than 5 sessions in this period, so nothing can be charted without revealing small numbers. Try a longer period.');
        }

        $max = $this->maxValue($shown, [1, 2, 3]);
        $html .= '<table class="bars">';
        foreach ($shown as $row) {
            $html .= '<tr class="group"><td class="lbl" rowspan="3"><b>'.$this->e($row[0]).'</b><br><span class="sub">'.$this->e($row[4]).' sessions</span></td>';
            foreach (['home' => 1, 'rhu' => 2, 'emergency' => 3] as $tier => $i) {
                $html .= ($tier === 'home' ? '' : '<tr>').$this->barCells($row[$i], $max, self::TIER_COLORS[$tier]).'</tr>';
            }
        }
        $html .= '</table>';

        return $html.$this->hiddenNote($hidden, 'Fewer than 5 sessions in total (not charted)');
    }

    /**
     * @param  list<list<string>>  $rows [code, name, sessions]
     * @param  list<list<string>>  $trend
     */
    private function symptomSummary(array $rows, array $trend = []): string
    {
        $shown = array_values(array_filter($rows, fn (array $r): bool => $this->visible($r[2])));
        usort($shown, fn (array $a, array $b): int => (int) $b[2] <=> (int) $a[2] ?: strcmp($a[1], $b[1]));
        $top = array_slice($shown, 0, self::TOP);

        $facts = [count($shown).' of '.count($rows).' symptom codes had 5 or more sessions.'];
        if ($top !== []) {
            $facts[] = "Most reported: {$top[0][1]} ({$top[0][2]} sessions).";
        }

        $html = $this->facts($facts).$this->trend($trend, 'Sessions per day in this period').'<h2>Most reported symptoms'.(count($shown) > self::TOP ? ' (top '.self::TOP.')' : '').'</h2>';
        if ($top === []) {
            return $html.$this->empty('No symptom reached 5 sessions in this period. Try a longer period or all barangays.');
        }
        $max = $this->maxValue($top, [2]);
        $html .= '<table class="bars">';
        foreach ($top as $row) {
            $html .= '<tr><td class="lbl">'.$this->e($row[1]).'</td>'.$this->barCells($row[2], $max, self::TEAL).'</tr>';
        }

        return $html.'</table><p class="note">One check can report several symptoms, so these counts overlap.</p>';
    }

    /** @param list<list<string>> $rows [date, home, rhu, emergency, total] */
    private function dailyVolume(array $rows): string
    {
        $shown = array_values(array_filter($rows, fn (array $r): bool => $this->visible($r[4])));
        $facts = ['Days with 5 or more sessions: '.count($shown).' of '.count($rows).'.'];
        if ($top = $this->maxBy($shown, 4)) {
            $facts[] = "Busiest day: {$top[0]} ({$top[4]} sessions).";
        }

        return $this->facts($facts).$this->trend($rows, 'Sessions per day');
    }

    /**
     * A line graph of daily sessions, total and per tier, from suppressed rows.
     *
     * @param  list<list<string>>  $rows [date, home, rhu, emergency, total]
     */
    private function trend(array $rows, string $heading): string
    {
        if ($rows === []) {
            return '';
        }
        $html = '<div class="keep"><h2>'.$this->e($heading).'</h2>';
        if (! $this->anyVisible(array_column($rows, 4))) {
            return $html.$this->empty('No day reached 5 sessions in this period, so nothing can be charted without revealing small numbers.').'</div>';
        }

        $series = ['Total' => [4, '#102a43'], ...array_combine(
            array_values(self::TIER_LABELS),
            [[1, self::TIER_COLORS['home']], [2, self::TIER_COLORS['rhu']], [3, self::TIER_COLORS['emergency']]],
        )];
        $html .= '<div class="legend">';
        foreach ($series as $label => [, $color]) {
            $html .= '<span class="key" style="background:'.$color.'"></span> '.$this->e($label).' &nbsp; ';
        }
        $html .= '<span class="key" style="background:'.self::MASK_COLOR.'"></span> Below 5 (not plotted)</div>';

        $html .= '<img class="chart" src="data:image/svg+xml;base64,'.base64_encode($this->lineChart($rows, $series)).'">';

        return $html.'<p class="note">Each line joins days with 5 or more sessions. A gap means that day was below 5 for that line, so it is left out rather than drawn at a guessed height. Grey marks on the axis are days whose total was below 5.</p></div>';
    }

    /**
     * An SVG line chart of visible values only. A masked point breaks its line.
     *
     * @param  list<list<string>>  $rows
     * @param  array<string, array{0: int, 1: string}>  $series  label => [column, colour]
     */
    private function lineChart(array $rows, array $series): string
    {
        [$w, $h, $left, $right, $top, $bottom] = [760, 270, 34, 10, 10, 26];
        $plotW = $w - $left - $right;
        $plotH = $h - $top - $bottom;
        $n = count($rows);
        $max = $this->maxValue($rows, array_column(array_values($series), 0));
        $step = $this->niceStep($max);
        $yMax = (int) (ceil($max / $step) * $step);
        $x = fn (int $i): float => $left + ($n === 1 ? $plotW / 2 : $plotW * $i / ($n - 1));
        $y = fn (int $v): float => $top + $plotH * (1 - $v / $yMax);
        $f = fn (float $v): string => number_format($v, 1, '.', '');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">';
        for ($v = 0; $v <= $yMax; $v += $step) {
            $svg .= '<line x1="'.$left.'" y1="'.$f($y($v)).'" x2="'.($w - $right).'" y2="'.$f($y($v)).'" stroke="'.($v === 0 ? '#9aa5b1' : '#e4e7eb').'" stroke-width="1"/>';
            $svg .= '<text x="'.($left - 5).'" y="'.$f($y($v) + 3.5).'" font-family="DejaVu Sans" font-size="10" fill="#7b8794" text-anchor="end">'.$v.'</text>';
        }
        $labelEvery = max(1, (int) ceil($n / 10));
        foreach ($rows as $i => $row) {
            if ($i % $labelEvery === 0) {
                $svg .= '<text x="'.$f($x($i)).'" y="'.($h - 8).'" font-family="DejaVu Sans" font-size="10" fill="#7b8794" text-anchor="middle">'.$this->e(substr($row[0], 5)).'</text>';
            }
            if (! $this->visible($row[4])) {
                $svg .= '<rect x="'.$f($x($i) - 3).'" y="'.$f($y(0) - 2).'" width="6" height="4" fill="'.self::MASK_COLOR.'"/>';
            }
        }
        // Total last, so it is drawn on top.
        foreach (array_reverse($series, true) as [$column, $color]) {
            $width = $column === 4 ? 2.6 : 1.8;
            $segment = [];
            foreach ([...$rows, null] as $i => $row) {
                if ($row !== null && $this->visible($row[$column])) {
                    $segment[] = [$x($i), $y((int) $row[$column])];

                    continue;
                }
                if (count($segment) > 1) {
                    $svg .= '<polyline fill="none" stroke="'.$color.'" stroke-width="'.$width.'" stroke-linejoin="round" points="'
                        .implode(' ', array_map(fn (array $p): string => $f($p[0]).','.$f($p[1]), $segment)).'"/>';
                }
                foreach ($segment as [$px, $py]) {
                    $svg .= '<circle cx="'.$f($px).'" cy="'.$f($py).'" r="'.($column === 4 ? 2.6 : 2).'" fill="'.$color.'"/>';
                }
                $segment = [];
            }
        }

        return $svg.'</svg>';
    }

    /** A round axis step (1, 2 or 5 times a power of ten) giving at most 5 gridlines. */
    private function niceStep(int $max): int
    {
        $raw = max(1, $max / 5);
        $magnitude = 10 ** (int) floor(log10($raw));
        foreach ([1, 2, 5, 10] as $m) {
            if ($m * $magnitude >= $raw) {
                return (int) max(1, $m * $magnitude);
            }
        }

        return (int) (10 * $magnitude);
    }

    /** @param list<list<string>> $rows [barangay, dimension, category, sessions] */
    private function demographics(array $rows): string
    {
        $byBarangay = [];
        foreach ($rows as [$barangay, $dimension, $category, $display]) {
            $byBarangay[$barangay][$dimension][$category] = $display;
        }
        $shown = array_filter($byBarangay, fn (array $dims): bool => $this->anyVisible(array_merge(...array_values($dims))));
        $hidden = array_keys(array_diff_key($byBarangay, $shown));

        $facts = ['Barangays with a demographic group of 5 or more sessions: '.count($shown).' of '.count($byBarangay).'.',
            'Counts are checks (sessions), not unique patients. Age, gender and economic group are optional and self-reported.'];
        $html = $this->facts($facts);
        if ($shown === []) {
            return $html.$this->empty('Every demographic group had fewer than 5 sessions in this period. Try a longer period.');
        }

        foreach ($shown as $barangay => $dims) {
            $html .= '<div class="keep"><h2>'.$this->e($barangay).'</h2><table class="panels"><tr>';
            foreach ($dims as $dimension => $categories) {
                $max = max([1, ...array_map(fn (string $d): int => $this->visible($d) ? (int) $d : 0, $categories)]);
                $html .= '<td class="panel"><div class="ptitle">'.$this->e($this->dimensionLabel($dimension)).'</div><table class="bars">';
                foreach ($categories as $category => $display) {
                    $html .= '<tr><td class="lbl small">'.$this->e($this->categoryLabel($category)).'</td>'.$this->barCells($display, $max, self::TEAL).'</tr>';
                }
                $html .= '</table></td>';
            }
            $html .= '</tr></table></div>';
        }

        return $html.$this->hiddenNote($hidden, 'Every group below 5 sessions (not charted)');
    }

    /** @param list<list<string>> $rows [barangay, condition, sessions] */
    private function conditions(array $rows): string
    {
        $byBarangay = [];
        foreach ($rows as [$barangay, $label, $display]) {
            $byBarangay[$barangay][$label] = $display;
        }
        $shown = array_filter($byBarangay, fn (array $labels): bool => $this->anyVisible($labels));
        $hidden = array_keys(array_diff_key($byBarangay, $shown));

        $html = $this->facts([
            'Barangays with a possible condition of 5 or more sessions: '.count($shown).' of '.count($byBarangay).'.',
            'These are catalog associations of the reported symptoms, not diagnoses.',
        ]);
        if ($shown === []) {
            return $html.$this->empty('No possible condition reached 5 sessions in any barangay in this period.');
        }

        foreach ($shown as $barangay => $labels) {
            $visible = array_filter($labels, fn (string $d): bool => $this->visible($d));
            arsort($visible, SORT_NUMERIC);
            $top = array_slice($visible, 0, self::TOP_PER_BARANGAY, true);
            $max = max(array_map('intval', $top));
            $html .= '<div class="keep"><h2>'.$this->e($barangay).'</h2><table class="bars">';
            foreach ($top as $label => $display) {
                $html .= '<tr><td class="lbl">'.$this->e($label).'</td>'.$this->barCells($display, $max, self::TEAL).'</tr>';
            }
            $html .= '</table></div>';
        }

        return $html.'<p class="note">One check can count under several conditions, because each symptom links to several possible conditions.</p>'
            .$this->hiddenNote($hidden, 'No condition reached 5 sessions (not charted)');
    }

    /**
     * Triage outcomes by demographic group: one grouped bar chart per
     * dimension, drawn from the suppressed rows the CSV writes.
     *
     * @param  list<list<string>>  $rows [dimension, group, home, rhu, emergency, total, conditions]
     */
    private function outcomesByGroup(array $rows, int $skipped): string
    {
        $byDimension = [];
        foreach ($rows as $row) {
            $byDimension[$row[0]][] = $row;
        }
        $shown = array_values(array_filter($rows, fn (array $r): bool => $this->visible($r[5])));

        $facts = ['Groups with 5 or more checks: '.count($shown).' of '.count($rows).' (across age range, gender and economic group).'];
        foreach (['RHU referrals' => 3, 'emergency referrals' => 4] as $label => $i) {
            if ($top = $this->maxBy($shown, $i)) {
                $facts[] = "Most {$label}: {$top[1]} ({$top[0]}), {$top[$i]}.";
            }
        }
        $facts[] = 'Each check appears once in every dimension, so each dimension adds up to the same total. Counts are checks, not unique patients.';
        if ($skipped > 0) {
            $facts[] = "{$skipped} check(s) could not be replayed through the triage engine and are not counted.";
        }

        $html = $this->facts($facts).$this->legend();
        if ($shown === []) {
            return $html.$this->empty('Every demographic group had fewer than 5 checks in this period, so nothing can be charted without revealing small numbers. Try a longer period.');
        }

        $hidden = [];
        foreach ($byDimension as $dimension => $groups) {
            $visible = array_values(array_filter($groups, fn (array $r): bool => $this->visible($r[5])));
            foreach ($groups as $row) {
                if (! $this->visible($row[5])) {
                    $hidden[] = "{$row[1]} ({$dimension})";
                }
            }
            if ($visible === []) {
                continue;
            }

            $max = $this->maxValue($visible, [2, 3, 4]);
            $html .= '<div class="keep"><h2>By '.$this->e(strtolower($dimension)).'</h2><table class="bars">';
            foreach ($visible as $row) {
                $html .= '<tr class="group"><td class="lbl" rowspan="3"><b>'.$this->e($row[1]).'</b><br><span class="sub">'.$this->e($row[5]).' checks</span></td>';
                foreach (['home' => 2, 'rhu' => 3, 'emergency' => 4] as $tier => $i) {
                    $html .= ($tier === 'home' ? '' : '<tr>').$this->barCells($row[$i], $max, self::TIER_COLORS[$tier]).'</tr>';
                }
            }
            $html .= '</table>';

            $named = array_filter($visible, fn (array $r): bool => $r[6] !== 'None reached 5');
            if ($named !== []) {
                $html .= '<table class="grid" style="margin-top:4px"><tr><th style="width:22%">'.$this->e($dimension).'</th><th>Most common possible conditions (5 or more checks)</th></tr>';
                foreach ($named as $row) {
                    $html .= '<tr><td>'.$this->e($row[1]).'</td><td>'.$this->e($row[6]).'</td></tr>';
                }
                $html .= '</table>';
            }
            $html .= '</div>';
        }

        return $html.'<p class="note">Possible conditions are catalog associations of the reported symptoms, not diagnoses. One check can count under several conditions.</p>'
            .$this->hiddenNote($hidden, 'Fewer than 5 checks in total (not charted)');
    }

    /**
     * Staff actions, not patient data: counts are not suppressed.
     *
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows [recorded, actor, category, action, table, row, before]
     */
    private function auditLog(array $columns, array $rows): string
    {
        $byCategory = array_count_values(array_map(fn (array $r): string => $r[2], $rows));
        arsort($byCategory);
        $byAction = array_count_values(array_map(fn (array $r): string => $r[3], $rows));
        arsort($byAction);

        $html = $this->facts([count($rows).' audit entries in this period.']);
        if ($rows === []) {
            return $html.$this->empty('No audit entries in this period.');
        }
        $html .= '<table class="panels"><tr>';
        foreach (['Entries by category' => $byCategory, 'Entries by action' => array_slice($byAction, 0, 10, true)] as $heading => $counts) {
            $max = max($counts);
            $html .= '<td class="panel"><div class="ptitle">'.$this->e($heading).'</div><table class="bars">';
            foreach ($counts as $label => $count) {
                $html .= '<tr><td class="lbl small">'.$this->e((string) $label).'</td>'.$this->barCells((string) $count, $max, self::TEAL).'</tr>';
            }
            $html .= '</table></td>';
        }
        $html .= '</tr></table><h2>Entries</h2><table class="grid"><thead><tr>';
        foreach ($columns as $column) {
            $html .= '<th>'.$this->e($column).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>'.$this->e($cell).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    /**
     * The forensic report: staff activity, not patient data, so nothing is
     * suppressed. Every entry is listed; the CSV holds the same rows.
     *
     * @param  list<list<string>>  $rows [entry, recorded, actor, category, action, table, row, changes, seal]
     * @param  array<string, mixed>  $context
     */
    private function forensic(array $rows, array $context): string
    {
        $accounts = $context['accounts'] ?? [];
        $facts = [
            count($rows).' audit entries in scope, by '.count($accounts).' '.(count($accounts) === 1 ? 'actor' : 'actors').'.',
            ($context['changes'] ?? 0).' record changes, '.($context['deletions'] ?? 0).' of them deletions; '.($context['failedSignIns'] ?? 0).' failed or blocked sign-ins.',
        ];
        if ($rows !== []) {
            $facts[] = 'First entry: '.$rows[0][1].'. Last entry: '.$rows[count($rows) - 1][1].'.';
        }
        $facts[] = ($context['skippedCount'] ?? 0) === 0
            ? 'No entry numbers are skipped in this period.'
            : ($context['skippedCount']).' entry numbers are skipped in this period (see Integrity).';

        $html = $this->facts($facts);
        if ($rows === []) {
            return $html.$this->empty('No audit entries match this scope and period.').$this->integrity($context);
        }

        $series = ['All entries' => [4, '#102a43'], 'Record changes' => [1, self::TEAL], 'Sign-ins and sign-outs' => [2, '#4c63b6'], 'Failed or blocked sign-ins' => [3, self::TIER_COLORS['emergency']]];
        $html .= '<div class="keep"><h2>Activity per day</h2><div class="legend">';
        foreach ($series as $label => [, $color]) {
            $html .= '<span class="key" style="background:'.$color.'"></span> '.$this->e($label).' &nbsp; ';
        }
        $html .= '</div><img class="chart landscape" src="data:image/svg+xml;base64,'.base64_encode($this->lineChart($context['daily'] ?? [], $series)).'"></div>';

        $html .= '<div class="keep"><h2>Accounts involved</h2><table class="grid"><thead><tr>';
        foreach (['Actor', 'Sign-in address', 'Barangay', 'Entries', 'First', 'Last'] as $column) {
            $html .= '<th>'.$column.'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($accounts as $account) {
            $html .= '<tr>'.implode('', array_map(fn (string $cell): string => '<td>'.$this->e($cell).'</td>', $account)).'</tr>';
        }
        $html .= '</tbody></table></div>';

        // The timeline starts its own page, so its heading is never left alone
        // at the foot of the summary page; its header row repeats on each page.
        $html .= '<div class="newpage"></div><h2>Timeline</h2>'.$this->timelineTable(array_map(fn (array $r): string => $this->timelineRow($r), $rows));
        return $html.$this->integrity($context);
    }

    /** @param list<string> $rows rendered <tr> rows */
    private function timelineTable(array $rows): string
    {
        $html = '<table class="grid timeline"><thead><tr>';
        $columns = ['Entry' => 5, 'Recorded' => 12, 'Actor' => 10, 'Action' => 9, 'Record' => 12, 'What changed (before → after)' => 42, 'Seal' => 10];
        foreach ($columns as $column => $width) {
            $html .= '<th style="width:'.$width.'%">'.$column.'</th>';
        }

        return $html.'</tr></thead><tbody>'.implode('', $rows).'</tbody></table>';
    }

    /** @param list<string> $row [entry, recorded, actor, category, action, table, row, changes, seal] */
    private function timelineRow(array $row): string
    {
        [$id, $recorded, $actor, $category, $action, $table, $target, $changes, $seal] = $row;

        return '<tr><td>'.$this->e($id).'</td><td>'.$this->e($recorded).'</td><td>'.$this->e($actor).'</td>'
            .'<td><b>'.$this->e(str_replace('_', ' ', $action)).'</b><br><span class="sub">'.$this->e($category).'</span></td>'
            .'<td>'.$this->e($table.($target === '' ? '' : ' #'.$target)).'</td>'
            .'<td>'.nl2br($this->e($changes)).'</td><td class="mono">'.$this->e($seal).'</td></tr>';
    }

    /** @param array<string, mixed> $context */    private function integrity(array $context): string
    {
        $skipped = $context['skipped'] ?? [];

        return '<div class="keep"><h2>Integrity</h2><table class="facts"><tr><td>'
            .'<div class="ftitle">Evidence seal (SHA-256)</div><div class="mono">'.$this->e((string) ($context['seal'] ?? '')).'</div>'
            .'<div>Each entry is chained to the one before it, so changing, removing or reordering any listed entry changes this seal and every row seal after it. '
            .'To check this report later, generate it again with the same scope and period: the seal matches only if none of these entries changed.</div>'
            .'<div style="margin-top:6px"><b>Skipped entry numbers in this period:</b> '.($skipped === [] ? 'none' : $this->e(implode(', ', $skipped))).'</div>'
            .'<div>The app has no way to edit or delete an audit entry. The database also skips a number when a save is cancelled before it finishes, so a skipped number is a lead to look into, not proof of tampering.</div>'
            .'<div style="margin-top:6px">The fingerprint of this file is recorded when it is generated and shown in the console. The server checks it again at every download and refuses a file that has changed.</div>'
            .'</td></tr></table></div>';
    }

    /** A bar and its value label as two table cells; a masked value is a fixed grey stub. */
    private function barCells(string $display, int $max, string $color): string
    {
        if (! $this->visible($display)) {
            return '<td class="track"><div class="bar" style="width:3%;background:'.self::MASK_COLOR.'"></div></td><td class="val mask">'.$this->e($display).'</td>';
        }
        $width = $max > 0 ? max(2, (int) round(100 * (int) $display / $max)) : 2;

        return '<td class="track"><div class="bar" style="width:'.$width.'%;background:'.$color.'"></div></td><td class="val">'.$this->e($display).'</td>';
    }

    private function legend(?string $total = null): string
    {
        $html = '<div class="legend">';
        foreach (self::TIER_LABELS as $tier => $label) {
            $html .= '<span class="key" style="background:'.self::TIER_COLORS[$tier].'"></span> '.$label.' &nbsp; ';
        }
        if ($total !== null) {
            $html .= '<span class="key" style="background:'.self::TEAL.'"></span> '.$this->e($total).' &nbsp; ';
        }

        return $html.'<span class="key" style="background:'.self::MASK_COLOR.'"></span> Below 5 (masked)</div>';
    }

    /** @param list<string> $facts */
    private function facts(array $facts): string
    {
        $html = '<table class="facts"><tr><td><div class="ftitle">At a glance</div>';
        foreach ($facts as $fact) {
            $html .= '<div>• '.$this->e($fact).'</div>';
        }

        return $html.'</td></tr></table>';
    }

    /** @param list<string> $names */
    private function hiddenNote(array $names, string $label): string
    {
        return $names === [] ? '' : '<p class="note"><b>'.$this->e($label).':</b> '.$this->e(implode(', ', $names)).'.</p>';
    }

    private function empty(string $message): string
    {
        return '<div class="empty">'.$this->e($message).'</div>';
    }

    private function visible(string $display): bool
    {
        return $display !== SuppressionRule::MASK && ctype_digit($display);
    }

    /** @param array<array-key, string> $displays */
    private function anyVisible(array $displays): bool
    {
        foreach ($displays as $display) {
            if ($this->visible($display)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<string>|null The row with the largest visible value in column $i.
     */
    private function maxBy(array $rows, int $i): ?array
    {
        $best = null;
        foreach ($rows as $row) {
            if ($this->visible($row[$i]) && ($best === null || (int) $row[$i] > (int) $best[$i])) {
                $best = $row;
            }
        }

        return $best;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<int>  $columns
     */
    private function maxValue(array $rows, array $columns): int
    {
        $max = 1;
        foreach ($rows as $row) {
            foreach ($columns as $i) {
                if ($this->visible($row[$i])) {
                    $max = max($max, (int) $row[$i]);
                }
            }
        }

        return $max;
    }

    private function dimensionLabel(string $dimension): string
    {
        return ['age band' => 'Age range', 'gender' => 'Gender', 'economic group' => 'Economic group'][$dimension] ?? ucfirst($dimension);
    }

    private function categoryLabel(string $category): string
    {
        return ucfirst(str_replace('_', '-', $category));
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private const CSS = '@page{margin:36px 36px 44px}'
        .'body{font-family:DejaVu Sans,sans-serif;font-size:9.5px;color:#1f2933}'
        .'.band{width:100%;background:'.self::TEAL.';color:#fff;border-collapse:collapse}.band td{padding:12px 14px}'
        .'.brand{font-size:8px;letter-spacing:1px;opacity:.85}.title{font-size:17px;font-weight:bold;margin-top:2px}'
        .'.meta{margin:8px 0 10px;color:#52606d;line-height:1.5}'
        .'.facts{width:100%;border-collapse:collapse;margin:0 0 6px}.facts td{background:#eef7f5;border-left:3px solid '.self::TEAL.';padding:8px 10px;line-height:1.6}'
        .'.ftitle{font-weight:bold;color:'.self::TEAL.';margin-bottom:2px}'
        .'h2{font-size:12px;margin:14px 0 6px;color:#102a43}'
        .'.legend{margin:0 0 8px;color:#52606d}.key{display:inline-block;width:9px;height:9px}'
        .'.bars{width:100%;border-collapse:collapse}.bars td{padding:2px 4px;vertical-align:middle}'
        .'.lbl{width:34%;text-align:right;color:#334e68}.small{width:40%}.sub{color:#829ab1;font-size:8px}'
        .'.track{width:56%}.bar{height:9px}.val{width:10%;font-weight:bold}.val.mask{color:#9aa5b1;font-weight:normal}'
        .'tr.group td{border-top:1px solid #e4e7eb}'
        .'.chart{width:100%;margin-top:4px}.chart.landscape{width:68%}'
        .'.cols{width:100%;table-layout:fixed;border-collapse:collapse;margin-top:4px}.col{vertical-align:bottom;padding:0 1px;border-bottom:1px solid #9aa5b1}'
        .'.tick{font-size:6.5px;color:#7b8794;text-align:left;padding-top:2px;border:0}'
        .'.panels{width:100%;border-collapse:separate;border-spacing:6px 0}.panel{vertical-align:top;border:1px solid #e4e7eb;padding:6px}'
        .'.ptitle{font-weight:bold;margin-bottom:4px;color:#102a43}'
        .'.note{color:#52606d;margin:6px 0}.empty{border:1px dashed #9aa5b1;color:#52606d;padding:14px;margin:8px 0;text-align:center}'
        .'.keep{page-break-inside:avoid}.foot{margin-top:14px;color:#7b8794;font-size:8px}'
        .'.mono{font-family:DejaVu Sans Mono,monospace;font-size:7.5px;word-wrap:break-word}.newpage{page-break-after:always;height:0}'
        .'.timeline{table-layout:fixed}.timeline td{vertical-align:top;word-wrap:break-word}.timeline tr{page-break-inside:avoid}'
        .'.grid{width:100%;border-collapse:collapse;font-size:8px}.grid th,.grid td{border:1px solid #cbd2d9;padding:3px 4px;text-align:left}.grid th{background:#e4f2f0}';
}
