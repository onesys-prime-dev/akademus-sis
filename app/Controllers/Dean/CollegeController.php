<?php

namespace App\Controllers\Dean;

use App\Controllers\BaseController;
use App\Libraries\DeanPortal;
use App\Libraries\SchedulingAuthorization;
use App\Models\AcademicYearModel;
use App\Models\AuditLogModel;
use App\Models\CollegeModel;
use App\Models\DepartmentModel;
use App\Models\FacultyAssignmentModel;
use App\Models\FacultyDepartmentModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;

/**
 * "My College" — the Dean's own-college counterpart to Admin\CollegeController
 * and Admin\DepartmentController, scoped to only the college(s) this dean is
 * authorized for (authorizedDepartmentIds(): their own primary college plus
 * any delegated ones — same authorization SchedulingAuthorization already
 * gives ChairpersonController/TeachingLoads one level down).
 *
 * Deliberately NOT the full admin toolkit: a dean can view their college's
 * departments/faculty/students, assign/reassign department chairpersons, add
 * departments, and edit college details — but can't create/delete colleges,
 * hire/fire faculty directly, add/edit programs, or transfer anything between
 * colleges. Those stay exclusively Admin's (Admin\CollegeController /
 * Admin\DepartmentController).
 */
class CollegeController extends BaseController
{
    /** @return list<int> every college_id this dean may view/manage */
    private function authorizedColleges(): array
    {
        return (new SchedulingAuthorization())->authorizedDepartmentIds((int) auth()->id());
    }

