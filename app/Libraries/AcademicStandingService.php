<?php

namespace App\Libraries;

use App\Models\AcademicYearModel;
use App\Models\GradingScaleModel;
use App\Models\StudentModel;

/**
 * Computes a student's academic standing (Dean's List, Good Standing,
 * Probation, Dismissal) from their term/cumulative GWA and failed-unit
 * counts, per setting('Academic.standingThresholds') — configurable in
 * Admin\AcademicSettingsController, surfaced on the Student dashboard/
 * curriculum view and Registrar\StudentProgressController.
 *
 * GWA direction (lower-is-better vs higher-is-better) always follows the
 * active grading scale's own is_lower_better flag — "GWA <= 1.75" only
 * means something for a 1.00-5.00 scale; a percentage scale's equivalent
 * reads "GWA >= X" instead. isBetterOrEqual()/isWorseThan() below are the
 * one place that direction check happens, so nothing else needs to branch
 * on scale type.
 *
 * Simplification (documented, not silently assumed): "Dismissal" here does
 * NOT track consecutive probation terms — that would need a persisted
 * per-term standing history table, which doesn't exist and is out of scope
 * for this batch. Dismissal instead fires off a harsher cumulative-GWA
 * threshold or a cumulative failed-units count, both computed fresh every
 * time, never stored.
 */
class AcademicStandingService
{
    /**
     * Used only when no grading scale is active at all (a genuine
     * configuration gap) — otherwise defaultThresholds() below derives
     * sensible numbers from whichever scale actually governs this
     * institution's grades.
     */
    public const DEFAULT_THRESHOLDS = [
        'deans_list_gwa'         => 1.75,
        'good_standing_gwa'      => 2.50,
        'probation_gwa'          => 3.00,
        'dismissal_gwa'          => 4.00,
        'probation_failed_units' => 6,
        'dismissal_failed_units' => 12,
    ];

