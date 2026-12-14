<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\AcademicHourResolver;
use App\Libraries\AcademicStandingService;
use App\Models\AuditLogModel;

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
            'inc_completion_months'  => 'permit_empty|integer|greater_than[0]',
            'weight_prelim'          => 'permit_empty|decimal',
            'weight_midterm'         => 'permit_empty|decimal',
            'weight_final'           => 'permit_empty|decimal',
            'deans_list_gwa'         => 'permit_empty|decimal',
            'good_standing_gwa'      => 'permit_empty|decimal',
            'probation_gwa'          => 'permit_empty|decimal',
            'dismissal_gwa'          => 'permit_empty|decimal',
            'probation_failed_units' => 'permit_empty|integer',
            'dismissal_failed_units' => 'permit_empty|integer',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $before = [
            'lectureHoursPerUnit'   => setting('Academic.lectureHoursPerUnit'),
            'labHoursPerUnit'       => setting('Academic.labHoursPerUnit'),
            'maxFacultyUnits'       => setting('Academic.maxFacultyUnits'),
            'maxMeetingsPerWeek'    => setting('Academic.maxMeetingsPerWeek'),
            'partTimeMaxUnits'      => setting('Academic.partTimeMaxUnits'),
            'maxStudentUnits'       => setting('Academic.maxStudentUnits'),
            'enlistmentWindowMode'  => setting('Enlistment.windowMode'),
            'incCompletionMonths'   => setting('Academic.incCompletionMonths'),
            'gradingWeights'        => setting('Academic.gradingWeights'),
            'standingThresholds'    => setting('Academic.standingThresholds'),
        ];

        // Every field below this comment is optional on submit — a form
        // that only posts the original (pre-Batch-3) fields, or any other
        // caller that doesn't yet know about these newer settings, must
        // still work exactly as before rather than being forced to resend
        // every INC/grading-weight/standing field just to flip one older
        // toggle. Falls back to whatever is already configured, then to
        // the same built-in defaults index() itself uses.
        $weightPrelim  = $this->request->getPost('weight_prelim');
        $weightMidterm = $this->request->getPost('weight_midterm');
        $weightFinal   = $this->request->getPost('weight_final');

        if ($weightPrelim !== null && $weightPrelim !== '' && $weightMidterm !== null && $weightMidterm !== '' && $weightFinal !== null && $weightFinal !== '') {
            $weights = [
                'prelim'  => (float) $weightPrelim,
                'midterm' => (float) $weightMidterm,
                'final'   => (float) $weightFinal,
            ];

            if (abs(array_sum($weights) - 1.0) > 0.01) {
                return redirect()->back()->withInput()->with('errors', ['Prelim/Midterm/Final weights must add up to 1.0 (100%).']);
            }
        } else {
            $existingWeights = setting('Academic.gradingWeights');
            $weights = is_array($existingWeights) && isset($existingWeights['prelim'], $existingWeights['midterm'], $existingWeights['final'])
                ? $existingWeights
                : ['prelim' => 0.30, 'midterm' => 0.30, 'final' => 0.40];
        }

        setting('Academic.lectureHoursPerUnit', (float) $this->request->getPost('lecture_hours_per_unit'));
        setting('Academic.labHoursPerUnit', (float) $this->request->getPost('lab_hours_per_unit'));
        setting('Academic.maxFacultyUnits', (int) $this->request->getPost('max_faculty_units'));
        setting('Academic.maxMeetingsPerWeek', (int) $this->request->getPost('max_meetings_per_week'));

        $partTimeMaxUnits = $this->request->getPost('part_time_max_units');
        setting('Academic.partTimeMaxUnits', $partTimeMaxUnits !== '' ? (int) $partTimeMaxUnits : null);
        setting('Academic.maxStudentUnits', (int) $this->request->getPost('max_student_units'));
        setting('Enlistment.windowMode', $this->request->getPost('enlistment_window_mode') ?: 'registrar_only');

        $incMonths = $this->request->getPost('inc_completion_months');
        setting('Academic.incCompletionMonths', $incMonths !== null && $incMonths !== '' ? (int) $incMonths : (setting('Academic.incCompletionMonths') ?? 12));

        setting('Academic.gradingWeights', $weights);

        $standingPost = [
            'deans_list_gwa'         => $this->request->getPost('deans_list_gwa'),
            'good_standing_gwa'      => $this->request->getPost('good_standing_gwa'),
            'probation_gwa'          => $this->request->getPost('probation_gwa'),
            'dismissal_gwa'          => $this->request->getPost('dismissal_gwa'),
            'probation_failed_units' => $this->request->getPost('probation_failed_units'),
            'dismissal_failed_units' => $this->request->getPost('dismissal_failed_units'),
        ];

        if (array_filter($standingPost, static fn ($v): bool => $v !== null && $v !== '') === $standingPost) {
            setting('Academic.standingThresholds', [
                'deans_list_gwa'         => (float) $standingPost['deans_list_gwa'],
                'good_standing_gwa'      => (float) $standingPost['good_standing_gwa'],
                'probation_gwa'          => (float) $standingPost['probation_gwa'],
                'dismissal_gwa'          => (float) $standingPost['dismissal_gwa'],
                'probation_failed_units' => (int) $standingPost['probation_failed_units'],
                'dismissal_failed_units' => (int) $standingPost['dismissal_failed_units'],
            ]);
        }

        $after = [
            'lectureHoursPerUnit'   => setting('Academic.lectureHoursPerUnit'),
            'labHoursPerUnit'       => setting('Academic.labHoursPerUnit'),
            'maxFacultyUnits'       => setting('Academic.maxFacultyUnits'),
            'maxMeetingsPerWeek'    => setting('Academic.maxMeetingsPerWeek'),
            'partTimeMaxUnits'      => setting('Academic.partTimeMaxUnits'),
            'maxStudentUnits'       => setting('Academic.maxStudentUnits'),
            'enlistmentWindowMode'  => setting('Enlistment.windowMode'),
            'incCompletionMonths'   => setting('Academic.incCompletionMonths'),
            'gradingWeights'        => setting('Academic.gradingWeights'),
            'standingThresholds'    => setting('Academic.standingThresholds'),
        ];

        (new AuditLogModel())->record(
            'academic_settings.updated',
            'academic_settings',
            null,
            $before,
            $after,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/academic-settings')
            ->with('message', 'Academic scheduling rules updated.');
    }
}