    /** 404s unless $collegeId is one this dean is authorized for. */
    private function requireCollege(int $collegeId): array
    {
        if (! in_array($collegeId, $this->authorizedColleges(), true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $college = (new CollegeModel())->find($collegeId);

        if ($college === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $college;
    }

    /** The department row, 404ing unless its college is one this dean may manage. */
    private function requireDepartment(int $deptId): array
    {
        $department = (new DepartmentModel())->find($deptId);

        if ($department === null || ! in_array((int) $department['college_id'], $this->authorizedColleges(), true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $department;
    }

    /**
     * Most deans head exactly one college — straight to it. A dean
     * delegated extra colleges (department_deans) sees a chooser instead;
     * one with none assigned sees the same "no college" notice the
     * dashboard already shows.
     */
    public function index()
    {
        $ids = $this->authorizedColleges();

        if (count($ids) === 1) {
            return redirect()->to('/dean/college/' . $ids[0]);
        }

        $colleges = $ids === [] ? [] : (new CollegeModel())->whereIn('college_id', $ids)->orderBy('name')->findAll();
        $db       = db_connect();

        foreach ($colleges as &$c) {
            $c['dept_count'] = $db->table('departments')->where('college_id', $c['college_id'])->countAllResults();
        }
        unset($c);

        return view('dean/college/index', [
            'pageTitle' => 'My Colleges',
            'colleges'  => $colleges,
        ] + DeanPortal::shell('college'));
    }

    /**
     * Read-only, college-wide: every plotted class meeting and every
     * faculty member's total teaching load, across every department this
     * dean is authorized for — Chairperson's own Schedule Plotting grid
     * one level up, but deliberately without any of its editing/drag-drop
     * powers (no assign/move/room-change actions here at all; a dean
     * inspects, a chairperson plots). Selectable term defaults to whichever
     * is currently active.
     */
    public function scheduleOverview()
    {
        $collegeIds = $this->authorizedColleges();

        $years = (new AcademicYearModel())->orderBy('is_active', 'DESC')->orderBy('label', 'DESC')->orderBy('semester', 'DESC')->findAll();
        $terms = array_map(static fn (array $y): string => AcademicYearModel::format($y['label'], $y['semester']), $years);

        $requested    = (string) $this->request->getGet('academic_year');
        $academicYear = $requested !== '' && in_array($requested, $terms, true) ? $requested : ((new AcademicYearModel())->activeFormatted() ?? ($terms[0] ?? null));

        if ($collegeIds === [] || $academicYear === null) {
            return view('dean/college/schedule_overview', [
                'pageTitle'    => 'Schedule & Load Oversight',
                'terms'        => $terms,
                'academicYear' => $academicYear,
                'departments'  => [],
                'faculty'      => [],
            ] + DeanPortal::shell('schedule-overview'));
        }

        $deptRows = (new DepartmentModel())->whereIn('college_id', $collegeIds)->orderBy('name')->findAll();
        $collegeModel = new CollegeModel();

        $programsByDept = [];
        $allPrograms    = [];

        foreach ($deptRows as $dept) {
            $programs = $collegeModel->programsOfSubDept((int) $dept['dept_id']);
            $programsByDept[(int) $dept['dept_id']] = $programs;
            $allPrograms = array_merge($allPrograms, $programs);
        }

        $allPrograms = array_values(array_unique($allPrograms));

        $scheduleRows = $allPrograms === [] ? [] : db_connect()->table('plotted_schedules')
            ->whereIn('program', $allPrograms)
            ->where('academic_year', $academicYear)
            ->orderBy('program')->orderBy('year_level')->orderBy('section')->orderBy('day')->orderBy('start_time')
            ->get()
            ->getResultArray();

        $rowsByProgram = [];

        foreach ($scheduleRows as $row) {
            $rowsByProgram[$row['program']][] = $row;
        }

        $departments = [];

        foreach ($deptRows as $dept) {
            $rows = [];

            foreach ($programsByDept[(int) $dept['dept_id']] as $program) {
                $rows = array_merge($rows, $rowsByProgram[$program] ?? []);
            }

            $departments[] = [
                'dept_id' => (int) $dept['dept_id'],
                'name'    => $dept['name'],
                'code'    => $dept['code'],
                'rows'    => $rows,
            ];
        }

        // Faculty load summary: every faculty member affiliated with any
        // department in this college (primary or secondary — same pool
        // addFacultyAccess() already draws from), their total load this
        // term against the system-wide cap.
        $facultyIds = [];

        foreach ($deptRows as $dept) {
            $facultyIds = array_merge($facultyIds, (new FacultyDepartmentModel())->userIdsForDepartment((int) $dept['dept_id']));
        }

        $facultyIds = array_values(array_unique($facultyIds));
        $cap        = (float) (setting('Academic.maxFacultyUnits') ?? 24);
        $faculty    = [];

        if ($facultyIds !== []) {
            $rows = db_connect()->table('users u')
                ->select('u.id, u.username, u.photo_mime')
                ->whereIn('u.id', $facultyIds)
                ->where('u.deleted_at', null)
                ->orderBy('u.username')
                ->get()
                ->getResultArray();

            $assignmentModel = new FacultyAssignmentModel();

            foreach ($rows as $row) {
                $units = $assignmentModel->totalLoadUnits((int) $row['id'], $academicYear);

                $faculty[] = [
                    'id'         => (int) $row['id'],
                    'username'   => $row['username'],
                    'photo_mime' => $row['photo_mime'] ?? null,
                    'units'      => $units,
                    'cap'        => $cap,
                    'over_cap'   => $units > $cap,
                ];
            }

            usort($faculty, static fn (array $a, array $b): int => $b['units'] <=> $a['units']);
        }

        return view('dean/college/schedule_overview', [
            'pageTitle'    => 'Schedule & Load Oversight',
            'terms'        => $terms,
            'academicYear' => $academicYear,
            'departments'  => $departments,
            'faculty'      => $faculty,
        ] + DeanPortal::shell('schedule-overview'));
    }

    public function show($id)
    {
        $college = $this->requireCollege((int) $id);

        $subDepartments = (new DepartmentModel())->where('college_id', $id)->orderBy('name')->findAll();
        $db             = db_connect();

        foreach ($subDepartments as &$dept) {
            $dept['chair']         = $this->chairOf((int) $dept['dept_id']);
            $dept['faculty_count'] = $this->countInGroupBySubDept((int) $dept['dept_id'], 'faculty');
            $dept['program_count'] = $db->table('programs')->where('department_id', $dept['dept_id'])->countAllResults();
        }
        unset($dept);

        return view('dean/college/show', [
            'pageTitle'      => $college['name'],
            'college'        => $college,
            'subDepartments' => $subDepartments,
            'facultyCount'   => $this->countInGroup((int) $id, 'faculty'),
            'studentCount'   => $this->countInGroup((int) $id, 'student'),
        ] + DeanPortal::shell('college'));
    }

    /**
     * College code is intentionally NOT editable here — it's an
     * institution-wide identifier other records may reference by code
     * elsewhere, so changing it stays Admin-only (Admin\CollegeController
     * still owns code + delete + dean (re)assignment for this same row).
     */
    public function update($id)
    {
        $college = $this->requireCollege((int) $id);

        $rules = [
            'name'             => 'required|max_length[100]',
            'location'         => 'permit_empty|max_length[150]',
            'established_year' => 'permit_empty|integer',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $newValues = [
            'name'             => $this->request->getPost('name'),
            'location'         => $this->request->getPost('location') ?: null,
            'established_year' => $this->request->getPost('established_year') ?: null,
        ];

        (new CollegeModel())->update($id, $newValues);

        (new AuditLogModel())->record(
            'college.updated',
            'college',
            $id,
            ['name' => $college['name'], 'location' => $college['location'] ?? null, 'established_year' => $college['established_year'] ?? null],
            $newValues,
            null,
            (int) auth()->id(),
            'dean'
        );

        return redirect()->to("/dean/college/{$id}")->with('message', 'College details updated.');
    }

    public function storeSubDepartment($id)
    {
        $this->requireCollege((int) $id);

        $rules = [
            'dept_code' => 'required|max_length[20]',
            'dept_name' => 'required|max_length[150]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $code = strtoupper(trim($this->request->getPost('dept_code')));
        $name = trim($this->request->getPost('dept_name'));

        $deptModel = new DepartmentModel();

        if ($deptModel->where('college_id', $id)->where('code', $code)->countAllResults() > 0) {
            return redirect()->back()->withInput()->with('errors', ['dept_code' => "Department code \"{$code}\" is already used in this College."]);
        }

        if ($deptModel->where('college_id', $id)->where('name', $name)->countAllResults() > 0) {
            return redirect()->back()->withInput()->with('errors', ['dept_name' => "A Department named \"{$name}\" already exists in this College."]);
        }

        $deptModel->insert([
            'college_id' => $id,
            'code'       => $code,
            'name'       => $name,
        ]);
        $insertId = db_connect()->insertID();

        (new AuditLogModel())->record(
            'department.created',
            'sub_department',
            $insertId,
            null,
            ['college_id' => $id, 'code' => $code, 'name' => $name],
            null,
            (int) auth()->id(),
            'dean'
        );

        return redirect()->to("/dean/college/{$id}")->with('message', 'Department added.');
    }

    public function department($deptId)
    {
        $department = $this->requireDepartment((int) $deptId);
        $college    = (new CollegeModel())->find($department['college_id']);

        $department['chair']  = $this->chairOf((int) $deptId);
        $department['chairs'] = $this->allChairsOf((int) $deptId);

        $programs       = db_connect()->table('programs')->where('department_id', $deptId)->orderBy('program_name')->get()->getResultArray();
        $facultyMembers = $this->facultyMembersOf((int) $deptId);

        $collegeDeptIds = array_column(
            (new DepartmentModel())->where('college_id', $department['college_id'])->findAll(),
            'dept_id'
        );

        $myId              = (int) auth()->id();
        $myAffiliatedDepts = array_column((new FacultyDepartmentModel())->departmentsForFacultyBatch([$myId])[$myId] ?? [], 'sub_dept_id');

        return view('dean/college/department', [
            'pageTitle'        => $department['name'],
            'college'          => $college,
            'department'       => $department,
            'programs'         => $programs,
            'facultyMembers'   => $facultyMembers,
            'facultyCount'     => count($facultyMembers),
            'studentCount'     => $this->countInGroupBySubDept((int) $deptId, 'student'),
            'staffCandidates'  => $this->staffCandidates((int) $deptId, array_map('intval', $collegeDeptIds)),
            // "Also teach" self-service (see addFacultyAccess()) — lets a
            // dean become an assignable instructor in one of their own
            // college's departments, the same gap this fixes for chairpersons.
            'deanAlreadyFaculty' => in_array((int) $deptId, $myAffiliatedDepts, true),
        ] + DeanPortal::shell('college'));
    }

    /**
     * Self-service: marks either this dean, or an existing faculty/
     * chairperson account already in their college (same pool as
     * storeChair()'s staffCandidates()), as faculty of this specific
     * department — granting both the Shield 'faculty' group and a
     * faculty_departments affiliation. Never a brand-new account; that
     * stays Admin's via Add Faculty on Admin\DepartmentController.
     */
    public function addFacultyAccess($deptId)
    {
        $department = $this->requireDepartment((int) $deptId);

        $myId   = (int) auth()->id();
        $userId = (int) ($this->request->getPost('user_id') ?: $myId);

        if ($userId !== $myId) {
            $collegeDeptIds = array_map('intval', array_column(
                (new DepartmentModel())->where('college_id', $department['college_id'])->findAll(),
                'dept_id'
            ));

            $eligible = in_array($userId, array_column($this->staffCandidates((int) $deptId, $collegeDeptIds), 'id'), true);

            if (! $eligible) {
                return redirect()->back()->with('errors', ['That account is not eligible — only yourself or an existing faculty/chairperson account in your college can be added this way.']);
            }
        }

        $users = auth()->getProvider();
        $user  = $users->findById($userId);

        if ($user === null || ! $user->active) {
            return redirect()->back()->with('errors', ['Selected account not found or inactive.']);
        }

        if (! $user->inGroup('faculty')) {
            $user->addGroup('faculty');
        }

        // FacultyDepartmentModel::syncPrimaryToUser() itself now skips any
        // chairperson/dean account, so this can never overwrite the
        // caller's (or target's) own leadership identity — see that
        // method's docblock.
        (new FacultyDepartmentModel())->addAffiliation($userId, (int) $deptId, false, $myId, 'dean');

        $message = $userId === $myId
            ? "You can now be assigned to teach subjects in {$department['name']}."
            : "{$user->username} can now be assigned to teach subjects in {$department['name']}.";

        return redirect()->to("/dean/college/departments/{$deptId}")->with('message', $message);
    }

    /**
     * Removes a faculty affiliation this feature (or its Chairperson
     * counterpart) granted. For the account's OWN affiliation, this fully
     * retracts faculty status even if it's their only/primary one — "stop
     * being faculty entirely" is a reasonable self-service action. For
     * someone ELSE's, only a secondary affiliation may be removed this way
     * (FacultyDepartmentModel::removeAffiliation() itself refuses to drop
     * a primary) — pulling a real faculty member's home department out
     * from under them stays Admin's call, via Admin\DepartmentController.
     */
    public function removeFacultyAccess($deptId)
    {
        $this->requireDepartment((int) $deptId);

        $myId   = (int) auth()->id();
        $userId = (int) ($this->request->getPost('user_id') ?: $myId);

        $fd  = new FacultyDepartmentModel();
        $all = $fd->departmentsForFaculty($userId);
        $row = null;

        foreach ($all as $aff) {
            if ($aff['sub_dept_id'] === (int) $deptId) {
                $row = $aff;
                break;
            }
        }

        if ($row === null) {
            return redirect()->back()->with('errors', ['That faculty affiliation was not found.']);
        }

        if ($userId === $myId && $row['is_primary'] && count($all) <= 1) {
            // No other affiliation to fall back to — this is their only
            // one, so remove it outright rather than through
            // removeAffiliation()'s "set a different primary first" guard
            // (which exists for a real faculty member who must always keep
            // exactly one; it doesn't apply to fully opting out).
            $fd->where('user_id', $userId)->where('department_id', $deptId)->where('status', 'active')->delete();

            $users = auth()->getProvider();
            $user  = $users->findById($userId);

            if ($user !== null && $user->inGroup('faculty')) {
                $user->removeGroup('faculty');
            }

            (new AuditLogModel())->record(
                'faculty_department.removed',
                'faculty_department',
                $deptId,
                $row,
                null,
                'Last remaining affiliation, opted out entirely',
                $myId,
                'dean'
            );
        } else {
            $result = $fd->removeAffiliation($userId, (int) $deptId, $myId, 'dean');

            if (! $result['ok']) {
                return redirect()->back()->with('errors', [$result['error']]);
            }
        }

        return redirect()->to("/dean/college/departments/{$deptId}")->with('message', 'Faculty access removed.');
    }

    public function storeChair($id)
    {
        $department = $this->requireDepartment((int) $id);

        $mode           = (string) ($this->request->getPost('chair_mode') ?? '');
        $existingUserId = (int) ($this->request->getPost('existing_user_id') ?? 0);

        if ($mode === 'existing' || ($mode === '' && $existingUserId > 0)) {
            return $this->assignExistingChair((int) $id, $department, $existingUserId);
        }

        $rules = [
            'username' => 'required|max_length[100]',
            'email'    => 'required|valid_email',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $username = $this->request->getPost('username');
        $email    = $this->request->getPost('email');

        $users        = auth()->getProvider();
        $existing     = $users->findByCredentials(['email' => $email]);
        $tempPassword = null;

        $usernameTaken = db_connect()->table('users')
            ->where('username', $username)
            ->where('id !=', $existing->id ?? 0)
            ->countAllResults() > 0;

        if ($usernameTaken) {
            return redirect()->back()->withInput()->with('errors', ['username' => 'An account with that name already exists.']);
        }

        if ($existing) {
            $user            = $existing;
            $user->username  = $username;
        } else {
            $tempPassword = bin2hex(random_bytes(6));
            $user         = new User([
                'username' => $username,
                'email'    => $email,
                'password' => $tempPassword,
            ]);
        }

        $users->save($user);
        $user = $users->findById($existing ? $existing->id : $users->getInsertID());

        if (! $user->inGroup('chairperson')) {
            $user->addGroup('chairperson');
        }

        $db = db_connect();
        $db->transStart();
        (new DepartmentModel())->lockForUpdate((int) $id);
        $this->clearDepartmentChair((int) $id, $user->id);

        $db->table('users')
            ->where('id', $user->id)
            ->update([
                'sub_department_id' => $id,
                'department_id'     => $department['college_id'],
            ]);

        $db->transComplete();

        (new AuditLogModel())->record(
            'department.chair_assigned',
            'sub_department',
            $id,
            null,
            ['user_id' => $user->id, 'username' => $username],
            null,
            (int) auth()->id(),
            'dean'
        );

        $message = "{$username} assigned as chairperson of {$department['name']}.";

        if ($tempPassword) {
            $message .= " Temporary password: {$tempPassword} (share this with them — it won't be shown again).";
        }

        return redirect()->to("/dean/college/departments/{$id}")->with('message', $message);
    }

    /**
     * Assigns an already-existing user as chairperson — mirrors
     * Admin\DepartmentController::assignExistingChair() exactly, except the
     * candidate must also appear in this dean's own staffCandidates() pool
     * (faculty/chairperson affiliated with a department under this dean's
     * college), not merely "any active faculty/chairperson account
     * institution-wide" — a hand-crafted POST naming someone outside the
     * dean's own college is rejected rather than silently granted.
     */
    private function assignExistingChair(int $id, array $department, int $userId)
    {
        if ($userId <= 0) {
            return redirect()->back()->withInput()->with('errors', ['Choose a staff member to assign as chairperson.']);
        }

        $collegeDeptIds = array_map('intval', array_column(
            (new DepartmentModel())->where('college_id', $department['college_id'])->findAll(),
            'dept_id'
        ));

        $eligibleIds = array_column($this->staffCandidates($id, $collegeDeptIds), 'id');

        if (! in_array($userId, $eligibleIds, true)) {
            return redirect()->back()->withInput()->with('errors', ['That account is not eligible — only faculty and chairpersons already in your college can be assigned. Pick someone from the list, or create a new account.']);
        }

        $users = auth()->getProvider();
        $user  = $users->findById($userId);

        if ($user === null) {
            return redirect()->back()->withInput()->with('errors', ['Selected user not found.']);
        }

        if (! $user->inGroup('chairperson')) {
            $user->addGroup('chairperson');
        }

        $db = db_connect();
        $db->transStart();
        (new DepartmentModel())->lockForUpdate($id);

        $this->clearDepartmentChair($id, $userId);

        $currentSubDept = $db->table('users')->select('sub_department_id')->where('id', $user->id)->get()->getRowArray()['sub_department_id'] ?? null;

        if ($currentSubDept === null || (int) $currentSubDept === $id) {
            $db->table('users')
                ->where('id', $user->id)
                ->update([
                    'sub_department_id' => $id,
                    'department_id'     => $department['college_id'],
                ]);

            $message = "{$user->username} assigned as chairperson of {$department['name']}.";
        } else {
            $alreadyDelegated = $db->table('department_schedulers')
                ->where('department_id', $id)
                ->where('user_id', $user->id)
                ->countAllResults() > 0;

            if (! $alreadyDelegated) {
                $db->table('department_schedulers')->insert([
                    'department_id' => $id,
                    'user_id'       => $user->id,
                    'created_at'    => date('Y-m-d H:i:s'),
                ]);
            }

            $message = "{$user->username} is already chairperson of another department, so they weren't moved — they've been granted additional chairperson access to {$department['name']} as well. Both departments remain under their management.";
        }

        $db->transComplete();

        (new AuditLogModel())->record(
            'department.chair_assigned',
            'sub_department',
            $id,
            null,
            ['user_id' => $user->id, 'username' => $user->username],
            null,
            (int) auth()->id(),
            'dean'
        );

        return redirect()->to("/dean/college/departments/{$id}")->with('message', $message);
    }

    public function removeChair($id, $userId)
    {
        $department = $this->requireDepartment((int) $id);

        $users = auth()->getProvider();
        $user  = $users->find($userId);

        if (! $user) {
            throw PageNotFoundException::forPageNotFound();
        }

        $db = db_connect();

        if ((int) $user->sub_department_id === (int) $id) {
            $db->table('users')->where('id', $user->id)->update(['sub_department_id' => null]);
        } else {
            $delegated = $db->table('department_schedulers')
                ->where('department_id', $id)
                ->where('user_id', $userId)
                ->countAllResults();

            if ($delegated === 0) {
                return redirect()
                    ->to("/dean/college/departments/{$id}")
                    ->with('errors', ['chair' => "{$user->username} isn't currently chairing {$department['name']} (primary or delegated) — nothing to remove."]);
            }

            $db->table('department_schedulers')
                ->where('department_id', $id)
                ->where('user_id', $userId)
                ->delete();
        }

        (new AuditLogModel())->record(
            'department.chair_removed',
            'sub_department',
            $id,
            ['user_id' => $user->id, 'username' => $user->username],
            null,
            null,
            (int) auth()->id(),
            'dean'
        );

        return redirect()->to("/dean/college/departments/{$id}")->with('message', "{$user->username} removed as chairperson of {$department['name']}.");
    }

    /**
     * Clears whoever currently holds this department's chair slot — mirrors
     * Admin\DepartmentController::clearDepartmentChair() exactly (a
     * department has exactly one primary chairperson at a time).
     */
    private function clearDepartmentChair(int $subDeptId, ?int $exceptUserId = null): void
    {
        $db = db_connect();

        $primaryIds = $db->table('users u')
            ->select('u.id')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'chairperson')
            ->where('u.sub_department_id', $subDeptId)
            ->get()
            ->getResultArray();

        foreach ($primaryIds as $row) {
            if ($exceptUserId !== null && (int) $row['id'] === $exceptUserId) {
                continue;
            }

            $db->table('users')->where('id', $row['id'])->update(['sub_department_id' => null]);
        }

        $delegated = $db->table('department_schedulers')->where('department_id', $subDeptId);

        if ($exceptUserId !== null) {
            $delegated->where('user_id !=', $exceptUserId);
        }

        $delegated->delete();
    }

    private function chairOf(int $subDeptId): ?array
    {
        $primary = db_connect()->table('users u')
            ->select('u.id, u.username, i.secret as email')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'")
            ->where('g.group', 'chairperson')
            ->where('u.sub_department_id', $subDeptId)
            ->where('u.deleted_at', null)
            ->get()
            ->getRowArray();

        if ($primary !== null) {
            return $primary;
        }

        return db_connect()->table('users u')
            ->select('u.id, u.username, i.secret as email')
            ->join('department_schedulers sds', 'sds.user_id = u.id')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'", 'left')
            ->where('sds.department_id', $subDeptId)
            ->where('u.deleted_at', null)
            ->get()
            ->getRowArray();
    }

    /** @return list<array{id:int, username:string, email:?string, is_primary:bool}> */
    private function allChairsOf(int $subDeptId): array
    {
        $primary = db_connect()->table('users u')
            ->select('u.id, u.username, i.secret as email')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'", 'left')
            ->where('g.group', 'chairperson')
            ->where('u.sub_department_id', $subDeptId)
            ->where('u.deleted_at', null)
            ->get()
            ->getResultArray();

        $delegated = db_connect()->table('users u')
            ->select('u.id, u.username, i.secret as email')
            ->join('department_schedulers sds', 'sds.user_id = u.id')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'", 'left')
            ->where('sds.department_id', $subDeptId)
            ->where('u.deleted_at', null)
            ->get()
            ->getResultArray();

        $primaryIds = array_map(static fn (array $row) => (int) $row['id'], $primary);
        $all        = array_map(static fn (array $row) => $row + ['is_primary' => true], $primary);

        foreach ($delegated as $row) {
            if (! in_array((int) $row['id'], $primaryIds, true)) {
                $all[] = $row + ['is_primary' => false];
            }
        }

        return $all;
    }

    /** Every faculty member affiliated (primary or secondary) with this department — read-only roster, mirrors Admin\DepartmentController::facultyMembersOf(). */
    private function facultyMembersOf(int $subDeptId): array
    {
        $affiliations = new FacultyDepartmentModel();
        $userIds      = $affiliations->userIdsForDepartment($subDeptId);

        if ($userIds === []) {
            return [];
        }

        $rows = db_connect()->table('users u')
            ->select('u.id, u.username, u.active, u.employment_status, u.photo_mime, i.secret as email')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'", 'left')
            ->where('g.group', 'faculty')
            ->whereIn('u.id', $userIds)
            ->where('u.deleted_at', null)
            ->orderBy('u.username')
            ->get()
            ->getResultArray();

        $allAffiliationsByUser = $affiliations->departmentsForFacultyBatch(array_map(static fn (array $r) => (int) $r['id'], $rows));

        foreach ($rows as &$row) {
            $userId = (int) $row['id'];
            $own    = $allAffiliationsByUser[$userId] ?? [];

            $row['is_primary_here'] = false;
            $row['affiliations']    = $own;

            foreach ($own as $aff) {
                if ($aff['sub_dept_id'] === $subDeptId && $aff['is_primary']) {
                    $row['is_primary_here'] = true;
                }
            }
        }
        unset($row);

        return $rows;
    }

    private function countInGroup(int $collegeId, string $group): int
    {
        return db_connect()->table('users u')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', $group)
            ->where('u.department_id', $collegeId)
            ->where('u.deleted_at', null)
            ->countAllResults();
    }

    private function countInGroupBySubDept(int $subDeptId, string $group): int
    {
        return db_connect()->table('users u')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', $group)
            ->where('u.sub_department_id', $subDeptId)
            ->where('u.deleted_at', null)
            ->countAllResults();
    }

    /**
     * Candidate pool for the chairperson picker on one department: every
     * faculty/chairperson account affiliated with ANY department under this
     * dean's own college (not just the one being assigned — a dean may want
     * to move someone from one of their departments to chair another), plus
     * whoever already chairs this specific one. Never institution-wide.
     *
     * @return list<array{id:int, username:string, email:?string, roles:list<string>, chair_of:list<string>, is_current:bool, photo_mime:?string}>
     */
    private function staffCandidates(int $subDeptId, array $collegeDeptIds): array
    {
        $fd            = new FacultyDepartmentModel();
        $affiliatedIds = [];

        foreach ($collegeDeptIds as $deptId) {
            $affiliatedIds = array_merge($affiliatedIds, $fd->userIdsForDepartment($deptId));
        }

        $currentChairs   = $this->allChairsOf($subDeptId);
        $currentChairIds = array_map(static fn (array $c): int => (int) $c['id'], $currentChairs);

        $ids = array_values(array_unique(array_merge($affiliatedIds, $currentChairIds)));

        if ($ids === []) {
            return [];
        }

        $db = db_connect();

        $rows = $db->table('users u')
            ->select('u.id, u.username, u.photo_mime, i.secret AS email')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'", 'left')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->whereIn('g.group', ['faculty', 'chairperson'])
            ->whereIn('u.id', $ids)
            ->where('u.deleted_at', null)
            ->where('u.active', 1)
            ->distinct()
            ->orderBy('u.username', 'ASC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $rolesByUser = [];

        foreach ($db->table('auth_groups_users')->select('user_id, `group`')->whereIn('user_id', $ids)->get()->getResultArray() as $g) {
            $rolesByUser[(int) $g['user_id']][] = (string) $g['group'];
        }

        $department   = (new DepartmentModel())->find($subDeptId);
        $departmentName = $department['name'] ?? '';

        $candidates = [];

        foreach ($rows as $row) {
            $userId    = (int) $row['id'];
            $roles     = array_values(array_unique($rolesByUser[$userId] ?? []));
            $isCurrent = in_array($userId, $currentChairIds, true);

            $candidates[] = [
                'id'         => $userId,
                'username'   => (string) $row['username'],
                'email'      => $row['email'] !== null ? (string) $row['email'] : null,
                'roles'      => $roles,
                'chair_of'   => $isCurrent ? [$departmentName] : [],
                'is_current' => $isCurrent,
                'photo_mime' => $row['photo_mime'] ?? null,
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            $aChair = in_array('chairperson', $a['roles'], true);
            $bChair = in_array('chairperson', $b['roles'], true);

            if ($aChair !== $bChair) {
                return $aChair ? -1 : 1;
            }

            return strcasecmp($a['username'], $b['username']);
        });

        return $candidates;
    }
}
