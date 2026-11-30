<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Academic Scheduling Rules</h2>
        <p class="ac-page-header__sub">Institution-wide defaults used to derive a subject's weekly contact hours when it doesn't specify its own. A subject's own explicit values always override these.</p>
    </div>
</div>

<?php if (session()->has('errors')): ?>
    <div class="ac-alert" style="background:var(--color-danger-soft); border-color:var(--color-danger-border);">
        <span class="material-symbols-outlined" style="color:var(--color-danger);" aria-hidden="true">error</span>
        <div class="ac-alert__text" style="color:var(--color-danger);">
            <?php foreach (session('errors') as $error): ?>
                <p><?= esc($error) ?></p>
            <?php endforeach ?>
        </div>
    </div>
<?php endif ?>

<?php if (session()->has('message')): ?>
    <div class="ac-notice" style="margin-bottom:16px;">
        <span class="material-symbols-outlined" style="font-size:16px; color:var(--color-success); margin-top:1px;" aria-hidden="true">check_circle</span>
        <span class="ac-notice__text"><?= esc(session('message')) ?></span>
    </div>
<?php endif ?>

<div class="ac-card" style="max-width:560px;">
    <form method="post" action="<?= site_url('admin/academic-settings/update') ?>">
        <?= csrf_field() ?>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="ac-field">
                <label for="lecture_hours_per_unit">Lecture Hours per Unit</label>
                <input type="number" step="0.5" id="lecture_hours_per_unit" name="lecture_hours_per_unit" class="ac-input" value="<?= old('lecture_hours_per_unit', $lectureHoursPerUnit) ?>">
            </div>
            <div class="ac-field">
                <label for="lab_hours_per_unit">Laboratory Hours per Unit</label>
                <input type="number" step="0.5" id="lab_hours_per_unit" name="lab_hours_per_unit" class="ac-input" value="<?= old('lab_hours_per_unit', $labHoursPerUnit) ?>">
            </div>
        </div>

        <div class="ac-field">
            <label for="max_faculty_units">Max Faculty Units per Semester</label>
            <input type="number" step="1" id="max_faculty_units" name="max_faculty_units" class="ac-input" value="<?= old('max_faculty_units', $maxFacultyUnits) ?>">
        </div>

        <div class="ac-field">
            <label for="max_meetings_per_week">Max Meetings per Week (per subject)</label>
            <input type="number" step="1" id="max_meetings_per_week" name="max_meetings_per_week" class="ac-input" value="<?= old('max_meetings_per_week', $maxMeetingsPerWeek) ?>">
        </div>

        <div class="ac-field">
            <label for="part_time_max_units">Part-Time Faculty Max Units</label>
            <input type="number" step="1" id="part_time_max_units" name="part_time_max_units" class="ac-input" placeholder="Leave blank to use the same cap as full-time" value="<?= old('part_time_max_units', $partTimeMaxUnits) ?>">
        </div>

        <div class="ac-field">
            <label for="max_student_units">Max Student Units per Term (enlistment cap)</label>
            <input type="number" step="1" id="max_student_units" name="max_student_units" class="ac-input" value="<?= old('max_student_units', $maxStudentUnits) ?>">
        </div>

        <div class="ac-field">
            <label for="enlistment_window_mode">Enlistment Window Control</label>
            <select id="enlistment_window_mode" name="enlistment_window_mode" class="ac-input">
                <option value="registrar_only" <?= old('enlistment_window_mode', $enlistmentWindowMode) === 'registrar_only' ? 'selected' : '' ?>>Registrar-only — only the Registrar opens/closes enlistment</option>
                <option value="program_scoped" <?= old('enlistment_window_mode', $enlistmentWindowMode) === 'program_scoped' ? 'selected' : '' ?>>Program-scoped — chairs may also open/close enlistment for their own program, within the Registrar's dates</option>
            </select>
        </div>

        <div class="ac-field">
            <label for="inc_completion_months">INCOMPLETE Completion Window (months)</label>
            <input type="number" step="1" id="inc_completion_months" name="inc_completion_months" class="ac-input" value="<?= old('inc_completion_months', $incCompletionMonths) ?>">
        </div>

        <h3 style="margin:20px 0 4px;">Prelim / Midterm / Final Weights <small style="font-weight:400; color:var(--color-text-secondary);">(must total 1.00)</small></h3>
        <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:12px;">
            <div class="ac-field">
                <label for="weight_prelim">Prelim</label>
                <input type="number" step="0.01" id="weight_prelim" name="weight_prelim" class="ac-input" value="<?= old('weight_prelim', $gradingWeights['prelim']) ?>">
            </div>
            <div class="ac-field">
                <label for="weight_midterm">Midterm</label>
                <input type="number" step="0.01" id="weight_midterm" name="weight_midterm" class="ac-input" value="<?= old('weight_midterm', $gradingWeights['midterm']) ?>">
            </div>
            <div class="ac-field">
                <label for="weight_final">Final</label>
                <input type="number" step="0.01" id="weight_final" name="weight_final" class="ac-input" value="<?= old('weight_final', $gradingWeights['final']) ?>">
            </div>
        </div>

        <h3 style="margin:20px 0 4px;">Academic Standing Thresholds</h3>
        <p class="ac-page-header__sub" style="margin:0 0 10px;">GWA direction follows the active grading scale (lower-is-better or higher-is-better) automatically.</p>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div class="ac-field">
                <label for="deans_list_gwa">Dean's List GWA (at least this good)</label>
                <input type="number" step="0.01" id="deans_list_gwa" name="deans_list_gwa" class="ac-input" value="<?= old('deans_list_gwa', $standing['deans_list_gwa']) ?>">
            </div>
            <div class="ac-field">
                <label for="good_standing_gwa">Good Standing GWA (reference only)</label>
                <input type="number" step="0.01" id="good_standing_gwa" name="good_standing_gwa" class="ac-input" value="<?= old('good_standing_gwa', $standing['good_standing_gwa']) ?>">
            </div>
            <div class="ac-field">
                <label for="probation_gwa">Probation GWA (at or beyond this)</label>
                <input type="number" step="0.01" id="probation_gwa" name="probation_gwa" class="ac-input" value="<?= old('probation_gwa', $standing['probation_gwa']) ?>">
            </div>
            <div class="ac-field">
                <label for="dismissal_gwa">Dismissal GWA (at or beyond this)</label>
                <input type="number" step="0.01" id="dismissal_gwa" name="dismissal_gwa" class="ac-input" value="<?= old('dismissal_gwa', $standing['dismissal_gwa']) ?>">
            </div>
            <div class="ac-field">
                <label for="probation_failed_units">Probation — failed units this term</label>
                <input type="number" step="1" id="probation_failed_units" name="probation_failed_units" class="ac-input" value="<?= old('probation_failed_units', $standing['probation_failed_units']) ?>">
            </div>
            <div class="ac-field">
                <label for="dismissal_failed_units">Dismissal — cumulative failed units</label>
                <input type="number" step="1" id="dismissal_failed_units" name="dismissal_failed_units" class="ac-input" value="<?= old('dismissal_failed_units', $standing['dismissal_failed_units']) ?>">
            </div>
        </div>

        <div style="margin-top:8px;">
            <button type="submit" class="ac-btn ac-btn-primary">Save Rules</button>
        </div>
    </form>
</div>

<?= $this->endSection() ?>
