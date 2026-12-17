<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Login is routed to our subclass (see App\Controllers\Auth\LoginController).
service('auth')->routes($routes, ['except' => ['login']]);
$routes->get('login', '\App\Controllers\Auth\LoginController::loginView', ['as' => 'login']);
$routes->post('login', '\App\Controllers\Auth\LoginController::loginAction');

// Student records are served under both /admin and /registrar from the same
// controller. Each route carries its own permission on top of the role group
// (deny-by-default): reading needs students.view, every change needs
// students.manage.
$studentRecordRoutes = static function ($routes): void {
    $view       = ['filter' => 'permission:students.view'];
    $manage     = ['filter' => 'permission:students.manage'];
    $feesManage = ['filter' => 'permission:fees.manage'];

    $routes->get('students'                     , 'Admin\StudentRecordController::index', $view);
    $routes->get('students/(:num)'              , 'Admin\StudentRecordController::show/$1', $view);
    $routes->post('students/(:num)/status'      , 'Admin\StudentRecordController::changeStatus/$1', $manage);
    $routes->post('students/(:num)/curriculum'  , 'Admin\StudentRecordController::assignCurriculum/$1', $manage);
    $routes->post('students/(:num)/enrollments/(:num)/drop', 'Admin\StudentRecordController::dropEnrollment/$1/$2', $manage);
    $routes->post('students/(:num)/enroll'      , 'Admin\StudentRecordController::enrollStudent/$1', $manage);
    $routes->post('students/(:num)/credit-subject', 'Admin\StudentRecordController::creditSubject/$1', $manage);
    $routes->post('students/(:num)/tuition/payment', 'Admin\StudentRecordController::recordPayment/$1', $feesManage);
};

// Graduation clearance initiation lives on the shared student record
// controller but is registrar-only (clearance.manage), unlike the rest of
// $studentRecordRoutes above.
$clearanceInitiateRoute = static function ($routes): void {
    $routes->post('students/(:num)/clearance/initiate', 'Admin\StudentRecordController::initiateClearance/$1', ['filter' => 'permission:clearance.manage']);
};

// Academic calendar (grading/registration windows) served under both
// /admin and /registrar from the same controller, gated by calendar.manage
// on top of the role group — mirrors $studentRecordRoutes exactly.
$academicCalendarRoutes = static function ($routes): void {
    $manage = ['filter' => 'permission:calendar.manage'];

    $routes->get('academic-calendar'                     , 'Admin\AcademicYearController::index', $manage);
    $routes->post('academic-calendar/(:num)/window'       , 'Admin\AcademicYearController::updateWindow/$1', $manage);
    $routes->get('academic-calendar/rollover'             , 'Admin\AcademicYearController::rolloverReadiness', $manage);
    $routes->post('academic-calendar/rollover'            , 'Admin\AcademicYearController::rollover', $manage);
};

$tuitionRateRoutes = static function ($routes): void {
    $view   = ['filter' => 'permission:fees.view'];
    $manage = ['filter' => 'permission:fees.manage'];

    $routes->get('tuition-rates'                       , 'Admin\TuitionController::index', $view);
    $routes->get('tuition-rates/edit/(:num)'            , 'Admin\TuitionController::edit/$1', $view);
    $routes->post('tuition-rates/store'                 , 'Admin\TuitionController::store', $manage);

    $routes->get('fee-types'          , 'Admin\FeeTypeController::index', $view);
    $routes->post('fee-types/store'   , 'Admin\FeeTypeController::store', $manage);
    $routes->post('fee-types/(:num)/update'        , 'Admin\FeeTypeController::update/$1', $manage);
    $routes->post('fee-types/(:num)/toggle-active' , 'Admin\FeeTypeController::toggleActive/$1', $manage);

    $routes->get('payment-proofs'                  , 'Admin\PaymentProofController::index', $view);
    $routes->post('payment-proofs/(:num)/approve'  , 'Admin\PaymentProofController::approve/$1', $manage);
    $routes->post('payment-proofs/(:num)/reject'   , 'Admin\PaymentProofController::reject/$1', $manage);
};

