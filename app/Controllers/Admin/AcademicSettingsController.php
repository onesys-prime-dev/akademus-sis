<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\AcademicHourResolver;
use App\Libraries\AcademicStandingService;

class AcademicSettingsController extends BaseController
{
    public function index()
    {
        $weights = setting('Academic.gradingWeights');

        if (! is_array($weights) || ! isset($weights['prelim'], $weights['midterm'], $weights['final'])) {
            $weights = ['prelim' => 0.30, 'midterm' => 0.30, 'final' => 0.40];
        }

        $standing = setting('Academic.standingThresholds');

        if (! is_array($standing)) {
            $standing = AcademicStandingService::DEFAULT_THRESHOLDS;
        }

        return view('admin/academic_settings/index', [
            'lectureHoursPerUnit' => setting('Academic.lectureHoursPerUnit') ?? AcademicHourResolver::DEFAULT_LECTURE_HOURS_PER_UNIT,
            'labHoursPerUnit'     => setting('Academic.labHoursPerUnit') ?? AcademicHourResolver::DEFAULT_LAB_HOURS_PER_UNIT,
            'maxFacultyUnits'     => setting('Academic.maxFacultyUnits') ?? 24,
            'maxMeetingsPerWeek'  => setting('Academic.maxMeetingsPerWeek') ?? 3,
            'partTimeMaxUnits'    => setting('Academic.partTimeMaxUnits'),
            'maxStudentUnits'     => setting('Academic.maxStudentUnits') ?? 24,
            'enlistmentWindowMode' => setting('Enlistment.windowMode') ?? 'registrar_only',
            'incCompletionMonths' => setting('Academic.incCompletionMonths') ?? 12,
            'gradingWeights'      => $weights,
            'standing'            => $standing,
            'activeAdmin'         => 'academic-settings',
        ]);
    }

    public function update()
    {
        $rules = [
            'lecture_hours_per_unit' => 'required|decimal',
            'lab_hours_per_unit'     => 'required|decimal',
            'max_faculty_units'      => 'required|integer',
            'max_meetings_per_week'  => 'required|integer',
            'part_time_max_units'    => 'permit_empty|integer',
            'max_student_units'      => 'required|integer',
            'enlistment_window_mode' => 'permit_empty|in_list[registrar_only,program_scoped]',
            'inc_completion_months'  => 'required|integer|greater_than[0]',
            'weight_prelim'          => 'required|decimal',
            'weight_midterm'         => 'required|decimal',
            'weight_final'           => 'required|decimal',
            'deans_list_gwa'         => 'required|decimal',
            'good_standing_gwa'      => 'required|decimal',
            'probation_gwa'          => 'required|decimal',
            'dismissal_gwa'          => 'required|decimal',
            'probation_failed_units' => 'required|integer',
            'dismissal_failed_units' => 'required|integer',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $weights = [
            'prelim'  => (float) $this->request->getPost('weight_prelim'),
            'midterm' => (float) $this->request->getPost('weight_midterm'),
            'final'   => (float) $this->request->getPost('weight_final'),
        ];

        if (abs(array_sum($weights) - 1.0) > 0.01) {
            return redirect()->back()->withInput()->with('errors', ['Prelim/Midterm/Final weights must add up to 1.0 (100%).']);
        }

        setting('Academic.lectureHoursPerUnit', (float) $this->request->getPost('lecture_hours_per_unit'));
        setting('Academic.labHoursPerUnit', (float) $this->request->getPost('lab_hours_per_unit'));
        setting('Academic.maxFacultyUnits', (int) $this->request->getPost('max_faculty_units'));
        setting('Academic.maxMeetingsPerWeek', (int) $this->request->getPost('max_meetings_per_week'));

        $partTimeMaxUnits = $this->request->getPost('part_time_max_units');
        setting('Academic.partTimeMaxUnits', $partTimeMaxUnits !== '' ? (int) $partTimeMaxUnits : null);
        setting('Academic.maxStudentUnits', (int) $this->request->getPost('max_student_units'));
        setting('Enlistment.windowMode', $this->request->getPost('enlistment_window_mode') ?: 'registrar_only');
        setting('Academic.incCompletionMonths', (int) $this->request->getPost('inc_completion_months'));
        setting('Academic.gradingWeights', $weights);
        setting('Academic.standingThresholds', [
            'deans_list_gwa'         => (float) $this->request->getPost('deans_list_gwa'),
            'good_standing_gwa'      => (float) $this->request->getPost('good_standing_gwa'),
            'probation_gwa'          => (float) $this->request->getPost('probation_gwa'),
            'dismissal_gwa'          => (float) $this->request->getPost('dismissal_gwa'),
            'probation_failed_units' => (int) $this->request->getPost('probation_failed_units'),
            'dismissal_failed_units' => (int) $this->request->getPost('dismissal_failed_units'),
        ]);

        return redirect()
            ->to('/admin/academic-settings')
            ->with('message', 'Academic scheduling rules updated.');
    }
}