    /**
     * @return array{standing: string, label: string, term_gwa: ?float, cumulative_gwa: ?float, failed_units_term: float, failed_units_cumulative: float, reason: string}|null
     */
    public function computeFor(int $studentId, ?string $academicYear = null): ?array
    {
        $student = (new StudentModel())->find($studentId);

        if ($student === null) {
            return null;
        }

        $academicYear ??= (new AcademicYearModel())->activeFormatted();

        $scale      = (new GradingScaleModel())->activeScale();
        $thresholds = $this->thresholds($scale);

        $termGwa          = $academicYear !== null ? $this->termGwa((int) $student['user_id'], $academicYear) : null;
        $failedUnitsTerm  = $academicYear !== null ? $this->termFailedUnits((int) $student['user_id'], $academicYear) : 0.0;

        $progressService       = new StudentProgressService();
        $progress              = $progressService->forStudent($studentId);
        $cumulativeGwa         = null;
        $failedUnitsCumulative = 0.0;

        if ($progress !== null) {
            $cumulativeGwa = $progressService->checklistFor($studentId)['gwa'] ?? null;

            foreach ($progress['failed'] as $f) {
                $failedUnitsCumulative += (float) $f['units'];
            }
        }

        [$standing, $label, $reason] = $this->classify($scale, $thresholds, $termGwa, $cumulativeGwa, $failedUnitsTerm, $failedUnitsCumulative);

        return [
            'standing'                => $standing,
            'label'                   => $label,
            'term_gwa'                => $termGwa,
            'cumulative_gwa'          => $cumulativeGwa,
            'failed_units_term'       => $failedUnitsTerm,
            'failed_units_cumulative' => $failedUnitsCumulative,
            'reason'                  => $reason,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function classify(?array $scale, array $t, ?float $termGwa, ?float $cumulativeGwa, float $failedUnitsTerm, float $failedUnitsCumulative): array
    {
        if ($cumulativeGwa !== null && $this->isWorseThan($scale, $cumulativeGwa, $t['dismissal_gwa'])) {
            return ['dismissal', 'Dismissal', "Cumulative GWA ({$cumulativeGwa}) is beyond the dismissal threshold ({$t['dismissal_gwa']})."];
        }

        if ($failedUnitsCumulative >= $t['dismissal_failed_units']) {
            return ['dismissal', 'Dismissal', "Cumulative failed units ({$failedUnitsCumulative}) meet or exceed the dismissal threshold ({$t['dismissal_failed_units']})."];
        }

        if ($cumulativeGwa !== null && $this->isWorseThan($scale, $cumulativeGwa, $t['probation_gwa'])) {
            return ['probation', 'Probation', "Cumulative GWA ({$cumulativeGwa}) is beyond the probation threshold ({$t['probation_gwa']})."];
        }

        if ($failedUnitsTerm >= $t['probation_failed_units']) {
            return ['probation', 'Probation', "Failed units this term ({$failedUnitsTerm}) meet or exceed the probation threshold ({$t['probation_failed_units']})."];
        }

        if ($termGwa !== null && $failedUnitsTerm === 0.0 && $this->isBetterOrEqual($scale, $termGwa, $t['deans_list_gwa'])) {
            return ['deans_list', "Dean's List", "Term GWA ({$termGwa}) meets the Dean's List threshold ({$t['deans_list_gwa']}) with no failures this term."];
        }

        return ['good_standing', 'Good Standing', 'No probation/dismissal triggers met.'];
    }

    private function isLowerBetter(?array $scale): bool
    {
        return $scale === null || (bool) ($scale['is_lower_better'] ?? true);
    }

    private function isBetterOrEqual(?array $scale, float $value, float $threshold): bool
    {
        return $this->isLowerBetter($scale) ? $value <= $threshold : $value >= $threshold;
    }

    private function isWorseThan(?array $scale, float $value, float $threshold): bool
    {
        return $this->isLowerBetter($scale) ? $value > $threshold : $value < $threshold;
    }

    /**
     * @return array{deans_list_gwa: float, good_standing_gwa: float, probation_gwa: float, dismissal_gwa: float, probation_failed_units: int, dismissal_failed_units: int}
     */
    private function thresholds(?array $scale): array
    {
        $configured = setting('Academic.standingThresholds');

        if (is_array($configured) && isset($configured['deans_list_gwa'], $configured['probation_gwa'], $configured['dismissal_gwa'])) {
            return $configured + self::DEFAULT_THRESHOLDS;
        }

        return $this->defaultThresholds($scale);
    }

    /**
     * Sensible defaults DERIVED from whichever scale actually governs this
     * institution's grades, rather than a single hardcoded number line that
     * would be meaningless under, say, a 70-99 percentage scale. Quarters
     * the distance between "just passing" and the scale's best extreme for
     * Dean's List, and moves toward the scale's failing extreme for
     * probation/dismissal. An admin who wants different cut lines sets
     * Academic.standingThresholds explicitly (see Academic Settings).
     */
    private function defaultThresholds(?array $scale): array
    {
        if ($scale === null || $scale['type'] === 'letter' || $scale['passing_value'] === null || $scale['min_value'] === null || $scale['max_value'] === null) {
            return self::DEFAULT_THRESHOLDS;
        }

        $passing = (float) $scale['passing_value'];
        $best    = $this->isLowerBetter($scale) ? (float) $scale['min_value'] : (float) $scale['max_value'];
        $worst   = $this->isLowerBetter($scale) ? (float) $scale['max_value'] : (float) $scale['min_value'];

        $towardBest  = static fn (float $fraction): float => round($passing + ($best - $passing) * $fraction, 2);
        $towardWorst = static fn (float $fraction): float => round($passing + ($worst - $passing) * $fraction, 2);

        return [
            'deans_list_gwa'         => $towardBest(0.6),
            'good_standing_gwa'      => $passing,
            'probation_gwa'          => $towardWorst(0.3),
            'dismissal_gwa'          => $towardWorst(0.6),
            'probation_failed_units' => self::DEFAULT_THRESHOLDS['probation_failed_units'],
            'dismissal_failed_units' => self::DEFAULT_THRESHOLDS['dismissal_failed_units'],
        ];
    }

    /**
     * Units-weighted GWA over one term's locked, non-letter-scale grades —
     * same rule as StudentGrades::computeGwa()/StudentProgressService::
     * checklistFor()'s cumulative figure, scoped to a single academic_year.
     */
    private function termGwa(int $userId, string $academicYear): ?float
    {
        $rows = db_connect()->table('grades g')
            ->select('g.grade_value, g.grading_scale_id, subj.units')
            ->join('subjects subj', 'subj.subject_code = g.subject_code', 'left')
            ->where('g.user_id', $userId)
            ->where('g.academic_year', $academicYear)
            ->where('g.status', 'locked')
            ->get()
            ->getResultArray();

        $scalesById = [];
        $weightedSum = 0.0;
        $totalUnits  = 0.0;

        foreach ($rows as $row) {
            $scaleId = (int) $row['grading_scale_id'];

            if (! isset($scalesById[$scaleId])) {
                $scalesById[$scaleId] = (new GradingScaleModel())->find($scaleId);
            }

            $rowScale = $scalesById[$scaleId];

            if ($rowScale === null || $rowScale['type'] === 'letter' || ! is_numeric($row['grade_value'])) {
                continue;
            }

            $units = (float) ($row['units'] ?? 0);
            $weightedSum += (float) $row['grade_value'] * $units;
            $totalUnits  += $units;
        }

        return $totalUnits > 0 ? round($weightedSum / $totalUnits, 2) : null;
    }

    private function termFailedUnits(int $userId, string $academicYear): float
    {
        $rows = db_connect()->table('grades g')
            ->select('subj.units')
            ->join('subjects subj', 'subj.subject_code = g.subject_code', 'left')
            ->where('g.user_id', $userId)
            ->where('g.academic_year', $academicYear)
            ->where('g.status', 'locked')
            ->where('g.is_passing', 0)
            ->get()
            ->getResultArray();

        return array_sum(array_map(static fn (array $r): float => (float) ($r['units'] ?? 0), $rows));
    }
}