// 'superadmin' included alongside 'admin' — AuthGroups::$matrix grants
// superadmin every permission, but a pure-superadmin account (not also
// dual-enrolled in 'admin') was otherwise bounced here by
// DashboardController and then denied by this same filter.
$routes->group('admin', ['filter' => 'group:admin,superadmin'], function ($routes) use ($studentRecordRoutes, $tuitionRateRoutes) {
    // Deny-by-default per-action permission filters layered on top of the
    // group check (same pattern as $studentRecordRoutes / $tuitionRateRoutes).
    // The `admin` group matrix now grants only admin.access — every real
    // capability below is an explicit per-account permission (seeded by a
    // preset and fine-tuned from Admin\UserController's access panel; see
    // AuthGroups::$presets).
    $programsManage   = ['filter' => 'permission:programs.manage'];
    $subjectsManage   = ['filter' => 'permission:subjects.manage'];
    $curriculumManage = ['filter' => 'permission:curriculum.manage'];
    $orgManage        = ['filter' => 'permission:org-structure.manage'];
    $facilitiesManage = ['filter' => 'permission:facilities.manage'];
    $academicYears    = ['filter' => 'permission:academic-years.manage'];
    $academicSettings = ['filter' => 'permission:academic-settings.manage'];
    $branding         = ['filter' => 'permission:branding.manage'];
    $gradingScales    = ['filter' => 'permission:grading-scales.manage'];
    $systemAudit      = ['filter' => 'permission:system.audit'];
    $usersRoster      = ['filter' => 'permission:users.create,users.edit'];
    $usersCreate      = ['filter' => 'permission:users.create'];
    $usersEdit        = ['filter' => 'permission:users.edit'];
    // The access panel serves every manageable role: admin targets need
    // users.manage-admins, staff targets need users.edit. The target's
    // group isn't knowable from the URL alone, so the route filter is the
    // OR of both and UserController::accessPanelTarget() re-checks the
    // exact permission the target's group requires.
    $manageAccess     = ['filter' => 'permission:users.manage-admins,users.edit'];

    $routes->get('dashboard', 'Admin\AdminController::index');

    // create programs
    $routes->get('programs'               , 'Admin\ProgramController::index', $programsManage);
    $routes->get('programs/create'        , 'Admin\ProgramController::create', $programsManage);
    $routes->post('programs/store'        , 'Admin\ProgramController::store', $programsManage);

    $routes->get('programs/edit/(:num)'   , 'Admin\ProgramController::edit/$1', $programsManage);
    $routes->post('programs/update/(:num)', 'Admin\ProgramController::update/$1', $programsManage);

    $routes->post('programs/toggle-status/(:num)' , 'Admin\ProgramController::toggleStatus/$1', $programsManage);

    // transfer a program to a different department
    $routes->post('programs/(:num)/transfer/preview', 'Admin\ProgramController::transferPreview/$1', $programsManage);
    $routes->post('programs/(:num)/transfer'        , 'Admin\ProgramController::transfer/$1', $programsManage);

    // create subjects
    $routes->get('subjects'               , 'Admin\SubjectController::index', $subjectsManage);
    $routes->get('subjects/create'        , 'Admin\SubjectController::create', $subjectsManage);
    $routes->post('subjects/store'        , 'Admin\SubjectController::store', $subjectsManage);

    $routes->get('subjects/edit/(:num)'   , 'Admin\SubjectController::edit/$1', $subjectsManage);
    $routes->post('subjects/update/(:num)', 'Admin\SubjectController::update/$1', $subjectsManage);
    $routes->post('subjects/update-owner/(:num)', 'Admin\SubjectController::updateOwner/$1', $subjectsManage);
    $routes->post('subjects/bulk-delete', 'Admin\SubjectController::bulkDestroy', $subjectsManage);

    $routes->post('subjects/toggle-status/(:num)', 'Admin\SubjectController::toggleStatus/$1', $subjectsManage);
    $routes->post('subjects/(:num)/prerequisites', 'Admin\SubjectController::addPrerequisite/$1', $subjectsManage);
    $routes->post('subjects/(:num)/prerequisites/(:num)/remove', 'Admin\SubjectController::removePrerequisite/$1/$2', $subjectsManage);
    $routes->post('subjects/(:num)/corequisites', 'Admin\SubjectController::addCorequisite/$1', $subjectsManage);
    $routes->post('subjects/(:num)/corequisites/(:num)/remove', 'Admin\SubjectController::removeCorequisite/$1/$2', $subjectsManage);

    // Step 9: subject component templates (Lecture/Laboratory/etc. split)
    $routes->post('subjects/(:num)/components', 'Admin\SubjectController::addComponentTemplate/$1', $subjectsManage);
    $routes->post('subjects/(:num)/components/(:num)/deactivate', 'Admin\SubjectController::deactivateComponentTemplate/$1/$2', $subjectsManage);

    $routes->get('subject-substitutions'            , 'Admin\SubjectSubstitutionController::index', $subjectsManage);
    $routes->post('subject-substitutions/store'     , 'Admin\SubjectSubstitutionController::store', $subjectsManage);
    $routes->post('subject-substitutions/deactivate/(:num)', 'Admin\SubjectSubstitutionController::deactivate/$1', $subjectsManage);

    $routes->get('audit-logs', 'Admin\AuditLogController::index', $systemAudit);
    $routes->get('academic-health', 'Admin\AcademicHealthController::index', $systemAudit);

    $routes->get('curriculum'               , 'Admin\CurriculumController::index', $curriculumManage);
    $routes->get('curriculum/create'        , 'Admin\CurriculumController::create', $curriculumManage);
    $routes->post('curriculum/store'        , 'Admin\CurriculumController::store', $curriculumManage);

    $routes->get('curriculum/edit/(:num)'   , 'Admin\CurriculumController::edit/$1', $curriculumManage);
    $routes->post('curriculum/update/(:num)', 'Admin\CurriculumController::update/$1', $curriculumManage);

    $routes->post('curriculum/toggle/(:num)', 'Admin\CurriculumController::toggleStatus/$1', $curriculumManage);
    $routes->post('curriculum/delete/(:num)', 'Admin\CurriculumController::delete/$1', $curriculumManage);

    // Step 1: list every curriculum. Step 2: click one into the
    // builder-style workspace (year level + semester tabs, add/remove
    // subjects inline) — mirrors the Chairperson Curriculum Builder's UX.
    $routes->get('curriculum-subjects'              , 'Admin\CurriculumSubjectController::index', $curriculumManage);
    $routes->get('curriculum-subjects/manage/(:num)', 'Admin\CurriculumSubjectController::manage/$1', $curriculumManage);
    $routes->get('curriculum-subjects/search'                        , 'Admin\CurriculumSubjectController::searchSubjects', $curriculumManage);
    $routes->post('curriculum-subjects/add'                          , 'Admin\CurriculumSubjectController::addSubject', $curriculumManage);
    $routes->post('curriculum-subjects/subject/(:num)/remove'        , 'Admin\CurriculumSubjectController::removeSubject/$1', $curriculumManage);
    $routes->post('curriculum-subjects/subject/(:num)/classification', 'Admin\CurriculumSubjectController::updateClassification/$1', $curriculumManage);

    // colleges (dean-headed)
    $routes->get('colleges'                        , 'Admin\CollegeController::index', $orgManage);
    $routes->post('colleges/store'                 , 'Admin\CollegeController::store', $orgManage);
    $routes->get('colleges/(:num)'                 , 'Admin\CollegeController::show/$1', $orgManage);
    $routes->post('colleges/(:num)/update'         , 'Admin\CollegeController::update/$1', $orgManage);
    $routes->post('colleges/(:num)/departments'    , 'Admin\CollegeController::storeSubDepartment/$1', $orgManage);
    $routes->post('colleges/store-dean/(:num)'     , 'Admin\CollegeController::storeDean/$1', $orgManage);
    $routes->post('colleges/(:num)/dean/(:num)/remove', 'Admin\CollegeController::removeDean/$1/$2', $orgManage);
    $routes->post('colleges/(:num)/delete'         , 'Admin\CollegeController::delete/$1', $orgManage);

    // departments (chairperson-headed, nested under a college)
    $routes->get('departments/(:num)'              , 'Admin\DepartmentController::show/$1', $orgManage);
    $routes->post('departments/(:num)/update'      , 'Admin\DepartmentController::update/$1', $orgManage);
    $routes->post('departments/(:num)/store-chair' , 'Admin\DepartmentController::storeChair/$1', $orgManage);
    $routes->post('departments/(:num)/chair/(:num)/remove', 'Admin\DepartmentController::removeChair/$1/$2', $orgManage);
    $routes->post('departments/(:num)/transfer/preview', 'Admin\DepartmentController::transferPreview/$1', $orgManage);
    $routes->post('departments/(:num)/transfer'    , 'Admin\DepartmentController::transfer/$1', $orgManage);
    $routes->post('departments/(:num)/programs'    , 'Admin\DepartmentController::addProgram/$1', $orgManage);
    $routes->post('departments/(:num)/toggle-status', 'Admin\DepartmentController::toggleStatus/$1', $orgManage);
    $routes->post('departments/(:num)/delete'      , 'Admin\DepartmentController::delete/$1', $orgManage);

    // faculty members (teaching staff) within a department
    $routes->post('departments/(:num)/faculty'                       , 'Admin\DepartmentController::addFaculty/$1', $orgManage);
    $routes->post('departments/(:num)/faculty/(:num)/update'         , 'Admin\DepartmentController::updateFaculty/$1/$2', $orgManage);
    $routes->post('departments/(:num)/faculty/(:num)/toggle-status'  , 'Admin\DepartmentController::toggleFacultyStatus/$1/$2', $orgManage);
    $routes->post('departments/(:num)/faculty/(:num)/delete'         , 'Admin\DepartmentController::deleteFaculty/$1/$2', $orgManage);

    // faculty <-> department affiliations (many-to-many; a faculty member may
    // be affiliated with departments beyond their primary/home one)
    $routes->post('departments/(:num)/faculty/(:num)/affiliations/add'         , 'Admin\DepartmentController::addAffiliation/$1/$2', $orgManage);
    $routes->post('departments/(:num)/faculty/(:num)/affiliations/remove'      , 'Admin\DepartmentController::removeAffiliation/$1/$2', $orgManage);
    $routes->post('departments/(:num)/faculty/(:num)/affiliations/set-primary' , 'Admin\DepartmentController::setPrimaryAffiliation/$1/$2', $orgManage);

    // --- Aliases for old pre-rename URLs (bookmarked/scripted admin workflows) ---
    //
    // NOTE on 3 unaliasable old paths: old "departments/(:num)" (GET show),
    // "departments/(:num)/update" (POST) and "departments/(:num)/delete"
    // (POST) meant College::show/update/delete. Those exact same
    // path+verb combinations are also the new canonical Department
    // routes above (Department::show/update/delete), so they cannot both
    // be registered — CI4 routing is first-match-wins on (path, verb).
    // The new canonical "departments/(:num)" meaning wins deliberately
    // (it's the going-forward namespace Task 6+ builds on); an old
    // bookmark to e.g. GET /admin/departments/5 will now show/update/
    // delete DEPARTMENT 5, not COLLEGE 5. Any old link to a College's
    // show/update/delete action must be updated to /admin/colleges/{id}
    // — every other old path (index/store/sub-departments/store-dean/
    // dean-remove) has no such collision and is aliased below.
    $routes->get('departments'                        , 'Admin\CollegeController::index', $orgManage);
    $routes->post('departments/store'                 , 'Admin\CollegeController::store', $orgManage);
    $routes->post('departments/(:num)/sub-departments', 'Admin\CollegeController::storeSubDepartment/$1', $orgManage);
    $routes->post('departments/store-dean/(:num)'     , 'Admin\CollegeController::storeDean/$1', $orgManage);
    $routes->post('departments/(:num)/dean/(:num)/remove', 'Admin\CollegeController::removeDean/$1/$2', $orgManage);

    // old "sub-departments" meant today's "departments"
    $routes->get('sub-departments/(:num)'              , 'Admin\DepartmentController::show/$1', $orgManage);
    $routes->post('sub-departments/(:num)/update'      , 'Admin\DepartmentController::update/$1', $orgManage);
    $routes->post('sub-departments/(:num)/store-chair' , 'Admin\DepartmentController::storeChair/$1', $orgManage);
    $routes->post('sub-departments/(:num)/chair/(:num)/remove', 'Admin\DepartmentController::removeChair/$1/$2', $orgManage);
    $routes->post('sub-departments/(:num)/transfer/preview', 'Admin\DepartmentController::transferPreview/$1', $orgManage);
    $routes->post('sub-departments/(:num)/transfer'    , 'Admin\DepartmentController::transfer/$1', $orgManage);
    $routes->post('sub-departments/(:num)/programs'    , 'Admin\DepartmentController::addProgram/$1', $orgManage);
    $routes->post('sub-departments/(:num)/toggle-status', 'Admin\DepartmentController::toggleStatus/$1', $orgManage);
    $routes->post('sub-departments/(:num)/delete'      , 'Admin\DepartmentController::delete/$1', $orgManage);

    $routes->post('sub-departments/(:num)/faculty'                       , 'Admin\DepartmentController::addFaculty/$1', $orgManage);
    $routes->post('sub-departments/(:num)/faculty/(:num)/update'         , 'Admin\DepartmentController::updateFaculty/$1/$2', $orgManage);
    $routes->post('sub-departments/(:num)/faculty/(:num)/toggle-status'  , 'Admin\DepartmentController::toggleFacultyStatus/$1/$2', $orgManage);
    $routes->post('sub-departments/(:num)/faculty/(:num)/delete'         , 'Admin\DepartmentController::deleteFaculty/$1/$2', $orgManage);

    $routes->post('sub-departments/(:num)/faculty/(:num)/affiliations/add'         , 'Admin\DepartmentController::addAffiliation/$1/$2', $orgManage);
    $routes->post('sub-departments/(:num)/faculty/(:num)/affiliations/remove'      , 'Admin\DepartmentController::removeAffiliation/$1/$2', $orgManage);
    $routes->post('sub-departments/(:num)/faculty/(:num)/affiliations/set-primary' , 'Admin\DepartmentController::setPrimaryAffiliation/$1/$2', $orgManage);

    // rooms
    $routes->get('rooms'                    , 'Admin\RoomController::index', $facilitiesManage);
    $routes->post('rooms/store'             , 'Admin\RoomController::store', $facilitiesManage);
    $routes->post('floors/store'            , 'Admin\RoomController::storeFloor', $facilitiesManage);
    $routes->post('floors/delete'           , 'Admin\RoomController::deleteFloor', $facilitiesManage);
    $routes->post('rooms/update/(:num)'     , 'Admin\RoomController::update/$1', $facilitiesManage);
    $routes->post('rooms/delete/(:num)'     , 'Admin\RoomController::delete/$1', $facilitiesManage);
    $routes->post('rooms/toggle-status/(:num)', 'Admin\RoomController::toggleStatus/$1', $facilitiesManage);

    // academic years
    $routes->get('academic-years'                 , 'Admin\AcademicYearController::index', $academicYears);
    $routes->post('academic-years/store'          , 'Admin\AcademicYearController::store', $academicYears);
    $routes->post('academic-years/set-active/(:num)', 'Admin\AcademicYearController::setActive/$1', $academicYears);
    $routes->post('academic-years/sync-active'    , 'Admin\AcademicYearController::syncActive', $academicYears);
    $routes->post('academic-years/(:num)/window'  , 'Admin\AcademicYearController::updateWindow/$1', $academicYears);
    $routes->get('academic-years/rollover'        , 'Admin\AcademicYearController::rolloverReadiness', $academicYears);
    $routes->post('academic-years/rollover'       , 'Admin\AcademicYearController::rollover', $academicYears);

    // user accounts
    $routes->get('users'                       , 'Admin\UserController::index', $usersRoster);
    $routes->post('users/store'                , 'Admin\UserController::store', $usersCreate);
    $routes->post('users/update/(:num)'        , 'Admin\UserController::update/$1', $usersEdit);
    $routes->post('users/reset-password/(:num)', 'Admin\UserController::resetPassword/$1', $usersEdit);
    $routes->post('users/activate/(:num)'      , 'Admin\UserController::activate/$1', $usersEdit);
    $routes->post('users/deactivate/(:num)'    , 'Admin\UserController::deactivate/$1', $usersEdit);
    $routes->post('users/sync-enrollment/(:num)', 'Admin\UserController::syncEnrollment/$1', $usersEdit);

    // access panel — role presets + per-user permission overrides
    $routes->get('users/(:num)/access'               , 'Admin\UserController::access/$1', $manageAccess);
    $routes->post('users/(:num)/access/apply-preset' , 'Admin\UserController::applyPreset/$1', $manageAccess);
    $routes->post('users/(:num)/access/update'       , 'Admin\UserController::updateAccess/$1', $manageAccess);

    // roles / permissions overview
    $routes->get('roles', 'Admin\RoleController::index');

    // academic scheduling rules (unit->hour conversion, workload caps)
    $routes->get('academic-settings'        , 'Admin\AcademicSettingsController::index', $academicSettings);
    $routes->post('academic-settings/update', 'Admin\AcademicSettingsController::update', $academicSettings);

    // branding (institution favicon; default is the Akademus logo)
    $routes->get('branding', 'Admin\BrandingController::index', $branding);
    $routes->post('branding/favicon', 'Admin\BrandingController::uploadFavicon', $branding);
    $routes->post('branding/favicon/reset', 'Admin\BrandingController::resetFavicon', $branding);

    // student records (shared with the registrar — see $studentRecordRoutes)
    $studentRecordRoutes($routes);

    // tuition rates (shared with the registrar — see $tuitionRateRoutes)
    $tuitionRateRoutes($routes);

    // grading scale (numeric GWA / percentage / letter — one active at a time)
    $routes->get('grading-scales'               , 'Admin\GradingScaleController::index', $gradingScales);
    $routes->post('grading-scales/store'        , 'Admin\GradingScaleController::store', $gradingScales);
    $routes->post('grading-scales/set-active/(:num)', 'Admin\GradingScaleController::setActive/$1', $gradingScales);

    // notifications (shared controller, scoped by auth()->id())
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/mark-read', 'NotificationController::markRead');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');
});

