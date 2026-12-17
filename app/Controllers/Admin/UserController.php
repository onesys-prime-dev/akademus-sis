<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AcademicYearModel;
use App\Models\AuditLogModel;
use App\Models\CollegeModel;
use App\Models\CurriculumModel;
use App\Models\DepartmentModel;
use App\Models\EnrollmentModel;
use App\Models\NotificationModel;
use App\Models\SectionModel;
use App\Models\StudentModel;
use App\Services\TuitionAssessmentService;
use CodeIgniter\Shield\Entities\User;

class UserController extends BaseController
{
    protected CollegeModel $collegeModel;

    private const ROLES = ['admin', 'registrar', 'dean', 'chairperson', 'faculty', 'student'];

    /** Chairpersons are assigned via a specific Department (see Admin\DepartmentController::storeChair). */
    private const CREATABLE_ROLES = ['admin', 'registrar', 'dean', 'faculty', 'student'];

    public function __construct()
    {
        $this->collegeModel = new CollegeModel();
    }

    public function index()
    {
        $roleFilter = $this->request->getGet('role') ?: 'all';
        $search     = trim((string) $this->request->getGet('q'));

        $builder = db_connect()->table('users u')
            ->select('u.id, u.username, u.photo_mime, i.secret as email, u.active, u.department_id, u.section_id, u.employment_status, g.group, d.code as dept_code, d.name as dept_name,
                      s.student_number, s.date_of_birth, s.gender, s.home_address, s.city, s.emergency_contact_name, s.emergency_contact_number')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->join('colleges d', 'd.college_id = u.department_id', 'left')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'", 'left')
            ->join('students s', 's.user_id = u.id', 'left')
            ->where('u.deleted_at', null)
            ->orderBy('u.username', 'asc');

        if ($roleFilter !== 'all') {
            $builder->where('g.group', $roleFilter);
        } else {
            $builder->whereIn('g.group', self::ROLES);
        }

        if ($search !== '') {
            $builder->groupStart()
                ->like('u.username', $search)
                ->orLike('i.secret', $search)
                ->orLike('s.student_number', $search)
            ->groupEnd();
        }

        $allUsers = $builder->get()->getResultArray();

        $perPage    = 20;
        $totalUsers = count($allUsers);
        $totalPages = max(1, (int) ceil($totalUsers / $perPage));
        $page       = (int) ($this->request->getGet('page') ?: 1);
        $page       = max(1, min($page, $totalPages));
        $users      = array_slice($allUsers, ($page - 1) * $perPage, $perPage);

        $subDepartments = (new DepartmentModel())->where('is_active', 1)->orderBy('name')->findAll();
        $codeToSubDeptId = array_column($subDepartments, 'dept_id', 'code');

        // Sections carry a program DISPLAY NAME (string), not a sub-department
        // FK, and some programs are stored under a legacy display alias that
        // doesn't equal programs.program_name (see
        // CollegeModel::LEGACY_PROGRAM_NAMES) — resolve via
        // CollegeModel::programDept() rather than a raw SQL join, which
        // would silently drop those sections.
        //
        // Scoped to the currently active academic year/semester only — this
        // dropdown previously listed every section from every past and
        // future term (every prior Summer/2nd Semester cohort piling up
        // alongside this term's), since nothing filtered by academic_year.
        // A student should only ever be block-assigned into a section that
        // actually exists for the term that's live right now.
        //
        // Still includes whatever section_id any existing user (not just
        // this page's slice) is currently sitting in, even from an older
        // term — otherwise editing a student already assigned to a
        // since-closed term's section would silently blank out their real
        // department/year/section in the Edit modal (its id simply
        // wouldn't exist in the filtered list for the preselect lookup to find).
        $assignedSectionIds = array_values(array_unique(array_filter(array_map(
            static fn (array $u): ?int => $u['section_id'] !== null ? (int) $u['section_id'] : null,
            $allUsers
        ))));

        $activeTerm   = (new AcademicYearModel())->activeFormatted();
        $sectionModel = (new SectionModel())->orderBy('program')->orderBy('year_level')->orderBy('section');

        if ($activeTerm !== null) {
            // Sections are year-scoped now (no separate row per semester),
            // so "this term" means the active term's school year here.
            $sectionModel->groupStart()
                ->where('academic_year', AcademicYearModel::yearOnly($activeTerm))
                ->orWhereIn('section_id', $assignedSectionIds === [] ? [0] : $assignedSectionIds)
            ->groupEnd();
        } elseif ($assignedSectionIds !== []) {
            $sectionModel->whereIn('section_id', $assignedSectionIds);
        }

        $sections = array_map(
            static function (array $s) use ($codeToSubDeptId) {
                $code            = CollegeModel::programDept($s['program']);
                $s['sub_dept_id'] = $codeToSubDeptId[$code] ?? null;

                return $s;
            },
            ($activeTerm !== null || $assignedSectionIds !== []) ? $sectionModel->findAll() : []
        );

        $canManageAdmins = (bool) auth()->user()->can('users.manage-admins');
        $adminPresets    = [];

        if ($canManageAdmins) {
            foreach (config('AuthGroups')->presets['admin'] ?? [] as $slug => $preset) {
                $adminPresets[$slug] = ['label' => $preset['label']];
            }
        }

        return view('admin/users/index', [
            'pageTitle'       => 'User Accounts',
            'activeAdmin'     => 'users',
            'users'           => $users,
            'roleFilter'      => $roleFilter,
            'search'          => $search,
            'roles'           => self::ROLES,
            'departments'     => $this->collegeModel->findAll(),
            'subDepartments'  => $subDepartments,
            'sections'        => $sections,
            'page'            => $page,
            'totalPages'      => $totalPages,
            'totalUsers'      => $totalUsers,
            'perPage'         => $perPage,
            'canManageAdmins' => $canManageAdmins,
            'adminPresets'    => $adminPresets,
        ]);
    }

    public function store()
    {
        $rules = [
            'username'          => 'required|max_length[100]',
            'email'             => 'required|valid_email',
            'role'              => 'required|in_list[' . implode(',', self::CREATABLE_ROLES) . ']',
            'department_id'     => 'permit_empty|integer',
            'section_id'        => 'permit_empty|integer',
            'password'          => 'permit_empty|min_length[8]',
            'employment_status' => 'permit_empty|in_list[full_time,part_time]',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $username     = $this->request->getPost('username');
        $email        = $this->request->getPost('email');
        $role         = $this->request->getPost('role');

        // Creating an admin/superadmin account is admin-managing territory:
        // users.manage-admins is required on top of users.create. A new
        // admin's capability comes from a preset (the admin group matrix now
        // grants only admin.access), so the preset is resolved up front too —
        // a bad one must not leave a half-created admin with nothing.
        if (in_array($role, ['admin', 'superadmin'], true) && ! auth()->user()->can('users.manage-admins')) {
            return $this->denyAccess();
        }

        $adminPreset = null;

        if ($role === 'admin') {
            $adminPreset = $this->requestedAdminPreset();

            if ($adminPreset === null) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->with('errors', ['admin_preset' => 'Choose an access preset for the new admin account.']);
            }
        }

        $departmentId = in_array($role, ['admin', 'registrar'], true) ? null : $this->request->getPost('department_id');

        // The minimum student->cohort link (block enrollment reads this
        // server-side — see StudentEnrollment::enrollBlock).
        $sectionId = null;

        if ($role === 'student' && $this->request->getPost('section_id')) {
            $sectionId = (int) $this->request->getPost('section_id');

            if ((new SectionModel())->find($sectionId) === null) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->with('errors', ['section_id' => 'That section does not exist.']);
            }
        }

        $users = auth()->getProvider();

        if ($users->findByCredentials(['email' => $email])) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', ['email' => 'An account with that email already exists.']);
        }

