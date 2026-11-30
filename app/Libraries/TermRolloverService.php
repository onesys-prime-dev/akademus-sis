<?php

namespace App\Libraries;

use App\Models\AcademicYearModel;
use App\Models\AuditLogModel;
use App\Models\GradeChangeRequestModel;
use App\Models\StudentEnlistmentModel;

/**
 * Guided term closeout/rollover — a readiness-checked wrapper around
 * AcademicYearModel::setActive(), which itself has no blocker checks at
 * all (a registrar could already flip the active term mid-grading with no
 * warning). This service doesn't replace that raw action — AcademicYearController
 * ::setActive()/syncActive() still exist for direct use — it adds a safer,
 * guided path alongside it for the normal end-of-term flow.
 *
 * Blockers checked, all scoped to the term BEING LEFT (the currently
 * active one, not the target):
 *  - Unlocked class grades: any `grades` row for the term not yet status
 *    'locked' — a grade still short of the registrar's final lock when the
 *    term rolls over is easy to lose track of once it's no longer "the
 *    active term" on anyone's dashboard.
 *  - Pending grade-change requests: any `grade_change_requests` row (for a
 *    grade belonging to this term) still in one of GradeChangeRequestModel
 *    ::OPEN_STATUSES.
 *  - Unfinalized enlistments: any `student_enlistments` row for this term
 *    still in one of StudentEnlistmentModel's open statuses (draft through
 *    dean_noted) — not yet converted to real enrollments or abandoned.
 *
 * None of these are hard-blocked forever: closeTerm()/rollover() both
 * accept an explicit override reason (same reason-gated-override
 * convention used everywhere else in this codebase) that proceeds anyway
 * and records exactly which blockers were overridden, for whoever reviews
 * the audit log later.
 */
class TermRolloverService
{
    /**
     * @return array{blockers: list<array{type: string, count: int, label: string}>, clear: bool}
     */
    public function readinessFor(string $academicYear): array
    {
        $blockers = [];

        $unlockedGrades = db_connect()->table('grades')
            ->where('academic_year', $academicYear)
            ->where('status !=', 'locked')
            ->countAllResults();

        if ($unlockedGrades > 0) {
            $blockers[] = ['type' => 'unlocked_grades', 'count' => $unlockedGrades, 'label' => "{$unlockedGrades} class grade(s) not yet locked"];
        }

        $pendingChangeRequests = db_connect()->table('grade_change_requests gcr')
            ->join('grades g', 'g.grade_id = gcr.grade_id')
            ->where('g.academic_year', $academicYear)
            ->whereIn('gcr.status', GradeChangeRequestModel::openStatuses())
            ->countAllResults();

        if ($pendingChangeRequests > 0) {
            $blockers[] = ['type' => 'pending_change_requests', 'count' => $pendingChangeRequests, 'label' => "{$pendingChangeRequests} grade correction request(s) still pending"];
        }

        $unfinalizedEnlistments = db_connect()->table('student_enlistments')
            ->where('academic_year', $academicYear)
            ->whereIn('status', StudentEnlistmentModel::openStatuses())
            ->countAllResults();

        if ($unfinalizedEnlistments > 0) {
            $blockers[] = ['type' => 'unfinalized_enlistments', 'count' => $unfinalizedEnlistments, 'label' => "{$unfinalizedEnlistments} enlistment(s) not yet finalized into enrollments"];
        }

        return ['blockers' => $blockers, 'clear' => $blockers === []];
    }

    /**
     * Formally closes one term (closed_at/closed_by) — refuses if blockers
     * exist and no override reason is given.
     *
     * @return array{ok: bool, error?: string, blockers?: list<array>}
     */
    public function closeTerm(int $ayId, int $actorId, ?string $overrideReason = null): array
    {
        $ayModel = new AcademicYearModel();
        $ay      = $ayModel->find($ayId);

        if ($ay === null) {
            return ['ok' => false, 'error' => 'Term not found.'];
        }

        if ($ay['closed_at'] !== null) {
            return ['ok' => false, 'error' => 'This term is already closed.'];
        }

        $term       = AcademicYearModel::format($ay['label'], $ay['semester']);
        $readiness  = $this->readinessFor($term);

        if (! $readiness['clear'] && (trim((string) $overrideReason) === '')) {
            return ['ok' => false, 'error' => 'This term has unresolved blockers. Resolve them, or provide an override reason to close anyway.', 'blockers' => $readiness['blockers']];
        }

        $ayModel->update($ayId, ['closed_at' => date('Y-m-d H:i:s'), 'closed_by' => $actorId]);

        (new AuditLogModel())->record(
            'academic_year.closed',
            'academic_year',
            $ayId,
            null,
            ['term' => $term, 'blockers' => $readiness['blockers'], 'overridden' => ! $readiness['clear']],
            $overrideReason,
            $actorId,
            'registrar'
        );

        return ['ok' => true];
    }

    /**
     * Closes the currently active term (if any, and not already closed —
     * either case is a no-op, not a failure) and activates $targetAyId.
     * Blockers are checked against the term being LEFT; the target term
     * itself has nothing to be ready for yet.
     *
     * @return array{ok: bool, error?: string, blockers?: list<array>}
     */
    public function rollover(int $targetAyId, int $actorId, ?string $overrideReason = null): array
    {
        $ayModel = new AcademicYearModel();
        $target  = $ayModel->find($targetAyId);

        if ($target === null) {
            return ['ok' => false, 'error' => 'Target term not found.'];
        }

        $current = $ayModel->activeRow();

        if ($current !== null && (int) $current['ay_id'] === $targetAyId) {
            return ['ok' => false, 'error' => 'That term is already active.'];
        }

        if ($current !== null && $current['closed_at'] === null) {
            $closed = $this->closeTerm((int) $current['ay_id'], $actorId, $overrideReason);

            if (! $closed['ok']) {
                return $closed;
            }
        }

        $ayModel->setActive($targetAyId);

        (new AuditLogModel())->record(
            'academic_year.activated',
            'academic_year',
            $targetAyId,
            $current !== null ? ['ay_id' => (int) $current['ay_id']] : null,
            ['ay_id' => $targetAyId],
            $overrideReason,
            $actorId,
            'registrar'
        );

        return ['ok' => true];
    }
}