$routes->group('registrar', ['filter' => 'group:registrar'], function ($routes) use ($studentRecordRoutes, $academicCalendarRoutes, $clearanceInitiateRoute) {
    // Per-action permission filters layered on top of the group check,
    // matching the admin group's deny-by-default pattern. The registrar
    // matrix is empty — every capability is an explicit per-account
    // permission seeded by the full-registrar preset (AuthGroups::$presets).
    $gradesManage   = ['filter' => 'permission:grades.manage'];
    $gradesView     = ['filter' => 'permission:grades.view'];
    $enrollOverride = ['filter' => 'permission:enrollment.override'];

    $routes->get('dashboard', 'RegistrarController::index');

    // student records (same controller/permissions as the admin console)
    $studentRecordRoutes($routes);
    $clearanceInitiateRoute($routes);

    // profile
    $routes->get('profile', 'Registrar\ProfileController::edit');
    $routes->post('profile/update', 'Registrar\ProfileController::updateProfile');
    $routes->post('profile/password', 'Registrar\ProfileController::updatePassword');
    $routes->post('profile/photo', 'Registrar\ProfileController::uploadPhoto');
    $routes->post('profile/photo/remove', 'Registrar\ProfileController::removePhoto');

    // notifications (shared controller, scoped by auth()->id())
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/mark-read', 'NotificationController::markRead');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');

    // student progress / enlistment override tool — institution-wide
    // counterpart to Chairperson\StudentProgressController. Reading it is
    // informational (group-gated only); granting/revoking an override is an
    // enrollment.override action.
    $routes->get('student-progress', 'Registrar\StudentProgressController::index');
    $routes->get('student-progress/detail', 'Registrar\StudentProgressController::detail');
    $routes->post('student-progress/grant-override', 'Registrar\StudentProgressController::grantOverride', $enrollOverride);
    $routes->post('student-progress/revoke-override', 'Registrar\StudentProgressController::revokeOverride', $enrollOverride);

    // grade approvals — final two stages of the chain (dean_noted ->
    // registrar_approved -> locked), institution-wide.
    $routes->get('grade-approvals', 'Registrar\GradeApprovalController::index', $gradesView);
    $routes->get('grade-approvals/class', 'Registrar\GradeApprovalController::show', $gradesView);
    $routes->post('grade-approvals/approve', 'Registrar\GradeApprovalController::approve', $gradesManage);
    $routes->post('grade-approvals/lock', 'Registrar\GradeApprovalController::lock', $gradesManage);

    // grade change requests — registrar issues the correction form and
    // gives final approval (steps 1 and 5 of the chain).
    $routes->get('grade-change-requests', 'Registrar\GradeChangeRequestController::index', $gradesView);
    $routes->get('grade-change-requests/search', 'Registrar\GradeChangeRequestController::search', $gradesView);
    $routes->post('grade-change-requests/issue', 'Registrar\GradeChangeRequestController::issue', $gradesManage);
    $routes->post('grade-change-requests/final-approve', 'Registrar\GradeChangeRequestController::finalApprove', $gradesManage);
    $routes->post('grade-change-requests/process-expired-incompletes', 'Registrar\GradeChangeRequestController::processExpiredIncompletes', $gradesManage);

    // academic calendar (same controller/permission as the admin console)
    $academicCalendarRoutes($routes);

    // enlistment — registrar's final step (dean_noted -> enrolled), the
    // conversion into real enrollments happens inside approve()
    $routes->get('enlistments', 'Registrar\EnlistmentController::index', ['filter' => 'permission:enlistment.manage']);
    $routes->post('enlistments/approve', 'Registrar\EnlistmentController::approve', ['filter' => 'permission:enlistment.manage']);
    $routes->post('enlistments/return', 'Registrar\EnlistmentController::returnToStudent', ['filter' => 'permission:enlistment.manage']);

    // graduation clearance
    $routes->get('clearance', 'Registrar\ClearanceController::index', ['filter' => 'permission:clearance.manage']);
    $routes->get('clearance/(:num)', 'Registrar\ClearanceController::show/$1', ['filter' => 'permission:clearance.manage']);
    $routes->post('clearance/(:num)/item/(:num)/clear', 'Registrar\ClearanceController::clearItem/$1/$2', ['filter' => 'permission:clearance.manage']);
    $routes->post('clearance/(:num)/item/(:num)/deny', 'Registrar\ClearanceController::denyItem/$1/$2', ['filter' => 'permission:clearance.manage']);
    $routes->post('clearance/(:num)/finalize', 'Registrar\ClearanceController::finalize/$1', ['filter' => 'permission:clearance.manage']);

    // document requests — TOR / certificates
    $routes->get('documents', 'Registrar\DocumentController::index', ['filter' => 'permission:documents.issue']);
    $routes->get('documents/search', 'Registrar\DocumentController::search', ['filter' => 'permission:documents.issue']);
    $routes->post('documents/generate', 'Registrar\DocumentController::generate', ['filter' => 'permission:documents.issue']);
    $routes->get('documents/download/(:num)', 'Registrar\DocumentController::download/$1', ['filter' => 'permission:documents.issue']);
});