        if (db_connect()->table('users')->where('username', $username)->countAllResults() > 0) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', ['username' => 'An account with that name already exists.']);
        }

        $tempPassword = (string) $this->request->getPost('password') ?: bin2hex(random_bytes(6));

        $user = new User([
            'username' => $username,
            'email'    => $email,
            'password' => $tempPassword,
        ]);

        $users->save($user);
        $user = $users->findById($users->getInsertID());
        $user->addGroup($role);

        if ($adminPreset !== null) {
            $this->syncAdminPreset($user, $adminPreset, []);
        }

        $employmentStatus = $role === 'faculty' ? ($this->request->getPost('employment_status') ?: null) : null;

        if ($departmentId || $sectionId || $employmentStatus) {
            db_connect()->table('users')
                ->where('id', $user->id)
                ->update(array_filter([
                    'department_id'     => $departmentId,
                    'section_id'        => $sectionId,
                    'employment_status' => $employmentStatus,
                ]));
        }

        // A student account is useless without its `students` row — every
        // other piece of the system (tuition assessment, the curriculum-
        // driven enlistment list, grades, dashboard counts) is keyed off
        // students.student_id/curriculum_id, none of which existed before
        // this: creating a student here only ever touched `users`. Mirrors
        // StudentModel::promoteFromApplicant()'s own program -> curriculum
        // resolution so both creation paths end up in the same shape.
        if ($role === 'student') {
            $section = $sectionId !== null ? (new SectionModel())->find($sectionId) : null;

            $programId = $section !== null
                ? ($section['program_id'] !== null ? (int) $section['program_id'] : CollegeModel::programIdOfName($section['program']))
                : null;

            $curriculumId = $programId !== null
                ? ((new CurriculumModel())->liveFor($programId)['curriculum_id'] ?? null)
                : null;

            $dateOfBirth = trim((string) $this->request->getPost('date_of_birth'));

            (new StudentModel())->insert([
                'user_id'                  => $user->id,
                // students.applicant_id is NOT NULL + UNIQUE, and this path
                // (unlike promoteFromApplicant()) has no real applicant
                // record to source one from. Leaving it unset let every row
                // default to '', which silently crashed (duplicate key) on
                // the SECOND admin-created student ever — the INSERT threw
                // after `users`/auth_identities had already been committed,
                // leaving a login-able account with no `students` row at
                // all: no tuition assessment, no schedule, nothing. $user->id
                // is already unique and immutable, so it can never collide.
                'applicant_id'              => 'ADMIN-' . $user->id,
                'student_number'           => (new StudentModel())->nextStudentNumber(),
                'program_id'               => $programId,
                'curriculum_id'            => $curriculumId,
                'admission_date'           => date('Y-m-d H:i:s'),
                'student_status'           => 'active',
                'date_of_birth'            => $dateOfBirth !== '' ? $dateOfBirth : null,
                'gender'                   => trim((string) $this->request->getPost('gender')) ?: null,
                'home_address'             => trim((string) $this->request->getPost('home_address')) ?: null,
                'city'                     => trim((string) $this->request->getPost('city')) ?: null,
                'emergency_contact_name'   => trim((string) $this->request->getPost('emergency_contact_name')) ?: null,
                'emergency_contact_number' => trim((string) $this->request->getPost('emergency_contact_number')) ?: null,
            ]);

            // recompute() was previously only ever triggered as a SIDE
            // EFFECT of an enrollment change (EnrollmentModel::enrollOne/
            // drop) — so a student with zero enrollments (no section yet,
            // or a section nothing's been plotted for) never got an
            // assessment row at all, not even an estimate. Calling it here
            // directly guarantees one exists from the moment the account
            // does: with no real enrollment yet it falls back to a
            // curriculum-based estimate (TuitionAssessmentService::
            // recompute()'s own fallback), which the enrollment call below
            // then supersedes with the real figure the moment it succeeds.
            $activeTerm = (new AcademicYearModel())->activeFormatted();

            if ($activeTerm !== null) {
                try {
                    $newStudent = (new StudentModel())->where('user_id', $user->id)->first();
                    (new TuitionAssessmentService())->recompute((int) $newStudent['student_id'], $activeTerm);
                } catch (\Throwable $e) {
                    log_message('error', '[Tuition] recompute failed for admin-created student ' . $user->id . ': ' . $e->getMessage());
                }
            }

            // Assigning a student straight to a section here (rather than
            // through the self-service Enlistment cart) is meant to drop
            // them directly into that cohort's classes — block-enroll them
            // into everything plotted for it now, same core logic the
            // student's own "Enroll Now" action uses. Best-effort: a
            // section with nothing plotted for it yet is a normal,
            // expected state (the chairperson hasn't scheduled it), not a
            // reason to fail account creation — but it DOES mean this
            // student has no real schedule yet, and their tuition figure
            // above (if any) is only a curriculum-based estimate, not a
            // final bill. Surfaced below so the admin isn't left thinking
            // the account is just broken when the student reports nothing
            // on their Schedule page.
            $enrollWarning = $section !== null
                ? $this->enrollWarningFor($username, (new EnrollmentModel())->enrollBlock($user->id, $sectionId))
                : "{$username} was created without a section, so they have no real schedule yet — their Tuition & Fees page shows a curriculum-based estimate until they're assigned one and enrolled.";
        }

        (new AuditLogModel())->record(
            'user.created',
            'user',
            $user->id,
            null,
            ['username' => $username, 'email' => $email, 'role' => $role],
            null,
            (int) auth()->id(),
            'admin'
        );

        $redirect = redirect()
            ->to('/admin/users')
            ->with('credential', [
                'heading'  => 'Account created',
                'username' => $username,
                'email'    => $email,
                'password' => $tempPassword,
            ]);

        return isset($enrollWarning) && $enrollWarning !== null
            ? $redirect->with('message', $enrollWarning)
            : $redirect;
    }

    /**
     * Builds a human warning from an EnrollmentModel::enrollBlock() result,
     * or null when it genuinely succeeded. enrollBlock() always returns
     * ok:true as its own outer result (even when every individual subject
     * failed to enroll, e.g. registration closed) — ok:false only covers
     * "section doesn't exist" / "nothing plotted yet". So this checks
     * enrolled/failed too, not just ok, otherwise a student who ended up
     * with zero real enrollments for some other per-subject reason would
     * get no warning at all.
     */
    private function enrollWarningFor(string $username, array $result): ?string
    {
        if (! $result['ok']) {
            return "{$username} was created. Their Tuition & Fees page shows a curriculum-based estimate for now, but they have no class schedule: {$result['error']} Use the Sync Enrollment action once this section's subjects are plotted.";
        }

        if (($result['enrolled'] ?? []) !== []) {
            return null;
        }

        $failed = $result['failed'] ?? [];

        // Re-running sync on a student already enrolled in everything their
        // section currently has plotted isn't a failure — enrollOne() just
        // reports each one as "Already enrolled", which should read as
        // "nothing to do", not as a warning.
        $alreadyEnrolled = $failed !== [] && array_reduce(
            $failed,
            static fn (bool $carry, array $f): bool => $carry && str_starts_with($f['error'], 'Already enrolled in'),
            true
        );

        if ($alreadyEnrolled) {
            return null;
        }

        $reason = $failed[0]['error'] ?? 'an unknown error';

        return "{$username} was created. Their Tuition & Fees page shows a curriculum-based estimate for now, but none of this section's classes could be enrolled yet: {$reason} Use the Sync Enrollment action to retry.";
    }

    /**
     * Re-runs block enrollment for a student already assigned to a
     * section — the only way to recover a student who was created before
     * their section had anything plotted (or whose enrollment otherwise
     * failed at creation time, see enrollWarningFor()). Plotting a section
     * later never retroactively enrolls students already assigned to it;
     * this is that missing retry, callable as many times as needed
     * (enrollOne() is idempotent — already-enrolled subjects are simply
     * skipped, not duplicated or errored loudly). A successful enrollment
     * recomputes tuition as a side effect (EnrollmentModel::enrollOne()),
     * so Sync Enrollment is also how a stuck "no tuition assessment yet"
     * account gets unstuck without recreating it.
     */
    public function syncEnrollment($id)
    {
        $user = auth()->getProvider()->findById($id);

        if ($user === null || ! $user->inGroup('student')) {
            return redirect()->back()->with('errors', ['That account is not a student.']);
        }

        $sectionId = db_connect()->table('users')->select('section_id')->where('id', $id)->get()->getRowArray()['section_id'] ?? null;

        if ($sectionId === null) {
            return redirect()->back()->with('errors', ["{$user->username} isn't assigned to a section yet — assign one via Edit first."]);
        }

        $result = (new EnrollmentModel())->enrollBlock((int) $id, (int) $sectionId);
        $warning = $this->enrollWarningFor($user->username, $result);

        if ($warning !== null) {
            return redirect()->back()->with('errors', [$warning]);
        }

        $count = count($result['enrolled']);

        $message = $count > 0
            ? "{$user->username} enrolled in {$count} subject" . ($count === 1 ? '' : 's') . ". Their tuition assessment and schedule are now up to date."
            : "{$user->username} is already enrolled in everything currently scheduled for their section — nothing new to add.";

        return redirect()->back()->with('message', $message);
    }

    /**
     * Edit an existing account's profile fields. Role can only move between
     * CREATABLE_ROLES — chairpersons stay locked to their department's own
     * assignment flow (Admin\DepartmentController::storeChair).
     */
    public function update($id)
    {
        $users = auth()->getProvider();
        $user  = $users->findById($id);

        if (! $user) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($this->blocksSuperadminTarget($user)) {
            return $this->denyAccess();
        }

        $rules = [
            'username'          => 'required|max_length[100]',
            'email'             => 'required|valid_email',
            'department_id'     => 'permit_empty|integer',
            'section_id'        => 'permit_empty|integer',
            'employment_status' => 'permit_empty|in_list[full_time,part_time]',
        ];

        $isChair = $user->inGroup('chairperson');

        if (! $isChair) {
            $rules['role'] = 'required|in_list[' . implode(',', self::CREATABLE_ROLES) . ']';
        }

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $username = $this->request->getPost('username');
        $email    = $this->request->getPost('email');

        $rawRole      = $this->request->getPost('role');
        $role         = $isChair ? null : (is_string($rawRole) ? $rawRole : '');
        $beforeGroups = $user->getGroups() ?? [];

        // Editing, or changing the role of, an admin/superadmin account is
        // admin-managing territory: users.manage-admins on top of users.edit.
        // Editing any other group only needs the base users.edit.
        if ($role !== null
            && (in_array($role, ['admin', 'superadmin'], true) || array_intersect($beforeGroups, ['admin', 'superadmin']) !== [])
            && ! auth()->user()->can('users.manage-admins')) {
            return $this->denyAccess();
        }

        // Promoting into the admin group lands the account with zero real
        // capability if the preset step is skipped (the admin matrix now
        // grants only admin.access) — same picker + cap as creation.
        $adminPreset = null;

        if ($role === 'admin' && $beforeGroups !== ['admin']) {
            $adminPreset = $this->requestedAdminPreset();

            if ($adminPreset === null) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->with('errors', ['admin_preset' => 'Choose an access preset for the promoted admin account.']);
            }
        }

        $emailTaken = db_connect()->table('auth_identities')
            ->where('type', 'email_password')
            ->where('secret', $email)
            ->where('user_id !=', $id)
            ->countAllResults() > 0;

        if ($emailTaken) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', ['email' => 'An account with that email already exists.']);
        }

        $usernameTaken = db_connect()->table('users')
            ->where('username', $username)
            ->where('id !=', $id)
            ->countAllResults() > 0;

        if ($usernameTaken) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', ['username' => 'An account with that name already exists.']);
        }

        $beforeProfile = ['username' => $user->username, 'email' => $user->email];

        $user->username = $username;
        $user->email    = $email;
        $users->save($user);

        if ($beforeProfile !== ['username' => $username, 'email' => $email]) {
            (new AuditLogModel())->record(
                'user.updated',
                'user',
                $id,
                $beforeProfile,
                ['username' => $username, 'email' => $email],
                null,
                (int) auth()->id(),
                'admin'
            );
        }

        if (! $isChair) {
            $departmentId = in_array($role, ['admin', 'registrar'], true) ? null : $this->request->getPost('department_id');
            $sectionId    = $role === 'student' ? $this->request->getPost('section_id') ?: null : null;

            if ($sectionId !== null && (new SectionModel())->find((int) $sectionId) === null) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->with('errors', ['section_id' => 'That section does not exist.']);
            }

            $user->syncGroups($role);

            if ($beforeGroups !== [$role]) {
                (new AuditLogModel())->record(
                    'user.role_changed',
                    'user',
                    $id,
                    ['groups' => $beforeGroups],
                    ['groups' => [$role]],
                    null,
                    (int) auth()->id(),
                    'admin'
                );
            }

            if ($adminPreset !== null) {
                $this->syncAdminPreset($user, $adminPreset, $user->getPermissions() ?? []);
            }

            $beforeAssignment = db_connect()->table('users')
                ->select('department_id, section_id, employment_status')
                ->where('id', $id)
                ->get()
                ->getRowArray();

            $employmentStatus = $role === 'faculty' ? ($this->request->getPost('employment_status') ?: null) : null;

            db_connect()->table('users')
                ->where('id', $id)
                ->update([
                    'department_id'     => $departmentId,
                    'section_id'        => $sectionId,
                    'employment_status' => $employmentStatus,
                ]);

            $afterAssignment = [
                'department_id'     => $departmentId,
                'section_id'        => $sectionId,
                'employment_status' => $employmentStatus,
            ];

            if ($beforeAssignment !== $afterAssignment) {
                (new AuditLogModel())->record(
                    'user.updated',
                    'user',
                    $id,
                    $beforeAssignment,
                    $afterAssignment,
                    null,
                    (int) auth()->id(),
                    'admin'
                );
            }

            if ($role === 'student') {
                $student = (new StudentModel())->where('user_id', $id)->first();

                if ($student !== null) {
                    $dateOfBirth = trim((string) $this->request->getPost('date_of_birth'));

                    $studentUpdate = [
                        'date_of_birth'            => $dateOfBirth !== '' ? $dateOfBirth : null,
                        'gender'                   => trim((string) $this->request->getPost('gender')) ?: null,
                        'home_address'             => trim((string) $this->request->getPost('home_address')) ?: null,
                        'city'                     => trim((string) $this->request->getPost('city')) ?: null,
                        'emergency_contact_name'   => trim((string) $this->request->getPost('emergency_contact_name')) ?: null,
                        'emergency_contact_number' => trim((string) $this->request->getPost('emergency_contact_number')) ?: null,
                    ];

                    // A section reassignment here can move a student to a
                    // DIFFERENT program (e.g. BSCS -> BSIT), same as store()
                    // resolves for a brand-new student. Without this, the
                    // row's program_id/curriculum_id silently goes stale:
                    // enrollOne()'s outsideCurriculum() check then rejects
                    // every one of the new section's subjects as "not part
                    // of your assigned curriculum" forever, since nothing
                    // else in the system ever re-derives these two columns.
                    $newSection = $sectionId !== null ? (new SectionModel())->find((int) $sectionId) : null;
                    $newProgramId = $newSection !== null
                        ? ($newSection['program_id'] !== null ? (int) $newSection['program_id'] : CollegeModel::programIdOfName($newSection['program']))
                        : null;

                    if ($newProgramId !== null && (int) $student['program_id'] !== $newProgramId) {
                        $studentUpdate['program_id']    = $newProgramId;
                        $studentUpdate['curriculum_id'] = (new CurriculumModel())->liveFor($newProgramId)['curriculum_id'] ?? null;
                    }

                    (new StudentModel())->update((int) $student['student_id'], $studentUpdate);
                }
            }
        }

        return redirect()
            ->to('/admin/users')
            ->with('message', "{$username}'s account updated.");
    }

    /**
     * Sets a fresh password for an account that forgot theirs — either a
     * specific one the admin types in, or an auto-generated one when the
     * field is left blank (same optional-password pattern as store()).
     * Shown once in the same reveal modal used at creation time.
     */
    public function resetPassword($id)
    {
        $users = auth()->getProvider();
        $user  = $users->findById($id);

        if (! $user) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($this->blocksSuperadminTarget($user)) {
            return $this->denyAccess();
        }

        $manualPassword = trim((string) $this->request->getPost('password'));

        $reopenModal = ['type' => 'reset-password', 'id' => (int) $id, 'username' => $user->username];

        if ($manualPassword !== '' && mb_strlen($manualPassword) < 8) {
            return redirect()->back()->with('errors', ['password' => 'Password must be at least 8 characters.'])->with('modal', $reopenModal);
        }

        $tempPassword    = $manualPassword !== '' ? $manualPassword : bin2hex(random_bytes(6));
        $user->password  = $tempPassword;

        try {
            $users->save($user);
        } catch (\Throwable $e) {
            log_message('error', 'Admin\UserController::resetPassword: failed to save user {id} — {message}', [
                'id'      => $id,
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()->with('errors', ['password' => 'That password was rejected. Use at least 8 characters that are not easy to guess.'])->with('modal', $reopenModal);
        }

        $email = db_connect()->table('auth_identities')
            ->where('user_id', $id)
            ->where('type', 'email_password')
            ->get()
            ->getRowArray()['secret'] ?? '';

        (new NotificationModel())->notify(
            (int) $id,
            'password_reset',
            'Your password was reset by an administrator. If you did not request this, contact the registrar immediately.',
            null
        );

        (new AuditLogModel())->record(
            'user.password_reset',
            'user',
            $id,
            null,
            null,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/users')
            ->with('credential', [
                'heading'  => 'Password reset',
                'username' => $user->username,
                'email'    => $email,
                'password' => $tempPassword,
            ]);
    }

    public function activate($id)
    {
        $users = auth()->getProvider();
        $user  = $users->findById($id);

        if (! $user) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($this->blocksSuperadminTarget($user)) {
            return $this->denyAccess();
        }

        $user->active = 1;
        $users->save($user);

        (new AuditLogModel())->record(
            'user.activated',
            'user',
            $id,
            ['active' => 0],
            ['active' => 1],
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/users')
            ->with('message', 'Account activated.');
    }

    public function deactivate($id)
    {
        $users = auth()->getProvider();
        $user  = $users->findById($id);

        if (! $user) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($this->blocksSuperadminTarget($user)) {
            return $this->denyAccess();
        }

        $user->active = 0;
        $users->save($user);

        (new AuditLogModel())->record(
            'user.deactivated',
            'user',
            $id,
            ['active' => 1],
            ['active' => 0],
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/users')
            ->with('message', 'Account deactivated.');
    }

    /**
     * ------------------------------------------------------------------
     * Admin access panel (presets + per-user permission overrides)
     * ------------------------------------------------------------------
     */

    /**
     * Permission keys the access panel manages for an admin account: the
     * union of every admin preset's list (insertion-ordered). The trimmed
     * admin group matrix grants none of these by default — they live on
     * the account itself via Shield's per-user permissions.
     *
     * @return list<string>
     */
    private function adminPermissionCatalog(): array
    {
        $keys = [];

        foreach (config('AuthGroups')->presets['admin'] ?? [] as $preset) {
            foreach ($preset['permissions'] as $permission) {
                $keys[$permission] = true;
            }
        }

        return array_keys($keys);
    }

    /**
     * The admin catalog filtered to what the acting account itself holds.
     * Every grantable list (panel checkboxes, preset application, creation,
     * promotion) is capped to this — no account can hand out, or enable
     * for another account, a permission it doesn't already hold itself.
     * `can()` consults the group matrix too, so a superadmin's wildcards
     * pass everything.
     *
     * @return list<string>
     */
    private function grantablePermissions(): array
    {
        $actor = auth()->user();

        return array_values(array_filter(
            $this->adminPermissionCatalog(),
            static fn (string $permission): bool => $actor->can($permission)
        ));
    }

    /**
     * @param array{label: string, permissions: list<string>} $preset
     *
     * @return list<string>
     */
    private function cappedPresetPermissions(array $preset): array
    {
        $actor = auth()->user();

        return array_values(array_filter(
            $preset['permissions'],
            static fn (string $permission): bool => $actor->can($permission)
        ));
    }

    /**
     * Resolves the `admin_preset` form field (defaulting to
     * full-administrator when absent, matching the picker's own default)
     * to its slug + config definition; null when the submitted slug isn't
     * a defined admin preset.
     *
     * @return array{slug: string, preset: array{label: string, permissions: list<string>}}|null
     */
    private function requestedAdminPreset(): ?array
    {
        $raw     = $this->request->getPost('admin_preset');
        $slug    = is_string($raw) ? trim($raw) : '';
        $presets = config('AuthGroups')->presets['admin'] ?? [];

        if ($slug === '') {
            $slug = 'full-administrator';
        }

        return isset($presets[$slug]) ? ['slug' => $slug, 'preset' => $presets[$slug]] : null;
    }

    /**
     * Applies a resolved admin preset to the user — capped to what the
     * acting account holds — via syncPermissions(), and records the
     * user.access_changed audit entry. One code path shared by creation
     * (store), promotion (update), and the panel's apply-preset action.
     *
     * @param array{slug: string, preset: array{label: string, permissions: list<string>}} $presetInfo
     * @param list<string>                                                                   $before
     */
    private function syncAdminPreset(User $user, array $presetInfo, array $before): void
    {
        $permissions = $this->cappedPresetPermissions($presetInfo['preset']);

        $user->syncPermissions(...$permissions);

        (new AuditLogModel())->record(
            'user.access_changed',
            'user',
            $user->id,
            ['permissions' => $before],
            ['permissions' => $permissions, 'preset' => $presetInfo['slug']],
            null,
            (int) auth()->id(),
            'admin'
        );
    }

    /**
     * Resolves the panel's target, enforcing its scope rules. The panel
     * only means something for an account whose ONLY group is admin: a
     * superadmin's access comes from the untouched group-matrix wildcards
     * (the grid would show an all-unchecked lie), and any other group has
     * no defined meaning for these keys. Self-edit is blocked too — an
     * account could otherwise strip its own users.manage-admins and lock
     * itself out of the panel with no way back short of a superadmin.
     *
     * @return User|\CodeIgniter\HTTP\ResponseInterface
     */
    private function accessPanelTarget($id)
    {
        if ((int) $id === (int) auth()->id()) {
            return $this->denyAccess();
        }

        $user = auth()->getProvider()->findById($id);

        if ($user === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($user->getGroups() !== ['admin']) {
            return $this->denyAccess();
        }

        return $user;
    }

    /**
     * @return \CodeIgniter\HTTP\ResponseInterface
     */
    private function denyAccess()
    {
        return $this->response->setStatusCode(403)->setBody('Forbidden');
    }

    /**
     * A superadmin account's access comes from the untouched group-matrix
     * wildcards, so an admin-group account — even one holding
     * users.manage-admins — must never be able to edit, demote, reset the
     * password of, or (de)activate a superadmin: any of those is a
     * takeover path around the access panel, which already refuses
     * superadmin targets outright. Only a superadmin may act on a
     * superadmin account.
     */
    private function blocksSuperadminTarget(User $user): bool
    {
        return $user->inGroup('superadmin') && ! auth()->user()->inGroup('superadmin');
    }

    /**
     * Access panel for an admin-group account: preset picker plus a
     * checkbox per permission key, checked from the account's current
     * per-user permissions. The offered list never includes a permission
     * the acting account doesn't itself hold (see grantablePermissions()).
     */
    public function access($id)
    {
        $user = $this->accessPanelTarget($id);

        if (! $user instanceof User) {
            return $user;
        }

        $current   = $user->getPermissions() ?? [];
        $grantable = $this->grantablePermissions();
        $labels    = config('AuthGroups')->permissions;

        $permissions = [];

        foreach ($grantable as $key) {
            $permissions[] = [
                'key'     => $key,
                'label'   => $labels[$key] ?? $key,
                'checked' => in_array($key, $current, true),
            ];
        }

        $presets = [];

        foreach (config('AuthGroups')->presets['admin'] ?? [] as $slug => $preset) {
            $presets[$slug] = [
                'label' => $preset['label'],
                'count' => count($this->cappedPresetPermissions($preset)),
            ];
        }

        return view('admin/users/access', [
            'pageTitle'   => 'Admin Access — ' . $user->username,
            'activeAdmin' => 'users',
            'target'      => $user,
            'presets'     => $presets,
            'permissions' => $permissions,
            // Held permissions the acting account cannot grant/toggle itself
            // (e.g. granted by a superadmin) — shown read-only, never
            // silently stripped by a save.
            'unmanageable' => array_values(array_diff($current, $grantable)),
            'labels'       => $labels,
        ]);
    }

    /**
     * Replaces the target admin account's per-user permissions with the
     * chosen preset (capped to what the acting account holds).
     */
    public function applyPreset($id)
    {
        $user = $this->accessPanelTarget($id);

        if (! $user instanceof User) {
            return $user;
        }

        $raw     = $this->request->getPost('preset');
        $slug    = is_string($raw) ? trim($raw) : '';
        $presets = config('AuthGroups')->presets['admin'] ?? [];
        $preset  = $presets[$slug] ?? null;

        if ($preset === null) {
            return redirect()
                ->to('/admin/users/' . (int) $id . '/access')
                ->with('errors', ['Pick a valid access preset to apply.']);
        }

        $this->syncAdminPreset($user, ['slug' => $slug, 'preset' => $preset], $user->getPermissions() ?? []);

        return redirect()
            ->to('/admin/users/' . (int) $id . '/access')
            ->with('message', "{$user->username} now has the \"{$preset['label']}\" access preset.");
    }

    /**
     * Applies the submitted checkbox list as a diff against the account's
     * current per-user permissions — addPermission()/removePermission()
     * only for what actually changed, never a blind full replace.
     */
    public function updateAccess($id)
    {
        $user = $this->accessPanelTarget($id);

        if (! $user instanceof User) {
            return $user;
        }

        $grantable = $this->grantablePermissions();

        $submitted = array_values(array_intersect(
            array_values(array_filter((array) $this->request->getPost('permissions'), 'is_string')),
            $grantable
        ));

        $current = $user->getPermissions() ?? [];

        // Removal is scoped to what the acting account can itself grant, so
        // a save can never strip a permission it can't even see/toggle.
        $toAdd    = array_values(array_diff($submitted, $current));
        $toRemove = array_values(array_diff(array_intersect($current, $grantable), $submitted));

        if ($toAdd !== []) {
            $user->addPermission(...$toAdd);
        }

        if ($toRemove !== []) {
            $user->removePermission(...$toRemove);
        }

        (new AuditLogModel())->record(
            'user.access_changed',
            'user',
            $id,
            ['permissions' => $current],
            ['permissions' => $user->getPermissions() ?? []],
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/users/' . (int) $id . '/access')
            ->with('message', "{$user->username}'s access updated.");
    }
}
