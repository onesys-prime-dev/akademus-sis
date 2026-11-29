<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Faculty <-> department many-to-many affiliation — see
 * CreateFacultyDepartments migration for the full rationale. This is the
 * one place that reads/writes faculty_departments; nothing else should
 * query the table directly, so the "exactly one active primary" and
 * "users.sub_department_id stays in sync with the primary" invariants can
 * never be bypassed from a second code path.
 *
 * Affiliation answers "which departments is this person associated with,"
 * never "which departments may this person manage" — that is
 * SchedulingAuthorization's job (sub_department_schedulers), a completely
 * separate table this model never touches.
 */
class FacultyDepartmentModel extends Model
{
    protected $table      = 'faculty_departments';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'user_id',
        'department_id',
        'is_primary',
        'status',
    ];

    protected $useTimestamps = true;

    /**
     * Every active affiliation for one faculty member, with the
     * department's own code/name joined in, primary first.
     *
     * @return list<array{id: int, sub_dept_id: int, is_primary: bool, code: string, name: string}>
     */
    public function departmentsForFaculty(int $userId): array
    {
        $rows = $this->db->table('faculty_departments fd')
            ->select('fd.id, fd.department_id as sub_dept_id, fd.is_primary, fd.status, sd.code, sd.name')
            ->join('departments sd', 'sd.dept_id = fd.department_id')
            ->where('fd.user_id', $userId)
            ->where('fd.status', 'active')
            ->orderBy('fd.is_primary', 'DESC')
            ->orderBy('sd.name', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $row['id']          = (int) $row['id'];
            $row['sub_dept_id'] = (int) $row['sub_dept_id'];
            $row['is_primary']  = (bool) $row['is_primary'];
        }
        unset($row);

        return $rows;
    }

    /**
     * @return list<int>
     */
    public function activeDepartmentIdsForFaculty(int $userId): array
    {
        return array_map('intval', array_column($this->departmentsForFaculty($userId), 'sub_dept_id'));
    }

    public function primaryDepartmentForFaculty(int $userId): ?array
    {
        foreach ($this->departmentsForFaculty($userId) as $row) {
            if ($row['is_primary']) {
                return $row;
            }
        }

        return null;
    }

    public function isAffiliatedWith(int $userId, int $subDeptId): bool
    {
        return $this->where('user_id', $userId)
            ->where('department_id', $subDeptId)
            ->where('status', 'active')
            ->countAllResults() > 0;
    }

    /**
     * Every actively-affiliated faculty user_id for one department (primary
     * + secondary) — the batched query behind both the chairperson faculty
     * picker and the department admin page's faculty list, so listing N
     * faculty never costs N affiliation queries.
     *
     * @return list<int>
     */
    public function userIdsForDepartment(int $subDeptId): array
    {
        return array_map('intval', array_column(
            $this->where('department_id', $subDeptId)->where('status', 'active')->findAll(),
            'user_id'
        ));
    }

    /**
     * Batched equivalent of departmentsForFaculty() for a whole roster —
     * one query instead of one per faculty row.
     *
     * @param list<int> $userIds
     *
     * @return array<int, list<array{id: int, sub_dept_id: int, is_primary: bool, code: string, name: string}>>
     */
    public function departmentsForFacultyBatch(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = $this->db->table('faculty_departments fd')
            ->select('fd.id, fd.user_id, fd.department_id as sub_dept_id, fd.is_primary, sd.code, sd.name')
            ->join('departments sd', 'sd.dept_id = fd.department_id')
            ->whereIn('fd.user_id', $userIds)
            ->where('fd.status', 'active')
            ->orderBy('fd.is_primary', 'DESC')
            ->orderBy('sd.name', 'ASC')
            ->get()
            ->getResultArray();

        $byUser = [];

        foreach ($rows as $row) {
            $byUser[(int) $row['user_id']][] = [
                'id'          => (int) $row['id'],
                'sub_dept_id' => (int) $row['sub_dept_id'],
                'is_primary'  => (bool) $row['is_primary'],
                'code'        => $row['code'],
                'name'        => $row['name'],
            ];
        }

        return $byUser;
    }

    /**
     * Adds (or reactivates) an affiliation. A brand-new faculty member with
     * no affiliations yet always gets their first one as primary, regardless
     * of $asPrimary — someone must be primary. Promoting an existing
     * secondary to primary should go through setPrimaryDepartment() instead,
     * which also demotes the old one; this method refuses to silently create
     * a second primary.
     *
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function addAffiliation(int $userId, int $subDeptId, bool $asPrimary, ?int $actorId, ?string $actorRole = null): array
    {
        $department = (new DepartmentModel())->find($subDeptId);

        if ($department === null) {
            return ['ok' => false, 'error' => 'Department not found.'];
        }

        // Two concurrent affiliation changes for the same faculty member
        // (e.g. addAffiliation racing setPrimaryDepartment, or two admins
        // acting at once) must serialize on that user — otherwise both can
        // read "no current primary" and both write is_primary=1, leaving
        // two active primaries. Lock the user's row before re-checking.
        $db = $this->db;
        $db->transStart();
        $this->lockUserForUpdate($userId);

        $existing = $this->where('user_id', $userId)->where('department_id', $subDeptId)->first();
        $hasAnyPrimary = $this->where('user_id', $userId)->where('is_primary', 1)->where('status', 'active')->countAllResults() > 0;

        if ($existing !== null && $existing['status'] === 'active') {
            $db->transComplete();

            return ['ok' => false, 'error' => 'This faculty member is already affiliated with that department.'];
        }

        $makePrimary = $asPrimary || ! $hasAnyPrimary;

        if ($makePrimary && $hasAnyPrimary && $asPrimary) {
            // Caller explicitly asked for primary but one already exists —
            // route through the dedicated transactional swap instead of
            // creating a second primary here. Release this lock first so
            // setPrimaryDepartment's own lock+transaction isn't nested.
            $db->transComplete();

            return $this->setPrimaryDepartment($userId, $subDeptId, $actorId, $actorRole, 'Set via addAffiliation');
        }

        if ($existing !== null) {
            $this->update($existing['id'], ['status' => 'active', 'is_primary' => $makePrimary ? 1 : 0]);
            $id = (int) $existing['id'];
        } else {
            $this->insert(['user_id' => $userId, 'department_id' => $subDeptId, 'is_primary' => $makePrimary ? 1 : 0, 'status' => 'active']);
            $id = $this->getInsertID();
        }

        if ($makePrimary) {
            $this->syncPrimaryToUser($userId, $subDeptId);
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            return ['ok' => false, 'error' => 'Could not add this affiliation. Please retry.'];
        }

        (new AuditLogModel())->record(
            'faculty_department.added',
            'faculty_department',
            $id,
            null,
            ['user_id' => $userId, 'department_id' => $subDeptId, 'is_primary' => $makePrimary],
            null,
            $actorId,
            $actorRole
        );

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Removes one SECONDARY affiliation. Always refuses to remove the
     * primary — a faculty member must always have exactly one once they
     * have any at all; to drop a primary department, call
     * setPrimaryDepartment() with a different target first (which demotes
     * the old one), then remove it as a now-secondary affiliation.
     *
     * @return array{ok: bool, error?: string}
     */
    public function removeAffiliation(int $userId, int $subDeptId, ?int $actorId, ?string $actorRole = null): array
    {
        $row = $this->where('user_id', $userId)->where('department_id', $subDeptId)->where('status', 'active')->first();

        if ($row === null) {
            return ['ok' => false, 'error' => 'That affiliation does not exist.'];
        }

        if ($row['is_primary']) {
            return ['ok' => false, 'error' => 'Set a different department as primary before removing this one.'];
        }

        $this->delete($row['id']);

        (new AuditLogModel())->record(
            'faculty_department.removed',
            'faculty_department',
            $row['id'],
            ['user_id' => $userId, 'department_id' => $subDeptId, 'is_primary' => (bool) $row['is_primary']],
            null,
            null,
            $actorId,
            $actorRole
        );

        return ['ok' => true];
    }

    /**
     * Transactionally makes $subDeptId this faculty member's primary —
     * demotes whichever row currently holds is_primary (if any), promotes/
     * creates the target as primary, and syncs users.sub_department_id to
     * match. Never allows two active primaries to exist at once.
     *
     * @return array{ok: bool, error?: string}
     */
    public function setPrimaryDepartment(int $userId, int $subDeptId, ?int $actorId, ?string $actorRole = null, ?string $reason = null): array
    {
        $department = (new DepartmentModel())->find($subDeptId);

        if ($department === null) {
            return ['ok' => false, 'error' => 'Department not found.'];
        }

        $db = $this->db;
        $db->transStart();
        $this->lockUserForUpdate($userId);

        $currentPrimary = $this->where('user_id', $userId)->where('is_primary', 1)->where('status', 'active')->first();

        if ($currentPrimary !== null && (int) $currentPrimary['department_id'] === $subDeptId) {
            $db->transComplete();

            return ['ok' => false, 'error' => 'That is already the primary department.'];
        }

        if ($currentPrimary !== null) {
            $this->update($currentPrimary['id'], ['is_primary' => 0]);
        }

        $target = $this->where('user_id', $userId)->where('department_id', $subDeptId)->first();

        if ($target !== null) {
            $this->update($target['id'], ['is_primary' => 1, 'status' => 'active']);
            $targetId = (int) $target['id'];
        } else {
            $this->insert(['user_id' => $userId, 'department_id' => $subDeptId, 'is_primary' => 1, 'status' => 'active']);
            $targetId = $this->getInsertID();
        }

        $this->syncPrimaryToUser($userId, $subDeptId);

        $db->transComplete();

        if ($db->transStatus() === false) {
            return ['ok' => false, 'error' => 'Could not change the primary department. Please retry.'];
        }

        (new AuditLogModel())->record(
            'faculty_department.primary_changed',
            'faculty_department',
            $targetId,
            $currentPrimary !== null ? ['department_id' => (int) $currentPrimary['department_id']] : null,
            ['user_id' => $userId, 'department_id' => $subDeptId],
            $reason,
            $actorId,
            $actorRole
        );

        return ['ok' => true];
    }

    /**
     * Row-locks the faculty member's users row for the duration of the
     * enclosing transaction so concurrent affiliation/primary changes for
     * them serialize. FOR UPDATE is only valid under MySQL (production);
     * it's a no-op elsewhere (the SQLite test connection is single-process
     * anyway).
     */
    private function lockUserForUpdate(int $userId): ?array
    {
        $db     = $this->db;
        $suffix = $db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : '';

        return $db->query("SELECT id FROM users WHERE id = ?{$suffix}", [$userId])->getRowArray();
    }

    private function syncPrimaryToUser(int $userId, int $subDeptId): void
    {
        // sub_department_id/department_id are overloaded columns: for a
        // plain faculty member they mean "primary teaching home", but for a
        // chairperson/dean they instead mean "which department they chair"
        // / "which college they dean" — set exclusively by
        // Admin\DepartmentController::storeChair()/Admin\CollegeController
        // ::storeDean(). Mirroring a faculty primary-department change onto
        // these columns for such an account would silently overwrite that
        // separate identity. Confirmed reachable (and once actually
        // triggered, corrupting a live dean's sub_department_id) via both
        // this method's own callers — a dean/chairperson's "Add myself as
        // faculty" self-service, and Admin's pre-existing "Add Faculty" /
        // "Set primary affiliation" actions when the target happens to
        // also be a chairperson. Their faculty_departments.is_primary flag,
        // tracked in this table alone, is sufficient for them — no mirror
        // onto `users` is needed or safe.
        $authUser = auth()->getProvider()->findById($userId);

        if ($authUser !== null && ($authUser->inGroup('chairperson') || $authUser->inGroup('dean'))) {
            return;
        }

        $user = db_connect()->table('users')->select('department_id')->where('id', $userId)->get()->getRowArray();

        $update = ['sub_department_id' => $subDeptId];

        // Keep the college-level department_id consistent with the new
        // primary's own college, mirroring how chairperson/faculty
        // assignment already sets both together elsewhere (e.g.
        // Admin\DepartmentController::addFaculty()).
        $department = (new DepartmentModel())->find($subDeptId);

        if ($department !== null) {
            $update['department_id'] = $department['college_id'];
        }

        db_connect()->table('users')->where('id', $userId)->update($update);
    }
}