// Public QR verification for generated documents — deliberately outside
// every group/permission filter, since the person scanning the QR on a
// printed TOR/certificate has no SIS account at all. The controller only
// ever exposes document_type + issued date, never student data.
$routes->get('verify/(:any)', 'Registrar\DocumentController::verify/$1');

$routes->group('finance', ['filter' => 'group:finance'], function ($routes) use ($tuitionRateRoutes) {
    $routes->get('dashboard', 'Finance\FinanceController::index');
    $routes->get('profile', 'Finance\FinanceController::profile');
    $routes->post('profile/update', 'Finance\FinanceController::updateProfile');
    $routes->post('profile/password', 'Finance\FinanceController::updatePassword');
    $routes->post('profile/photo', 'Finance\FinanceController::uploadPhoto');
    $routes->post('profile/photo/remove', 'Finance\FinanceController::removePhoto');

    // tuition rates / fee catalog / payment-proof queue — moved here from
    // Registrar; same controllers, same fees.view/fees.manage permission
    // filters already baked into this closure.
    $tuitionRateRoutes($routes);

    // official receipts — download is handled by the shared
    // StudentController::viewReceipt() (ownership-or-staff, same as proof
    // downloads); only voiding is finance-exclusive.
    $routes->post('receipts/(:num)/void', 'Finance\ReceiptController::void/$1', ['filter' => 'permission:finance.manage']);

    // discounts & scholarships
    $routes->get('discounts', 'Finance\DiscountController::index', ['filter' => 'permission:finance.assess']);
    $routes->post('discounts/store', 'Finance\DiscountController::store', ['filter' => 'permission:finance.assess']);
    $routes->post('discounts/(:num)/toggle-active', 'Finance\DiscountController::toggleActive/$1', ['filter' => 'permission:finance.assess']);
    $routes->get('discounts/search-students', 'Finance\DiscountController::searchStudents', ['filter' => 'permission:finance.assess']);
    $routes->get('discounts/student/(:num)', 'Finance\DiscountController::studentGrants/$1', ['filter' => 'permission:finance.assess']);
    $routes->post('discounts/student/(:num)/grant', 'Finance\DiscountController::grant/$1', ['filter' => 'permission:finance.assess']);
    $routes->post('discounts/grant/(:num)/revoke', 'Finance\DiscountController::revoke/$1', ['filter' => 'permission:finance.assess']);

    // additional fees (one-off campus event / penalty charges)
    $routes->get('additional-fees', 'Finance\AdditionalFeeController::index', ['filter' => 'permission:finance.assess']);
    $routes->get('additional-fees/search-students', 'Finance\AdditionalFeeController::searchStudents', ['filter' => 'permission:finance.assess']);
    $routes->get('additional-fees/student/(:num)', 'Finance\AdditionalFeeController::studentFees/$1', ['filter' => 'permission:finance.assess']);
    $routes->post('additional-fees/student/(:num)/grant', 'Finance\AdditionalFeeController::grant/$1', ['filter' => 'permission:finance.assess']);
    $routes->post('additional-fees/fee/(:num)/revoke', 'Finance\AdditionalFeeController::revoke/$1', ['filter' => 'permission:finance.assess']);
    $routes->get('additional-fees/bulk', 'Finance\AdditionalFeeController::bulkForm', ['filter' => 'permission:finance.assess']);
    $routes->post('additional-fees/bulk/apply', 'Finance\AdditionalFeeController::bulkApply', ['filter' => 'permission:finance.assess']);

    // cashier — dedicated record-payment screen
    $routes->get('cashier', 'Finance\CashierController::index', ['filter' => 'permission:finance.cashier']);
    $routes->get('cashier/search-students', 'Finance\CashierController::searchStudents', ['filter' => 'permission:finance.cashier']);
    $routes->get('cashier/student/(:num)', 'Finance\CashierController::studentLedger/$1', ['filter' => 'permission:finance.cashier']);
    $routes->post('cashier/student/(:num)/payment', 'Finance\CashierController::recordPayment/$1', ['filter' => 'permission:finance.cashier']);
    $routes->get('cashier/student/(:num)/installments/preview', 'Finance\CashierController::previewInstallments/$1', ['filter' => 'permission:finance.cashier']);
    $routes->post('cashier/student/(:num)/installments', 'Finance\CashierController::changeInstallments/$1', ['filter' => 'permission:finance.cashier']);

    // reports
    $routes->get('reports', 'Finance\ReportController::index', ['filter' => 'permission:finance.view']);
    $routes->get('reports/search-students', 'Finance\ReportController::searchStudents', ['filter' => 'permission:finance.view']);
    $routes->get('reports/daily-collection', 'Finance\ReportController::dailyCollection', ['filter' => 'permission:finance.view']);
    $routes->get('reports/ar-aging', 'Finance\ReportController::arAging', ['filter' => 'permission:finance.view']);
    $routes->get('reports/revenue-by-program', 'Finance\ReportController::revenueByProgram', ['filter' => 'permission:finance.view']);
    $routes->get('reports/balances-by-program', 'Finance\ReportController::balancesByProgram', ['filter' => 'permission:finance.view']);
    $routes->get('reports/monthly-collection', 'Finance\ReportController::monthlyCollection', ['filter' => 'permission:finance.view']);
    $routes->get('reports/discounts-fees-summary', 'Finance\ReportController::discountsFeesSummary', ['filter' => 'permission:finance.view']);
    $routes->get('reports/utilization', 'Finance\ReportController::utilization', ['filter' => 'permission:finance.view']);
    $routes->get('reports/ledger/(:num)', 'Finance\ReportController::ledgerSummary/$1', ['filter' => 'permission:finance.view']);

    // graduation clearance — Finance's exclusive "accounting" item queue
    $routes->get('clearance', 'Finance\ClearanceController::index', ['filter' => 'permission:finance.manage']);
    $routes->post('clearance/(:num)/item/(:num)/clear', 'Finance\ClearanceController::clearItem/$1/$2', ['filter' => 'permission:finance.manage']);
    $routes->post('clearance/(:num)/item/(:num)/deny', 'Finance\ClearanceController::denyItem/$1/$2', ['filter' => 'permission:finance.manage']);

    // financial holds
    $routes->get('holds', 'Finance\HoldController::index', ['filter' => 'permission:finance.manage']);
    $routes->get('holds/search-students', 'Finance\HoldController::searchStudents', ['filter' => 'permission:finance.manage']);
    $routes->get('holds/student/(:num)', 'Finance\HoldController::studentHolds/$1', ['filter' => 'permission:finance.manage']);
    $routes->post('holds/student/(:num)/place', 'Finance\HoldController::place/$1', ['filter' => 'permission:finance.manage']);
    $routes->post('holds/(:num)/release', 'Finance\HoldController::release/$1', ['filter' => 'permission:finance.manage']);
    $routes->post('holds/student/(:num)/promissory-note', 'Finance\HoldController::recordPromissoryNote/$1', ['filter' => 'permission:finance.manage']);
    $routes->post('holds/student/(:num)/promissory-note/(:num)/resolve', 'Finance\HoldController::resolvePromissoryNote/$1/$2', ['filter' => 'permission:finance.manage']);

    // finance settings (e.g. whether an outstanding balance blocks online enlistment)
    $routes->get('settings', 'Finance\SettingsController::index', ['filter' => 'permission:finance.manage']);
    $routes->post('settings/update', 'Finance\SettingsController::update', ['filter' => 'permission:finance.manage']);

    // notifications (shared controller, scoped by auth()->id())
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/mark-read', 'NotificationController::markRead');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');
});

