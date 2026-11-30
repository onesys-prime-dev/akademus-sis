<?php

namespace App\Libraries;

use App\Models\EnlistmentExceptionRequestModel;

/**
 * Shell settings (sidebar, brand, role label) for every Dean page — mirrors
 * RegistrarPortal exactly, one level up the hierarchy.
 */
class DeanPortal
{
    /**
     * @return array<string, mixed> view data to merge into a page's data
     */
    public static function shell(string $active): array
    {
        $exceptionRequestCount = auth()->loggedIn() ? self::pendingExceptionRequestCount((int) auth()->id()) : 0;

        return [
            'activeAdmin'   => $active,
            'basePath'      => 'dean',
            'brandSub'      => 'Dean Portal',
            'userName'      => auth()->user()->username ?? 'Dean',
            'userRoleLabel' => 'Dean',
            'navGroups'     => [
                '' => [
                    'dashboard'       => ['label' => 'Dashboard',       'icon' => 'dashboard', 'url' => 'dean/dashboard', 'help' => [
                        'title' => 'Dean Dashboard',
                        'text'  => "An overview of your college: classes awaiting your note, and enlistments awaiting your sign-off, across every department under you.",
                    ]],
                    'college'         => ['label' => 'My College',     'icon' => 'account_balance', 'url' => 'dean/college', 'help' => [
                        'title' => 'My College',
                        'text'  => "Your college's departments, faculty, and student counts. Assign or reassign a department's chairperson, add a new department, or edit your college's details.",
                    ]],
                    'schedule-overview' => ['label' => 'Schedule & Load', 'icon' => 'calendar_view_week', 'url' => 'dean/college/schedule-overview', 'help' => [
                        'title' => 'Schedule & Load Oversight',
                        'text'  => "Read-only: every plotted class and every faculty member's teaching load, across your whole college. Plotting itself stays with each department's chairperson.",
                    ]],
                    'grade-approvals' => ['label' => 'Grade Approvals', 'icon' => 'grade',     'url' => 'dean/grade-approvals', 'help' => [
                        'title' => 'Grade Approvals',
                        'text'  => "Classes recommended by their chairperson land here for your note, before moving on to the registrar for final approval and locking.",
                    ]],
                    'grade-change-requests' => ['label' => 'Correction Requests', 'icon' => 'history_edu', 'url' => 'dean/grade-change-requests', 'help' => [
                        'title' => 'Correction Requests',
                        'text'  => "Requests to change an already-locked grade, after the chairperson has recommended them. Your recommendation sends it on to the registrar for the final, binding decision.",
                    ]],
                    'enlistment-approvals' => ['label' => 'Enlistment Approvals', 'icon' => 'playlist_add_check', 'url' => 'dean/enlistment-approvals', 'help' => [
                        'title' => 'Enlistment Approvals',
                        'text'  => "Enlistments recommended by the chairperson land here for your note, before the registrar finalizes them into real enrollments.",
                    ]],
                    'exception-requests' => ['label' => 'Exception Requests', 'icon' => 'rule_folder', 'url' => 'dean/exception-requests', 'badge' => $exceptionRequestCount, 'help' => [
                        'title' => 'Exception Requests',
                        'text'  => "Unit overload requests students submitted themselves during enlistment, across your college — a college-level call. Prerequisite exceptions stay with each department's chairperson.",
                    ]],
                ],
            ],
        ];
    }

    /**
     * Pending 'overload'-type EnlistmentExceptionRequestModel rows for
     * students in any program under a college this dean is authorized for —
     * mirrors Dean\ExceptionRequestController::index()'s own scoping, kept
     * here too so the sidebar badge never drifts from what that page shows.
     */
    private static function pendingExceptionRequestCount(int $userId): int
    {
        $collegeIds = (new SchedulingAuthorization())->authorizedDepartmentIds($userId);

        if ($collegeIds === []) {
            return 0;
        }

        $deptIds = array_map('intval', array_column(
            db_connect()->table('departments')->select('dept_id')->whereIn('college_id', $collegeIds)->get()->getResultArray(),
            'dept_id'
        ));

        if ($deptIds === []) {
            return 0;
        }

        $programIds = array_map('intval', array_column(
            db_connect()->table('programs')->select('program_id')->whereIn('department_id', $deptIds)->get()->getResultArray(),
            'program_id'
        ));

        if ($programIds === []) {
            return 0;
        }

        $studentIds = array_map('intval', array_column(
            db_connect()->table('students')->select('student_id')->whereIn('program_id', $programIds)->get()->getResultArray(),
            'student_id'
        ));

        if ($studentIds === []) {
            return 0;
        }

        return count((new EnlistmentExceptionRequestModel())->pendingForStudents($studentIds, 'overload'));
    }
}
