<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Student-initiated enlistment exception requests — see the
 * CreateEnlistmentExceptionRequests migration's docblock for why this is a
 * separate pending-state table rather than an extension of
 * EnlistmentOverrideModel/EnlistmentWindowOverrideModel.
 *
 * Routed to the chairperson queue, not a dean one: EnlistmentOverrideModel::
 * ROLES already recognizes only 'chairperson'/'registrar' as the authority
 * that may grant a prerequisite waiver, mirroring StudentProgressController's
 * own existing (staff-initiated) grantOverride() — a chairperson is the
 * "appropriate" authority this already-established rule points to. decide()
 * also accepts 'dean'/'registrar' so either can step in for a program under
 * their own authority without a schema change, but no dean/registrar queue
 * page is wired up by this change.
 */
class EnlistmentExceptionRequestModel extends Model
{
    protected $table      = 'enlistment_exception_requests';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'student_id', 'academic_year', 'type', 'subject_code', 'reason',
        'status', 'decided_by', 'decided_by_role', 'decided_at', 'decision_notes',
    ];

    protected $useTimestamps = true;

    public const TYPES = ['overload', 'prerequisite'];
    public const DECIDER_ROLES = ['chairperson', 'dean', 'registrar'];

    /**
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function request(int $studentId, string $academicYear, string $type, ?string $subjectCode, string $reason): array
    {
        if (! in_array($type, self::TYPES, true)) {
            return ['ok' => false, 'error' => 'Invalid request type.'];
        }

        if ($type === 'prerequisite' && ($subjectCode === null || trim($subjectCode) === '')) {
            return ['ok' => false, 'error' => 'A subject is required for a prerequisite exception request.'];
        }

        if (trim($reason) === '') {
            return ['ok' => false, 'error' => 'A reason is required.'];
        }

        $student = (new StudentModel())->find($studentId);

        if ($student === null) {
            return ['ok' => false, 'error' => 'Student not found.'];
        }

        $duplicate = $this->where('student_id', $studentId)
            ->where('academic_year', $academicYear)
            ->where('type', $type)
            ->where('status', 'pending')
            ->groupStart()
                ->where('subject_code', $type === 'prerequisite' ? $subjectCode : null)
            ->groupEnd()
            ->countAllResults() > 0;

        if ($duplicate) {
            return ['ok' => false, 'error' => 'You already have a pending request of this kind for this term.'];
        }

        $this->insert([
            'student_id'    => $studentId,
            'academic_year' => $academicYear,
            'type'          => $type,
            'subject_code'  => $type === 'prerequisite' ? $subjectCode : null,
            'reason'        => trim($reason),
            'status'        => 'pending',
        ]);

        $id = $this->getInsertID();

        (new AuditLogModel())->record(
            'enlistment.exception_requested',
            'enlistment_exception_request',
            $id,
            null,
            ['student_id' => $studentId, 'academic_year' => $academicYear, 'type' => $type, 'subject_code' => $subjectCode, 'reason' => trim($reason)],
            null,
            (int) $student['user_id'],
            'student'
        );

        $this->notifyDecidersFor($studentId, $academicYear);

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Approves a pending request. For a 'prerequisite' request this grants
     * the real enlistment_overrides row via EnlistmentOverrideModel::
     * grant() — the exact mechanism a chairperson's manual grant already
     * uses, so a request-approved subject is indistinguishable downstream
     * from a staff-initiated one. For an 'overload' request there is no
     * second table to feed; this row's own 'approved' status (checked by
     * hasApprovedOverload()) is the bypass itself.
     *
     * @return array{ok: bool, error?: string}
     */
    public function approve(int $id, int $deciderId, string $deciderRole, ?string $notes = null): array
    {
        if (! in_array($deciderRole, self::DECIDER_ROLES, true)) {
            return ['ok' => false, 'error' => 'Invalid deciding role.'];
        }

        $request = $this->find($id);

        if ($request === null || $request['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'This request is no longer pending.'];
        }

        if ($request['type'] === 'prerequisite') {
            $grantRole = in_array($deciderRole, EnlistmentOverrideModel::ROLES, true) ? $deciderRole : 'chairperson';

            $grant = (new EnlistmentOverrideModel())->grant(
                (int) $request['student_id'],
                (string) $request['subject_code'],
                $request['academic_year'],
                'Approved exception request: ' . $request['reason'],
                $deciderId,
                $grantRole
            );

            if (! $grant['ok']) {
                return $grant;
            }
        }

        $this->update($id, [
            'status'          => 'approved',
            'decided_by'      => $deciderId,
            'decided_by_role' => $deciderRole,
            'decided_at'      => date('Y-m-d H:i:s'),
            'decision_notes'  => $notes,
        ]);

        (new AuditLogModel())->record(
            'enlistment.exception_approved',
            'enlistment_exception_request',
            $id,
            ['status' => 'pending'],
            ['status' => 'approved', 'notes' => $notes],
            $notes,
            $deciderId,
            $deciderRole
        );

        $student = (new StudentModel())->find((int) $request['student_id']);

        if ($student !== null) {
            helper('url');
            (new NotificationModel())->notify(
                (int) $student['user_id'],
                'enlistment.exception_approved',
                $request['type'] === 'overload'
                    ? "Your overload request for {$request['academic_year']} was approved."
                    : "Your prerequisite exception for {$request['subject_code']} was approved.",
                site_url('student/enlistment')
            );
        }

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function deny(int $id, int $deciderId, string $deciderRole, ?string $notes = null): array
    {
        if (! in_array($deciderRole, self::DECIDER_ROLES, true)) {
            return ['ok' => false, 'error' => 'Invalid deciding role.'];
        }

        $request = $this->find($id);

        if ($request === null || $request['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'This request is no longer pending.'];
        }

        $this->update($id, [
            'status'          => 'denied',
            'decided_by'      => $deciderId,
            'decided_by_role' => $deciderRole,
            'decided_at'      => date('Y-m-d H:i:s'),
            'decision_notes'  => $notes,
        ]);

        (new AuditLogModel())->record(
            'enlistment.exception_denied',
            'enlistment_exception_request',
            $id,
            ['status' => 'pending'],
            ['status' => 'denied', 'notes' => $notes],
            $notes,
            $deciderId,
            $deciderRole
        );

        $student = (new StudentModel())->find((int) $request['student_id']);

        if ($student !== null) {
            helper('url');
            (new NotificationModel())->notify(
                (int) $student['user_id'],
                'enlistment.exception_denied',
                $request['type'] === 'overload'
                    ? "Your overload request for {$request['academic_year']} was denied."
                    : "Your prerequisite exception for {$request['subject_code']} was denied.",
                site_url('student/enlistment')
            );
        }

        return ['ok' => true];
    }

    /**
     * Whether this student has an approved overload bypass for this term —
     * checked by StudentEnlistmentModel::addItem() in place of the unit cap.
     */
    public function hasApprovedOverload(int $studentId, string $academicYear): bool
    {
        return $this->where('student_id', $studentId)
            ->where('academic_year', $academicYear)
            ->where('type', 'overload')
            ->where('status', 'approved')
            ->countAllResults() > 0;
    }

    /**
     * Every request this student has made for a term, newest first — for
     * display on the enlistment wizard (pending/approved/denied, so a
     * denied/duplicate attempt is visible, not just silently blocked again).
     */
    public function forStudentTerm(int $studentId, string $academicYear): array
    {
        return $this->where('student_id', $studentId)
            ->where('academic_year', $academicYear)
            ->orderBy('created_at', 'DESC')
            ->findAll();
    }

    /**
     * @param list<int> $studentIds
     */
    public function pendingForStudents(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        return $this->whereIn('student_id', $studentIds)
            ->where('status', 'pending')
            ->orderBy('created_at', 'ASC')
            ->findAll();
    }

    /**
     * Notifies every chairperson with scheduling authority over this
     * student's program — same "notify a whole group of staff, not one
     * fixed person" shape as PaymentProofModel::notifyFinanceStaff(), but
     * scoped to the chairs who actually cover this student's program rather
     * than a Shield group as a whole (a chairperson only has authority over
     * their own authorized sub-departments).
     */
    private function notifyDecidersFor(int $studentId, string $academicYear): void
    {
        $student = (new StudentModel())->find($studentId);

        if ($student === null || $student['program_id'] === null) {
            return;
        }

        $program = db_connect()->table('programs')->where('program_id', $student['program_id'])->get()->getRowArray();

        if ($program === null || $program['department_id'] === null) {
            return;
        }

        $deptId = (int) $program['department_id'];

        // users.sub_department_id on a chairperson account means "which
        // department they chair" (see FacultyDepartmentModel::
        // syncPrimaryToUser()'s docblock) — the direct-owner half of
        // SchedulingAuthorization::authorizedSubDeptIds()'s own two sources.
        // department_schedulers is that method's other half: an explicit
        // delegation onto a department beyond the one a user directly owns.
        $directChairIds = db_connect()->table('users')
            ->select('id')
            ->where('sub_department_id', $deptId)
            ->where('deleted_at', null)
            ->get()
            ->getResultArray();

        $delegatedChairIds = db_connect()->table('department_schedulers')
            ->select('user_id as id')
            ->where('department_id', $deptId)
            ->get()
            ->getResultArray();

        $chairUserIds = array_merge($directChairIds, $delegatedChairIds);

        helper('url');
        $notifications = new NotificationModel();

        foreach (array_unique(array_column($chairUserIds, 'id')) as $chairUserId) {
            $notifications->notify(
                (int) $chairUserId,
                'enlistment.exception_requested',
                'A student submitted an enlistment exception request for ' . $academicYear . '.',
                site_url('chairperson/exception-requests')
            );
        }
    }
}