$routes->group('dean', ['filter' => 'group:dean'], function ($routes) {
    // Per-action permission filters layered on top of the group check. The
    // dean matrix is empty — capability comes from the per-account
    // full-dean preset (AuthGroups::$presets) and the access panel.
    $collegeManage = ['filter' => 'permission:college.manage'];
    $gradesManage  = ['filter' => 'permission:grades.manage'];
    $gradesView    = ['filter' => 'permission:grades.view'];

    $routes->get('dashboard', 'Dean\DeanController::index');
    $routes->get('profile', 'Dean\DeanController::profile');
    $routes->post('profile/update', 'Dean\DeanController::updateProfile');
    $routes->post('profile/password', 'Dean\DeanController::updatePassword');
    $routes->post('profile/photo', 'Dean\DeanController::uploadPhoto');
    $routes->post('profile/photo/remove', 'Dean\DeanController::removePhoto');

    // "My College" — own-college oversight: departments, faculty/student
    // counts, chairperson assignment, adding departments, editing college
    // details. Scoped to this dean's authorized colleges only (see
    // Dean\CollegeController's class docblock).
    $routes->get('college', 'Dean\CollegeController::index', $collegeManage);
    $routes->get('college/schedule-overview', 'Dean\CollegeController::scheduleOverview', $collegeManage);
    $routes->get('college/(:num)', 'Dean\CollegeController::show/$1', $collegeManage);
    $routes->post('college/(:num)/update', 'Dean\CollegeController::update/$1', $collegeManage);
    $routes->post('college/(:num)/departments', 'Dean\CollegeController::storeSubDepartment/$1', $collegeManage);
    $routes->get('college/departments/(:num)', 'Dean\CollegeController::department/$1', $collegeManage);
    $routes->post('college/departments/(:num)/add-faculty-access', 'Dean\CollegeController::addFacultyAccess/$1', $collegeManage);
    $routes->post('college/departments/(:num)/remove-faculty-access', 'Dean\CollegeController::removeFacultyAccess/$1', $collegeManage);
    $routes->post('college/departments/(:num)/store-chair', 'Dean\CollegeController::storeChair/$1', $collegeManage);
    $routes->post('college/departments/(:num)/chair/(:num)/remove', 'Dean\CollegeController::removeChair/$1/$2', $collegeManage);

    // student-initiated unit overload exception request queue (college-level decision)
    $routes->get('exception-requests'        , 'Dean\ExceptionRequestController::index');
    $routes->post('exception-requests/approve', 'Dean\ExceptionRequestController::approve');
    $routes->post('exception-requests/deny'   , 'Dean\ExceptionRequestController::deny');

    // grade approvals — second stage of the chain (chair_recommended ->
    // dean_noted), scoped to this dean's authorized colleges.
    $routes->get('grade-approvals', 'Dean\GradeApprovalController::index', $gradesView);
    $routes->get('grade-approvals/class', 'Dean\GradeApprovalController::show', $gradesView);
    $routes->post('grade-approvals/note', 'Dean\GradeApprovalController::note', $gradesManage);

    // grade change requests — dean's step in the chain (chair_recommended
    // -> dean_recommended, or rejected).
    $routes->get('grade-change-requests', 'Dean\GradeChangeApprovalController::index', $gradesView);
    $routes->post('grade-change-requests/recommend', 'Dean\GradeChangeApprovalController::recommend', $gradesManage);
    $routes->post('grade-change-requests/reject', 'Dean\GradeChangeApprovalController::reject', $gradesManage);

    // enlistment — dean's step in the chain (chair_recommended -> dean_noted, or returned)
    $routes->get('enlistment-approvals', 'Dean\EnlistmentApprovalController::index');
    $routes->post('enlistment-approvals/note', 'Dean\EnlistmentApprovalController::note');
    $routes->post('enlistment-approvals/return', 'Dean\EnlistmentApprovalController::returnToStudent');

    // notifications (shared controller, scoped by auth()->id())
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/mark-read', 'NotificationController::markRead');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');
});

