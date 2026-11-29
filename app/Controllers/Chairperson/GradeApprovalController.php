<?php

namespace App\Controllers\Chairperson;

use App\Controllers\BaseController;
use App\Libraries\SchedulingAuthorization;
use App\Models\CollegeModel;
use App\Models\GradeChangeRequestModel;
use App\Models\GradeModel;

/**
 * Chairperson-side grade locking + change-request approval — the "official"
 * step after faculty submits. Kept as its own controller for the same
 * reason Chairperson\OfferingController is: ChairpersonController is
 * already 2256 lines and flagged as high regression risk.
 */
class GradeApprovalController extends BaseController
{
    public function index()
    {
        // Every department this chairperson is authorized for (home +
        // delegated) — see SchedulingAuthorization::authorizedSubDeptIds().
        // subDeptOfUser() alone would silently drop a delegated
        // department's classes from this entire page.
        $subDeptIds = (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id());

        if ($subDeptIds === []) {
            return view('chairperson/grade_approvals', [
                'pageTitle'      => 'Grade Approvals',
                'user'           => ['name' => auth()->user()->username ?? 'Chairperson', 'role' => 'Chairperson'],
                'deptName'       => null,
                'classes'        => [],
                'recommendedClasses' => [],
                'changeRequests' => [],
            ]);
        }

        $deptModel = new CollegeModel();
        $deptNames = array_column(
            db_connect()->table('departments')->whereIn('dept_id', $subDeptIds)->orderBy('name')->get()->getResultArray(),
            'name'
        );
        $programs = [];

        foreach ($subDeptIds as $id) {
            $programs = array_merge($programs, $deptModel->programsOfSubDept($id));
        }

        $programs   = array_values(array_unique($programs));
        $gradeModel = new GradeModel();
        $selfId     = (int) auth()->id();

        return view('chairperson/grade_approvals', [
            'pageTitle'      => 'Grade Approvals',
            'user'           => ['name' => auth()->user()->username ?? 'Chairperson', 'role' => (count($deptNames) === 1 ? $deptNames[0] . ' - ' : '') . 'Chairperson'],
            'deptName'       => count($deptNames) === 1 ? $deptNames[0] : implode(', ', $deptNames),
            'classes'        => $this->flagSelfSubmitted($gradeModel->submittedClasses($programs), $selfId),
            'recommendedClasses' => $this->flagSelfSubmitted($gradeModel->recommendedClasses($programs), $selfId),
            'changeRequests' => $this->flagSelfRequested((new GradeChangeRequestModel())->pendingForPrograms($programs), $selfId),
        ]);
    }

    /**
     * Marks each class row with whether the logged-in chairperson is also
     * the faculty who submitted its grades (dual-hat chairperson+faculty
     * accounts — see ChairpersonController::addFacultyAccess()). A visible
     * flag, not a block: small departments where this is unavoidable still
     * need to be able to recommend the class forward.
     *
     * @param list<array<string, mixed>> $classes
     *
     * @return list<array<string, mixed>>
     */
    private function flagSelfSubmitted(array $classes, int $selfId): array
    {
        foreach ($classes as &$class) {
            $class['is_self_submitted'] = ($class['submitted_by'] ?? null) === $selfId;
        }
        unset($class);

        return $classes;
    }

    /**
     * Same idea as flagSelfSubmitted(), for grade-change requests: whether
     * the logged-in chairperson is also the faculty who requested the
     * correction they're now being asked to recommend.
     *
     * @param list<array<string, mixed>> $requests
     *
     * @return list<array<string, mixed>>
     */
    private function flagSelfRequested(array $requests, int $selfId): array
    {
        foreach ($requests as &$request) {
            $request['is_self_requested'] = (int) ($request['requested_by'] ?? 0) === $selfId;
        }
        unset($request);

        return $requests;
    }

    public function show()
    {
        $context = $this->contextFromPayload($this->request->getGet());

        if ($context === null || $this->ownProgram($context['program']) === null) {
            return redirect()->to('/chairperson/grade-approvals')->with('errors', ['That class does not belong to your department.']);
        }

        $result = (new GradeModel())->rosterWithGrades($context['academic_year'], $context['program'], $context['year_level'], $context['section'], $context['subject_code']);

        return view('chairperson/grade_approval_class', [
            'pageTitle' => 'Grade Approvals — ' . $context['subject_code'],
            'user'      => ['name' => auth()->user()->username ?? 'Chairperson', 'role' => 'Chairperson'],
            'context'   => $context,
            'section'   => $result['section'],
            'offering'  => $result['offering'],
            'roster'    => $result['roster'],
        ]);
    }

