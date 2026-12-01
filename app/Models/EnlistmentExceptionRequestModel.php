<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Student-initiated enlistment exception requests — see the
 * CreateEnlistmentExceptionRequests migration's docblock for why this is a
 * separate pending-state table rather than an extension of
 * EnlistmentOverrideModel/EnlistmentWindowOverrideModel.
 *
 * Routed by type, matching who actually owns each kind of decision:
 * a 'prerequisite' exception goes to the Chairperson queue — mirroring
 * StudentProgressController's own existing (staff-initiated) grantOverride(),
 * since EnlistmentOverrideModel::ROLES already recognizes 'chairperson' as
 * that authority. An 'overload' exception goes to the Dean queue instead —
 * a unit overload beyond the standard per-term cap is a college-level
 * academic decision, not a department-level one. approve()/deny() still
 * accept any of DECIDER_ROLES so a registrar can step in for either type
 * without a schema change, but no registrar queue page is wired up.
 */
class EnlistmentExceptionRequestModel extends Model
{
    protected $table      = 'enlistment_exception_requests';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'student_id', 'academic_year', 'type', 'subject_code', 'requested_units', 'reason',
        'status', 'decided_by', 'decided_by_role', 'decided_at', 'decision_notes',
    ];

    protected $useTimestamps = true;

    public const TYPES = ['overload', 'prerequisite'];
    public const DECIDER_ROLES = ['chairperson', 'dean', 'registrar'];

    /**
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function request(int $studentId, string $academicYear, string $type, ?string $subjectCode, string $reason, ?float $requestedUnits = null): array
    {
        if (! in_array($type, self::TYPES, true)) {
            return ['ok' => false, 'error' => 'Invalid request type.'];
        }

        if ($type === 'prerequisite' && ($subjectCode === null || trim($subjectCode) === '')) {
            return ['ok' => false, 'error' => 'A subject is required for a prerequisite exception request.'];
        }

        // An overload grant is now a bounded "+N units" amount, not an
        // unlimited bypass of the cap — the student states exactly how
        // many extra units they need, and that's exactly what approving
        // grants (see approvedOverloadUnits()).
        if ($type === 'overload' && ($requestedUnits === null || $requestedUnits <= 0)) {
            return ['ok' => false, 'error' => 'State how many extra units you need.'];
        }

        if (trim($reason) === '') {
            return ['ok' => false, 'error' => 'A reason is required.'];
        }

        $student = (new StudentModel())->find($studentId);

        if ($student === null) {
            return ['ok' => false, 'error' => 'Student not found.'];
        }

        // Guards against a bogus/arbitrary subject_code reaching the
        // chairperson's queue with nothing to cross-check it against —
        // previously this only validated that SOME non-empty string was
        // given. Must be a real subject, belong to the student's own
        // assigned curriculum, and not already satisfied by a locked
        // passing grade (which would make the whole request moot).
        if ($type === 'prerequisite') {
            $subject = (new SubjectModel())->where('subject_code', $subjectCode)->first();

            if ($subject === null) {
                return ['ok' => false, 'error' => 'That subject does not exist.'];
            }

            if ($student['curriculum_id'] === null) {
                return ['ok' => false, 'error' => 'No curriculum is assigned to your record — contact the registrar.'];
            }

            $inCurriculum = db_connect()->table('curriculum_subjects')
                ->where('curriculum_id', $student['curriculum_id'])
                ->where('subject_id', $subject['subject_id'])
                ->where('is_active', 1)
                ->countAllResults() > 0;

            if (! $inCurriculum) {
                return ['ok' => false, 'error' => 'That subject is not part of your curriculum.'];
            }

            $alreadyPassed = db_connect()->table('grades')
                ->where('user_id', $student['user_id'])
                ->where('subject_code', $subjectCode)
                ->where('status', 'locked')
                ->where('is_passing', 1)
                ->countAllResults() > 0;

            if ($alreadyPassed) {
                return ['ok' => false, 'error' => 'You already have a passing grade for that subject.'];
            }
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
            'student_id'      => $studentId,
            'academic_year'   => $academicYear,
            'type'            => $type,
            'subject_code'    => $type === 'prerequisite' ? $subjectCode : null,
            'requested_units' => $type === 'overload' ? $requestedUnits : null,
            'reason'          => trim($reason),
            'status'          => 'pending',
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

        $this->notifyDecidersFor($studentId, $academicYear, $type);

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Approves a pending request. For a 'prerequisite' request this grants
     * the real enlistment_overrides row via EnlistmentOverrideModel::
     * grant() — the exact mechanism a chairperson's manual grant already
     * uses, so a request-approved subject is indistinguishable downstream
     * from a staff-initiated one. For an 'overload' request there is no
     * second table to feed; this row's own 'approved' status and
     * requested_units amount (summed by approvedOverloadUnits()) are the
     * grant itself.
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
                    ? "Your overload request for {$request['requested_units']} extra unit(s) in {$request['academic_year']} was approved."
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
     * Total extra units this student has been approved for this term —
     * summed across every approved 'overload' row, since a student could
     * have asked for (and been granted) more than once. Added on top of
     * the standard cap by StudentEnlistmentModel::addItem(); zero means no
     * approved overload at all (the ordinary cap applies unchanged).
     */
    public function approvedOverloadUnits(int $studentId, string $academicYear): float
    {
        $total = $this->selectSum('requested_units')
            ->where('student_id', $studentId)
            ->where('academic_year', $academicYear)
            ->where('type', 'overload')
            ->where('status', 'approved')
            ->get()
            ->getRowArray()['requested_units'] ?? 0;

        return (float) $total;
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
    public function pendingForStudents(array $studentIds, ?string $type = null): array
    {
        if ($studentIds === []) {
            return [];
        }

        $builder = $this->whereIn('student_id', $studentIds)->where('status', 'pending');

        if ($type !== null) {
            $builder->where('type', $type);
        }

        return $builder->orderBy('created_at', 'ASC')->findAll();
    }

    /**
     * Routes the "a decision is waiting on you" notification to whichever
     * authority owns this request's type: chairs for 'prerequisite', deans
     * for 'overload'. Same "notify a whole group of staff, not one fixed
     * person" shape as PaymentProofModel::notifyFinanceStaff(), scoped to
     * the specific college/department this student's program belongs to
     * rather than a Shield group as a whole.
     */
    private function notifyDecidersFor(int $studentId, string $academicYear, string $type): void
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

        helper('url');
        $notifications = new NotificationModel();

        if ($type === 'prerequisite') {
            // users.sub_department_id on a chairperson account means "which
            // department they chair" (see FacultyDepartmentModel::
            // syncPrimaryToUser()'s docblock) — the direct-owner half of
            // SchedulingAuthorization::authorizedSubDeptIds()'s own two
            // sources. department_schedulers is that method's other half:
            // an explicit delegation onto a department beyond the one a
            // user directly owns.
            $directIds = db_connect()->table('users')
                ->select('id')
                ->where('sub_department_id', $deptId)
                ->where('deleted_at', null)
                ->get()
                ->getResultArray();

            $delegatedIds = db_connect()->table('department_schedulers')
                ->select('user_id as id')
                ->where('department_id', $deptId)
                ->get()
                ->getResultArray();

            $message = 'A student submitted a prerequisite exception request for ' . $academicYear . '.';
            $url     = site_url('chairperson/exception-requests');
        } else {
            $college = db_connect()->table('departments')->select('college_id')->where('dept_id', $deptId)->get()->getRowArray();

            if ($college === null || $college['college_id'] === null) {
                return;
            }

            $collegeId = (int) $college['college_id'];

            // users.department_id on a dean account means "which college
            // they dean" (CollegeModel::collegeOfUser()'s own docblock) —
            // the direct-owner half of authorizedDepartmentIds()'s two
            // sources; department_deans is the delegated half.
            $directIds = db_connect()->table('users u')
                ->select('u.id')
                ->join('auth_groups_users g', 'g.user_id = u.id')
                ->where('u.department_id', $collegeId)
                ->where('g.group', 'dean')
                ->where('u.deleted_at', null)
                ->get()
                ->getResultArray();

            $delegatedIds = db_connect()->table('department_deans')
                ->select('user_id as id')
                ->where('college_id', $collegeId)
                ->get()
                ->getResultArray();

            $message = 'A student submitted a unit overload request for ' . $academicYear . '.';
            $url     = site_url('dean/exception-requests');
        }

        $deciderIds = array_merge($directIds, $delegatedIds);

        foreach (array_unique(array_column($deciderIds, 'id')) as $deciderId) {
            $notifications->notify((int) $deciderId, 'enlistment.exception_requested', $message, $url);
        }
    }
}