$routes->group('faculty', ['filter' => 'group:faculty'], function ($routes) {
    // Per-action permission filters layered on top of the group check. The
    // faculty matrix is empty — capability comes from the per-account
    // full-faculty preset (AuthGroups::$presets) and the access panel.
    $gradesManage = ['filter' => 'permission:grades.manage'];
    $gradesView   = ['filter' => 'permission:grades.view'];

    $routes->get('dashboard', 'TeachingLoads::index');
    $routes->get('loads/state', 'TeachingLoads::state');
    $routes->post('loads/swap/request', 'TeachingLoads::requestSwap');
    $routes->post('loads/swap/respond', 'TeachingLoads::respondSwap');
    $routes->post('loads/swap/cancel', 'TeachingLoads::cancelSwap');

    // pre-semester availability & subject preferences
    $routes->get('availability', 'Faculty\AvailabilityController::edit');
    $routes->get('availability/for-term/(:num)', 'Faculty\AvailabilityController::forTermJson/$1');
    $routes->post('availability/update', 'Faculty\AvailabilityController::update');
    $routes->post('preferences/update', 'Faculty\AvailabilityController::updatePreferences');

    // profile
    $routes->get('profile', 'Faculty\ProfileController::edit');
    $routes->post('profile/update', 'Faculty\ProfileController::updateProfile');
    $routes->post('profile/password', 'Faculty\ProfileController::updatePassword');
    $routes->post('profile/photo', 'Faculty\ProfileController::uploadPhoto');
    $routes->post('profile/photo/remove', 'Faculty\ProfileController::removePhoto');

    // read-only weekly schedule (this faculty member's own plotted classes)
    $routes->get('schedule', 'Faculty\ScheduleController::index');

    // request for change on an official assignment
    $routes->post('change-requests/store', 'Faculty\ChangeRequestController::store');
    $routes->post('change-requests/cancel', 'Faculty\ChangeRequestController::cancel');

    // notifications
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/mark-read', 'NotificationController::markRead');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');

    // grading (my classes -> enter/submit grades -> request a correction once locked)
    $routes->get('grading', 'Faculty\GradingController::index', $gradesView);
    $routes->get('grading/class', 'Faculty\GradingController::show', $gradesView);
    $routes->post('grading/save', 'Faculty\GradingController::saveDraft', $gradesManage);
    $routes->post('grading/submit', 'Faculty\GradingController::submit', $gradesManage);
    $routes->post('grading/request-change', 'Faculty\GradingController::requestChange', $gradesManage);
    $routes->post('grading/request-inc-completion', 'Faculty\GradingController::requestIncCompletion', $gradesManage);
    $routes->get('grading/class/export', 'Faculty\GradingController::exportClassList', $gradesView);
    $routes->get('grading/change-requests', 'Faculty\GradingController::changeRequests', $gradesView);
    $routes->post('grading/change-requests/submit', 'Faculty\GradingController::submitChangeResponse', $gradesManage);
});

