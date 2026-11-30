<?php

namespace App\Controllers\Chairperson;

use App\Controllers\BaseController;
use App\Libraries\SchedulingAuthorization;
use App\Models\EnlistmentExceptionRequestModel;
use App\Models\StudentModel;

/**
 * The chairperson-side queue for EnlistmentExceptionRequestModel —
 * student-initiated overload/prerequisite exception requests, scoped to
 * students in a program this chairperson's authorized sub-departments own
 * (same scoping SchedulingAuthorization::authorizedSubDeptIds() already
 * gives Student Progress's own manual grantOverride()).
 */
class ExceptionRequestController extends BaseController
{
    public function index()
    {
        $userId = (int) auth()->id();
        $rows   = $this->pendingForUser($userId);

        return view('chairperson/exception_requests', [
            'pageTitle' => 'Exception Requests',
            'requests'  => $rows,
            'noUnits'   => $this->authorizedProgramIds($userId) === [],
        ]);
    }

    public function approve()
    {
        $userId    = (int) auth()->id();
        $requestId = (int) $this->request->getPost('request_id');
        $notes     = (string) $this->request->getPost('notes');

        if (! $this->authorizedForRequest($userId, $requestId)) {
            return redirect()->to('/chairperson/exception-requests')->with('errors', ['Request not found.']);
        }

        $result = (new EnlistmentExceptionRequestModel())->approve($requestId, $userId, 'chairperson', $notes !== '' ? $notes : null);

        if (! $result['ok']) {
            return redirect()->to('/chairperson/exception-requests')->with('errors', [$result['error']]);
        }

        return redirect()->to('/chairperson/exception-requests')->with('message', 'Request approved.');
    }

    public function deny()
    {
        $userId    = (int) auth()->id();
        $requestId = (int) $this->request->getPost('request_id');
        $notes     = (string) $this->request->getPost('notes');

        if (! $this->authorizedForRequest($userId, $requestId)) {
            return redirect()->to('/chairperson/exception-requests')->with('errors', ['Request not found.']);
        }

        $result = (new EnlistmentExceptionRequestModel())->deny($requestId, $userId, 'chairperson', $notes !== '' ? $notes : null);

        if (! $result['ok']) {
            return redirect()->to('/chairperson/exception-requests')->with('errors', [$result['error']]);
        }

        return redirect()->to('/chairperson/exception-requests')->with('message', 'Request denied.');
    }

    /**
     * Every pending request for a student in one of this chairperson's
     * authorized programs, newest first, with the student's own identity
     * joined in for display.
     */
    private function pendingForUser(int $userId): array
    {
        $programIds = $this->authorizedProgramIds($userId);

        if ($programIds === []) {
            return [];
        }

        $studentIds = array_column(
            db_connect()->table('students')->select('student_id')->whereIn('program_id', $programIds)->get()->getResultArray(),
            'student_id'
        );

        if ($studentIds === []) {
            return [];
        }

        // Only 'prerequisite' requests — 'overload' requests are a
        // college-level decision routed to the Dean queue instead (see
        // Dean\ExceptionRequestController, and EnlistmentExceptionRequestModel
        // ::notifyDecidersFor()'s own type-based routing).
        $requests = (new EnlistmentExceptionRequestModel())
            ->whereIn('student_id', array_map('intval', $studentIds))
            ->where('status', 'pending')
            ->where('type', 'prerequisite')
            ->orderBy('created_at', 'ASC')
            ->findAll();

        if ($requests === []) {
            return [];
        }

        $students = array_column(
            db_connect()->table('students s')
                ->select('s.student_id, s.student_number, u.first_name, u.last_name, p.program_code')
                ->join('users u', 'u.id = s.user_id')
                ->join('programs p', 'p.program_id = s.program_id', 'left')
                ->whereIn('s.student_id', array_map('intval', $studentIds))
                ->get()->getResultArray(),
            null,
            'student_id'
        );

        foreach ($requests as &$row) {
            $student = $students[(int) $row['student_id']] ?? null;
            $row['student_name']   = $student !== null ? trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? '')) : 'Unknown';
            $row['student_number'] = $student['student_number'] ?? null;
            $row['program_code']   = $student['program_code'] ?? null;
        }
        unset($row);

        return $requests;
    }

    private function authorizedForRequest(int $userId, int $requestId): bool
    {
        $request = (new EnlistmentExceptionRequestModel())->find($requestId);

        if ($request === null || $request['status'] !== 'pending') {
            return false;
        }

        $student = (new StudentModel())->find((int) $request['student_id']);

        return $student !== null && $student['program_id'] !== null
            && in_array((int) $student['program_id'], $this->authorizedProgramIds($userId), true);
    }

    /** @return list<int> */
    private function authorizedProgramIds(int $userId): array
    {
        $subDeptIds = (new SchedulingAuthorization())->authorizedSubDeptIds($userId);

        if ($subDeptIds === []) {
            return [];
        }

        return array_map('intval', array_column(
            db_connect()->table('programs')->select('program_id')->whereIn('department_id', $subDeptIds)->get()->getResultArray(),
            'program_id'
        ));
    }
}