    /**
     * Chairperson's own sign-off: submitted -> chair_recommended. Renamed
     * from the old lock() now that lock authority moved to the registrar
     * (see GradeModel::lockClass()) — this is the first of three stages
     * (chair -> dean -> registrar) a class now passes through before it's
     * official.
     */
    public function recommend()
    {
        $chairId = (int) auth()->id();
        $payload = $this->request->getJSON(true);
        $context = $this->contextFromPayload(is_array($payload) ? $payload : []);

        if ($context === null || $this->ownProgram($context['program']) === null) {
            return $this->fail('That class does not belong to your department.');
        }

        $gradeModel = new GradeModel();
        $result     = $gradeModel->rosterWithGrades($context['academic_year'], $context['program'], $context['year_level'], $context['section'], $context['subject_code']);

        if ($result['roster'] === []) {
            return $this->fail('This class has no enrolled students.');
        }

        $comments      = isset($payload['comments']) ? (string) $payload['comments'] : null;
        $enrollmentIds = array_map(static fn (array $r) => (int) $r['enrollment_id'], $result['roster']);
        $recommended   = $gradeModel->recommendClass($enrollmentIds, $chairId, $comments);

        if (! $recommended['ok']) {
            return $this->fail($recommended['error']);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function approveChange()
    {
        return $this->reviewChange('approve');
    }

    public function rejectChange()
    {
        return $this->reviewChange('reject');
    }

    /**
     * Queue of 5-step-chain correction requests awaiting this
     * chairperson's recommendation (status='faculty_submitted') — distinct
     * from the legacy 1-step "Corrections" tab on grade_approvals.php,
     * which only ever shows status='pending' rows.
     */
    public function changeRequestsQueue()
    {
        $subDeptIds = (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id());
        $programs   = [];
        $deptModel  = new CollegeModel();

        foreach ($subDeptIds as $id) {
            $programs = array_merge($programs, $deptModel->programsOfSubDept($id));
        }

        $programs = array_values(array_unique($programs));

        return view('chairperson/grade_change_requests', [
            'pageTitle' => 'Grade Correction Requests',
            'user'      => ['name' => auth()->user()->username ?? 'Chairperson', 'role' => 'Chairperson'],
            'requests'  => $this->flagSelfRequested((new GradeChangeRequestModel())->pendingChairRecommendation($programs), (int) auth()->id()),
        ]);
    }

    public function recommendChange()
    {
        return $this->decideChainRequest('recommend');
    }

    public function rejectChainRequest()
    {
        return $this->decideChainRequest('reject');
    }

    private function decideChainRequest(string $decision)
    {
        $chairId = (int) auth()->id();
        $payload = $this->request->getJSON(true);

        if (! is_array($payload) || empty($payload['request_id'])) {
            return $this->fail('Missing request.');
        }

        $requestId = (int) $payload['request_id'];
        $request   = (new GradeChangeRequestModel())->find($requestId);

        if ($request === null) {
            return $this->fail('Request not found.');
        }

        $grade = (new GradeModel())->find((int) $request['grade_id']);

        if ($grade === null || $this->ownSection((int) $grade['section_id']) === null) {
            return $this->fail('That request does not belong to your department.');
        }

        $notes  = isset($payload['notes']) ? (string) $payload['notes'] : null;
        $result = (new GradeChangeRequestModel())->chairRecommend($requestId, $chairId, $decision, $notes);

        if (! $result['ok']) {
            return $this->fail($result['error'] ?? 'Could not process the request.');
        }

        return $this->response->setJSON(['ok' => true]);
    }

    private function reviewChange(string $action)
    {
        $chairId = (int) auth()->id();
        $payload = $this->request->getJSON(true);

        if (! is_array($payload) || empty($payload['request_id'])) {
            return $this->fail('Missing request.');
        }

        $requestId = (int) $payload['request_id'];
        $request   = (new GradeChangeRequestModel())->find($requestId);

        if ($request === null) {
            return $this->fail('Request not found.');
        }

        $grade = (new GradeModel())->find((int) $request['grade_id']);

        if ($grade === null || $this->ownSection((int) $grade['section_id']) === null) {
            return $this->fail('That request does not belong to your department.');
        }

        $notes = isset($payload['notes']) ? (string) $payload['notes'] : null;

        $result = $action === 'approve'
            ? (new GradeModel())->approveChangeRequest($requestId, $chairId, $notes)
            : (new GradeModel())->rejectChangeRequest($requestId, $chairId, $notes);

        if (! $result['ok']) {
            return $this->fail($result['error'] ?? 'Could not process the request.');
        }

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * The section's program, only if it belongs to the logged-in
     * chairperson's own department — mirrors
     * Chairperson\OfferingController::ownSection().
     */
    private function ownSection(int $sectionId): ?array
    {
        $section = (new \App\Models\SectionModel())->find($sectionId);

        if ($section === null) {
            return null;
        }

        return $this->ownProgram($section['program']) !== null ? $section : null;
    }

    private function ownProgram(string $program): ?string
    {
        $subDeptIds = (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id());

        if ($subDeptIds === []) {
            return null;
        }

        $deptModel = new CollegeModel();
        $programs  = [];

        foreach ($subDeptIds as $id) {
            $programs = array_merge($programs, $deptModel->programsOfSubDept($id));
        }

        return in_array($program, $programs, true) ? $program : null;
    }

    private function contextFromPayload(array $payload): ?array
    {
        $keys    = ['academic_year', 'program', 'year_level', 'section', 'subject_code'];
        $context = [];

        foreach ($keys as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key]) || $payload[$key] === '') {
                return null;
            }

            $context[$key] = $payload[$key];
        }

        return $context;
    }

    private function fail(string $message)
    {
        return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'error' => $message]);
    }
}