$routes->group('student', ['filter' => 'group:student'], function ($routes) {
    $routes->get('dashboard', 'StudentController::index');
    $routes->get('profile', 'StudentController::profile');
    $routes->post('profile/update', 'StudentController::updateProfile');
    $routes->post('profile/password', 'StudentController::updatePassword');
    $routes->post('profile/photo', 'StudentController::uploadPhoto');
    $routes->post('profile/photo/remove', 'StudentController::removePhoto');
    $routes->get('schedule', 'StudentEnrollment::schedule');
    $routes->post('enroll', 'StudentEnrollment::enroll');
    $routes->post('enroll/block', 'StudentEnrollment::enrollBlock');
    $routes->post('enrollments/drop', 'StudentEnrollment::drop');
    $routes->get('enlistment', 'StudentEnlistment::wizard');
    $routes->post('enlistment/add-item', 'StudentEnlistment::addItem');
    $routes->post('enlistment/add-items', 'StudentEnlistment::addItems');
    $routes->post('enlistment/remove-item', 'StudentEnlistment::removeItem');
    $routes->post('enlistment/submit', 'StudentEnlistment::submit');
    $routes->post('enlistment/send-reminder', 'StudentEnlistment::sendReminder');
    $routes->post('enlistment/request-exception', 'StudentEnlistment::requestException');
    $routes->get('enlistment/print-form', 'StudentEnlistment::printForm');
    $routes->get('documents', 'StudentDocuments::index');
    $routes->post('documents/request-cor', 'StudentDocuments::requestCor');
    $routes->post('documents/request-coe', 'StudentDocuments::requestCoe');
    $routes->get('documents/download/(:num)', 'StudentDocuments::download/$1');
    $routes->get('documents/view/(:num)', 'StudentDocuments::view/$1');
    $routes->get('grades', 'StudentGrades::index');
    $routes->get('curriculum', 'StudentController::curriculum');
    $routes->get('clearance', 'StudentClearance::index');
    $routes->get('tuition', 'StudentController::tuition');
    $routes->post('tuition/proof/upload', 'StudentController::uploadProof');

    // notifications (shared controller, scoped by auth()->id())
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/mark-read', 'NotificationController::markRead');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');
});

$routes->group('chairperson', ['filter' => 'group:chairperson'], function ($routes) {
    // Per-action permission filters layered on top of the group check. The
    // chairperson matrix is empty — capability comes from the per-account
    // full-chairperson preset (AuthGroups::$presets) and the access panel.
    // Only the grade-approval chain has a matching permission today;
    // everything else here stays group-gated (no new permission keys).
    $gradesManage = ['filter' => 'permission:grades.manage'];
    $gradesView   = ['filter' => 'permission:grades.view'];

    $routes->get('dashboard', 'ChairpersonController::index');
    $routes->get('overview', 'ChairpersonController::overview');
    $routes->get('profile', 'ChairpersonController::profile');
    $routes->post('profile/update', 'ChairpersonController::updateProfile');
    $routes->post('profile/password', 'ChairpersonController::updatePassword');
    $routes->post('profile/photo', 'ChairpersonController::uploadPhoto');
    $routes->post('profile/photo/remove', 'ChairpersonController::removePhoto');
    $routes->post('profile/add-faculty-access', 'ChairpersonController::addFacultyAccess');
    $routes->post('profile/remove-faculty-access', 'ChairpersonController::removeFacultyAccess');
    $routes->post('schedule/sync', 'ChairpersonController::sync');
    $routes->post('schedule/faculty-override', 'ChairpersonController::recordFacultyOverride');
    $routes->get('schedule/state', 'ChairpersonController::state');
    $routes->get('schedule/suggest', 'ChairpersonController::suggest');
    $routes->post('schedule/assistant-rules', 'ChairpersonController::saveAssistantRules');
    // Curriculum Builder (formal curriculum/curriculum_subjects, draft-scoped —
    // the sole supported curriculum source of truth)
    $routes->get('curriculum', 'Chairperson\CurriculumBuilderController::index');
    $routes->get('curriculum-builder/term', 'Chairperson\CurriculumBuilderController::term');
    $routes->post('curriculum-builder/add-subject', 'Chairperson\CurriculumBuilderController::addSubject');
    $routes->post('curriculum-builder/subject/(:num)/remove', 'Chairperson\CurriculumBuilderController::removeSubject/$1');
    $routes->post('curriculum-builder/subject/(:num)/classification', 'Chairperson\CurriculumBuilderController::updateClassification/$1');

    // Subject Ownership
    $routes->get('subject-ownership', 'Chairperson\SubjectOwnershipController::index');
    $routes->post('subject-ownership/store', 'Chairperson\SubjectOwnershipController::store');
    $routes->post('subject-ownership/(:num)/update', 'Chairperson\SubjectOwnershipController::update/$1');
    $routes->post('subject-ownership/(:num)/toggle-status', 'Chairperson\SubjectOwnershipController::toggleStatus/$1');
    $routes->get('subject-ownership/(:num)/prerequisites', 'Chairperson\SubjectOwnershipController::prerequisites/$1');
    $routes->post('subject-ownership/(:num)/prerequisites/add', 'Chairperson\SubjectOwnershipController::addPrerequisite/$1');
    $routes->post('subject-ownership/(:num)/prerequisites/(:num)/remove', 'Chairperson\SubjectOwnershipController::removePrerequisite/$1/$2');
    $routes->get('subject-ownership/(:num)/corequisites', 'Chairperson\SubjectOwnershipController::corequisites/$1');
    $routes->post('subject-ownership/(:num)/corequisites/add', 'Chairperson\SubjectOwnershipController::addCorequisite/$1');
    $routes->post('subject-ownership/(:num)/corequisites/(:num)/remove', 'Chairperson\SubjectOwnershipController::removeCorequisite/$1/$2');
    $routes->post('swaps/approve', 'ChairpersonController::approveSwap');
    $routes->post('swaps/reject', 'ChairpersonController::rejectSwap');
    $routes->post('change-requests/approve', 'ChairpersonController::approveChangeRequest');
    $routes->post('change-requests/reject', 'ChairpersonController::rejectChangeRequest');
    $routes->post('change-requests/review', 'ChairpersonController::reviewChangeRequest');

    // notifications
    $routes->get('notifications', 'NotificationController::index');
    $routes->post('notifications/mark-read', 'NotificationController::markRead');
    $routes->post('notifications/mark-all-read', 'NotificationController::markAllRead');
    $routes->get('subjects/search', 'ChairpersonController::searchSubjects');
    $routes->post('sections/capacity', 'ChairpersonController::setSectionCapacity');
    $routes->get('sections', 'ChairpersonController::sections');
    $routes->get('sections/export', 'ChairpersonController::exportSections');
    $routes->post('sections/import', 'ChairpersonController::importSections');
    $routes->post('sections/create', 'ChairpersonController::createSection');
    $routes->post('sections/ensure', 'ChairpersonController::ensureSection');
    $routes->post('sections/delete', 'ChairpersonController::deleteSection');
    $routes->post('sections/assign-student', 'ChairpersonController::assignStudent');
    $routes->post('sections/unassign-student', 'ChairpersonController::unassignStudent');
    $routes->post('sections/rebalance/preview', 'ChairpersonController::rebalancePreview');
    $routes->post('sections/rebalance/apply', 'ChairpersonController::rebalanceApply');
    $routes->post('sections/state', 'ChairpersonController::setSectionState');
    $routes->get('faculty-panel', 'ChairpersonController::facultyPanel');

    // section merging (course offerings)
    $routes->get('offerings'                , 'Chairperson\OfferingController::index');
    $routes->post('offerings/create'        , 'Chairperson\OfferingController::create');
    $routes->post('offerings/plot-demand'   , 'Chairperson\OfferingController::plotDemand');
    $routes->post('offerings/unmerge'       , 'Chairperson\OfferingController::unmergeSection');
    $routes->post('offerings/release-unattached', 'Chairperson\OfferingController::releaseUnattached');
    $routes->get('offerings/schedule'       , 'Chairperson\OfferingController::scheduleState');
    $routes->post('offerings/schedule/sync' , 'Chairperson\OfferingController::syncSchedule');
    $routes->get('offerings/merge-suggestions', 'Chairperson\OfferingController::mergeSuggestions');
    $routes->post('offerings/merge-suggestions/accept', 'Chairperson\OfferingController::acceptMergeSuggestion');

    // Step 9: offering components (Lecture/Laboratory split scheduling + roster)
    $routes->post('offerings/components/schedule/sync', 'Chairperson\OfferingController::syncComponentSchedule');
    $routes->post('offerings/components/roster/add',    'Chairperson\OfferingController::assignComponentStudent');
    $routes->post('offerings/components/roster/remove', 'Chairperson\OfferingController::removeComponentStudent');
    $routes->post('offerings/components/deactivate',    'Chairperson\OfferingController::deactivateComponent');
    $routes->post('offerings/components/reactivate',    'Chairperson\OfferingController::reactivateComponent');

    // shared-subject dashboard (owning scheduler's operational overview)
    $routes->get('shared-subjects', 'Chairperson\SharedSubjectDashboardController::index');

    // shared-subject coverage (non-owning scheduler's "are my students covered?" view)
    $routes->get('shared-subject-coverage', 'Chairperson\SharedSubjectCoverageController::index');

    // shared-subject placement requests
    $routes->get('placement-requests'          , 'Chairperson\PlacementRequestController::index');
    $routes->post('placement-requests/create'  , 'Chairperson\PlacementRequestController::create');
    $routes->post('placement-requests/cancel'  , 'Chairperson\PlacementRequestController::cancel');
    $routes->post('placement-requests/approve' , 'Chairperson\PlacementRequestController::approve');
    $routes->post('placement-requests/deny'    , 'Chairperson\PlacementRequestController::deny');
    $routes->post('placement-requests/fulfill' , 'Chairperson\PlacementRequestController::fulfill');

    // grade approvals: lock a faculty-submitted class, decide correction requests
    $routes->get('grade-approvals'                     , 'Chairperson\GradeApprovalController::index', $gradesView);
    $routes->get('grade-approvals/class'                , 'Chairperson\GradeApprovalController::show', $gradesView);
    $routes->post('grade-approvals/recommend'           , 'Chairperson\GradeApprovalController::recommend', $gradesManage);
    $routes->get('grade-change-requests'                , 'Chairperson\GradeApprovalController::changeRequestsQueue', $gradesView);
    $routes->post('grade-change-requests/recommend'      , 'Chairperson\GradeApprovalController::recommendChange', $gradesManage);
    $routes->post('grade-change-requests/reject'         , 'Chairperson\GradeApprovalController::rejectChainRequest', $gradesManage);
    $routes->post('grade-approvals/change-requests/approve', 'Chairperson\GradeApprovalController::approveChange', $gradesManage);
    $routes->post('grade-approvals/change-requests/reject'  , 'Chairperson\GradeApprovalController::rejectChange', $gradesManage);

    // student academic progress monitoring + graduation candidate review (one page, filtered by "view")
    $routes->get('student-progress'        , 'Chairperson\StudentProgressController::index');
    $routes->get('student-progress/detail' , 'Chairperson\StudentProgressController::detail');
    $routes->post('student-progress/grant-override' , 'Chairperson\StudentProgressController::grantOverride');
    $routes->post('student-progress/revoke-override', 'Chairperson\StudentProgressController::revokeOverride');

    // online enlistment — this chair's slice of the term's enlistment window,
    // plus the chair's step in the enlistment approval chain
    $routes->get('enlistment-window'                 , 'Chairperson\EnlistmentWindowController::edit');
    $routes->post('enlistment-window/update-program-window', 'Chairperson\EnlistmentWindowController::updateProgramWindow');
    $routes->post('enlistment-window/save-offerings' , 'Chairperson\EnlistmentWindowController::saveOfferings');
    $routes->post('enlistment-window/grant-override' , 'Chairperson\EnlistmentWindowController::grantOverride');
    $routes->post('enlistment-window/revoke-override', 'Chairperson\EnlistmentWindowController::revokeOverride');
    $routes->get('enlistment-approvals'          , 'Chairperson\EnlistmentApprovalController::index');
    $routes->get('enlistment-approvals/(:num)/detail', 'Chairperson\EnlistmentApprovalController::detail/$1');
    $routes->post('enlistment-approvals/recommend', 'Chairperson\EnlistmentApprovalController::recommend');
    $routes->post('enlistment-approvals/return'   , 'Chairperson\EnlistmentApprovalController::returnToStudent');

    // student-initiated overload/prerequisite exception request queue
    $routes->get('exception-requests'        , 'Chairperson\ExceptionRequestController::index');
    $routes->post('exception-requests/approve', 'Chairperson\ExceptionRequestController::approve');
    $routes->post('exception-requests/deny'   , 'Chairperson\ExceptionRequestController::deny');
});

