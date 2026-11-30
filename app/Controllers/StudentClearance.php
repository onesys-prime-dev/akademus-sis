<?php

namespace App\Controllers;

use App\Models\GraduationClearanceModel;
use App\Models\StudentModel;

/**
 * The student's own read-only graduation-clearance status — previously
 * there was no student-facing view of this at all; a student had no way to
 * know where their clearance case stood short of asking the registrar.
 */
class StudentClearance extends BaseController
{
    public function index()
    {
        $student = (new StudentModel())->where('user_id', (int) auth()->id())->first();

        $result = $student !== null
            ? (new GraduationClearanceModel())->latestForStudent((int) $student['student_id'])
            : ['case' => null, 'items' => []];

        return view('student/clearance', [
            'pageTitle' => 'Clearance Status',
            'case'      => $result['case'],
            'items'     => $result['items'],
        ]);
    }
}
