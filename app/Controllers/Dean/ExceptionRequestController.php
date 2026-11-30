<?php

namespace App\Controllers\Dean;

use App\Controllers\BaseController;
use App\Libraries\DeanPortal;
use App\Libraries\SchedulingAuthorization;
use App\Models\EnlistmentExceptionRequestModel;
use App\Models\StudentModel;

/**
 * The Dean-side queue for student-initiated unit OVERLOAD requests —
 * EnlistmentExceptionRequestModel's 'prerequisite' type stays with the
 * Chairperson queue (see Chairperson\ExceptionRequestController); a unit
 * overload beyond the standard per-term cap is routed here instead, as a
 * college-level academic decision. Scoped to students in a program under
 * any college this dean is authorized for
 * (SchedulingAuthorization::authorizedDepartmentIds()).
 */
class ExceptionRequestController extends BaseController
{
    public function index()
    {
        $userId = (int) auth()->id();
        $rows   = $this->pendingForUser($userId);

        return view('dean/exception_requests', [
            'pageTitle' => 'Exception Requests',
            'requests'  => $rows,
            'noUnits'   => $this->authorizedProgramIds($userId) === [],
        ] + DeanPortal::shell('exception-requests'));
    }

    public function approve()
    {
        $userId    = (int) auth()->id();
        $requestId = (int) $this->request->getPost('request_id');
        $notes     = (string) $this->request->getPost('notes');

        if (! $this->authorizedForRequest($userId, $requestId)) {
            return redirect()->to('/dean/exception-requests')->with('errors', ['Request not found.']);
        }

        $result = (new EnlistmentExceptionRequestModel())->approve($requestId, $userId, 'dean', $notes !== '' ? $notes : null);

        if (! $result['ok']) {
            return redirect()->to('/dean/exception-requests')->with('errors', [$result['error']]);
        }

        return redirect()->to('/dean/exception-requests')->with('message', 'Request approved.');
    }

    public function deny()
    {
        $userId    = (int) auth()->id();
        $requestId = (int) $this->request->getPost('request_id');
        $notes     = (string) $this->request->getPost('notes');

        if (! $this->authorizedForRequest($userId, $requestId)) {
            return redirect()->to('/dean/exception-requests')->with('errors', ['Request not found.']);
        }

        $result = (new EnlistmentExceptionRequestModel())->deny($requestId, $userId, 'dean', $notes !== '' ? $notes : null);

        if (! $result['ok']) {
            return redirect()->to('/dean/exception-requests')->with('errors', [$result['error']]);
        }

        return redirect()->to('/dean/exception-requests')->with('message', 'Request denied.');
    }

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

        $requests = (new EnlistmentExceptionRequestModel())
            ->whereIn('student_id', array_map('intval', $studentIds))
            ->where('status', 'pending')
            ->where('type', 'overload')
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

        if ($request === null || $request['status'] !== 'pending' || $request['type'] !== 'overload') {
            return false;
        }

        $student = (new StudentModel())->find((int) $request['student_id']);

        return $student !== null && $student['program_id'] !== null
            && in_array((int) $student['program_id'], $this->authorizedProgramIds($userId), true);
    }

    /** @return list<int> */
    private function authorizedProgramIds(int $userId): array
    {
        $collegeIds = (new SchedulingAuthorization())->authorizedDepartmentIds($userId);

        if ($collegeIds === []) {
            return [];
        }

        $deptIds = array_map('intval', array_column(
            db_connect()->table('departments')->select('dept_id')->whereIn('college_id', $collegeIds)->get()->getResultArray(),
            'dept_id'
        ));

        if ($deptIds === []) {
            return [];
        }

        return array_map('intval', array_column(
            db_connect()->table('programs')->select('program_id')->whereIn('department_id', $deptIds)->get()->getResultArray(),
            'program_id'
        ));
    }
}