$routes->get('/dashboard', 'DashboardController::index', ['filter' => 'session']);

// Proof-of-payment file serving — any signed-in role; StudentController::
// viewProof() itself enforces ownership (the student) or fees.view/manage
// (staff reviewing via the Payment Proofs queue), since the requester could
// be either.
$routes->get('/student/tuition/proof/(:num)', 'StudentController::viewProof/$1', ['filter' => 'session']);

// Official Receipt download — same ownership-or-staff shape as the proof
// route above; StudentController::viewReceipt() enforces it.
$routes->get('/student/tuition/receipt/(:num)', 'StudentController::viewReceipt/$1', ['filter' => 'session']);

// Forced password change (temp-password first login) — any signed-in role.
$routes->post('/account/set-temp-password', 'AccountController::setTempPassword', ['filter' => 'session']);

// Profile photo serving — any signed-in role (same visibility a username or
// initial already has app-wide); AvatarController::show() itself gates it.
$routes->get('/avatar/(:num)', 'AvatarController::show/$1', ['filter' => 'session']);

// Favicon — public (no login): it has to show on the login page as well.
$routes->get('/branding/favicon', 'BrandingController::favicon');

/*
$routes->get('/profile', function () {

    $user = auth()->user();

    return json_encode([
        'id' => $user->id,
        'username' => $user->username,
        'groups' => $user->getGroups(),
    ]);

}, ['filter' => 'session']);
*/

// AUTH
$routes->get('forgot-password'      , 'Auth\ForgotPasswordController::showForgotForm');
$routes->post('forgot-password'     , 'Auth\ForgotPasswordController::sendResetLink');

$routes->get('reset-password/(:any)', 'Auth\ForgotPasswordController::showResetForm/$1');
$routes->post('reset-password'      , 'Auth\ForgotPasswordController::resetPassword');

$routes->group('api', ['filter' => 'apikey'], function($routes) {
    $routes->post('students/promote'   , 'API\StudentAPIController::promote');
});

