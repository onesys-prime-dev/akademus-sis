<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/student-records.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/student-records.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php $s = $student; ?>

<div class="sr-page">

<div class="ac-page-header">
    <div>
        <a href="<?= site_url($basePath . '/students') ?>" class="ac-back-link"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Back to Student Records</a>
        <div class="sr-header-row" style="margin-top:10px;">
            <?php
                $sPhotoUrl = avatar_photo_url((int) $s['user_id'], $s['photo_mime'] ?? null);
                $sInitials = strtoupper(substr($s['first_name'] ?? '?', 0, 1) . substr($s['last_name'] ?? '', 0, 1));
            ?>
            <div class="sr-header-avatar" style="<?= $sPhotoUrl === null ? 'background:' . esc(avatar_color($s['username']), 'attr') . ';' : '' ?>">
                <?php if ($sPhotoUrl !== null): ?>
                    <img src="<?= esc($sPhotoUrl) ?>" alt="">
                <?php else: ?>
                    <?= esc($sInitials) ?>
                <?php endif ?>
            </div>
            <div>
                <h2 class="ac-page-header__title"><?= esc(trim($s['first_name'] . ' ' . $s['middle_name'] . ' ' . $s['last_name'])) ?></h2>
                <p class="ac-page-header__sub"><?= esc($s['student_number']) ?> &middot; <?= esc($s['program_code'] ?? 'No program set') ?> &middot;
                    <span class="ac-status-dot ac-status-dot--<?= $s['student_status'] === 'active' ? 'active' : ($s['student_status'] === 'dropped' ? 'pending' : 'inactive') ?>"><?= esc(ucfirst($s['student_status'])) ?></span>
                </p>
            </div>
        </div>
    </div>
</div>

<div class="ac-tabs">
    <div class="ac-tabs__links">
        <a href="#" class="ac-tabs__link is-active" data-tab="personal" onclick="return srTab(event,'personal')">Personal Info</a>
        <a href="#" class="ac-tabs__link" data-tab="admission" onclick="return srTab(event,'admission')">Admission Info</a>
        <a href="#" class="ac-tabs__link" data-tab="program" onclick="return srTab(event,'program')">Program &amp; Curriculum</a>
        <a href="#" class="ac-tabs__link" data-tab="section" onclick="return srTab(event,'section')">Current Section</a>
        <a href="#" class="ac-tabs__link" data-tab="history" onclick="return srTab(event,'history')">Enrollment History</a>
        <a href="#" class="ac-tabs__link" data-tab="crediting" onclick="return srTab(event,'crediting')">Transfer/Shift Crediting</a>
        <a href="#" class="ac-tabs__link" data-tab="status" onclick="return srTab(event,'status')">Academic Status</a>
        <a href="#" class="ac-tabs__link" data-tab="tuition" onclick="return srTab(event,'tuition')">Tuition &amp; Fees</a>
    </div>
</div>

<!-- Personal Info -->
<div class="ac-table-card sr-panel" id="sr-personal">
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">badge</span><span class="sr-panel-head__title">Personal Information</span></div>
    <div class="sr-info-grid--3" style="padding:16px 24px 20px; display:grid; grid-template-columns:repeat(3,1fr); gap:18px 24px;">
        <div><span class="sr-field__label">First Name</span><p class="sr-field__value"><?= esc($s['first_name'] ?: '—') ?></p></div>
        <div><span class="sr-field__label">Last Name</span><p class="sr-field__value"><?= esc($s['last_name'] ?: '—') ?></p></div>
        <div><span class="sr-field__label">Middle Name</span><p class="sr-field__value"><?= esc($s['middle_name'] ?: '—') ?></p></div>
        <div><span class="sr-field__label">Username</span><p class="sr-field__value"><?= esc($s['username']) ?></p></div>
        <div><span class="sr-field__label">Email</span><p class="sr-field__value"><?= esc($s['email'] ?: '—') ?></p></div>
        <div><span class="sr-field__label">Contact Number</span><p class="sr-field__value"><?= esc($s['contact_number'] ?: '—') ?></p></div>
    </div>
    <p class="sr-note">Editable by Admin/Registrar. Owned by SIS once promoted from Admissions — corrections here do not sync back to the Admissions Portal.</p>
</div>

<!-- Admission Info -->
<div class="ac-table-card sr-panel" id="sr-admission" hidden>
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">how_to_reg</span><span class="sr-panel-head__title">Admission Info</span></div>
    <div class="sr-info-grid">
        <div><span class="sr-field__label">Applicant ID</span><p class="sr-field__value"><?= esc($s['applicant_id']) ?></p></div>
        <div><span class="sr-field__label">Admission Date</span><p class="sr-field__value"><?= esc($s['admission_date'] ? date('M j, Y g:i A', strtotime($s['admission_date'])) : '—') ?></p></div>
        <div>
            <span class="sr-field__label">Intended Term (from Admission)</span>
            <?php if (empty($s['intended_school_year']) && empty($s['intended_semester'])): ?>
                <p class="sr-field__value sr-field__value--muted">Not recorded — this student was promoted before Admission sent this field.</p>
            <?php else: ?>
                <?php
                    $intended = trim(($s['intended_semester'] ?? '') . ', AY ' . ($s['intended_school_year'] ?? ''), ', ');
                    // Loose match on purpose — Admission stores "1st Semester"/"2025-2026"
                    // as free strings, SIS stores its own "AY 2025 - 2026 · 1st Semester"
                    // format; checking both pieces show up in the active term string is
                    // honest without pretending the two systems share one format.
                    $semesterWord = trim((string) preg_replace('/\s*Semester$/i', '', (string) ($s['intended_semester'] ?? '')));
                    $matches = $activeYear !== null
                        && (empty($s['intended_school_year']) || str_contains($activeYear, (string) $s['intended_school_year']))
                        && ($semesterWord === '' || str_contains($activeYear, $semesterWord));
                ?>
                <p class="sr-field__value"><?= esc($intended) ?></p>
                <?php if (! $matches): ?>
                    <p style="color:var(--color-danger,#dc2626); font-size:12px; margin-top:4px;">
                        Doesn't match the SIS's current active term (<?= esc($activeYear ?? 'none set') ?>). This student applied for a different term than what's active now — worth checking before sectioning them.
                    </p>
                <?php endif ?>
            <?php endif ?>
        </div>
    </div>
    <p class="sr-note">Read-only — a historical fact owned by the Admissions Portal, recorded at the moment this student was promoted (<code>POST /api/students/promote</code>).</p>
</div>

<!-- Program & Curriculum -->
<div class="ac-table-card sr-panel" id="sr-program" hidden>
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">school</span><span class="sr-panel-head__title">Program &amp; Curriculum</span></div>
    <div class="sr-info-grid">
        <div><span class="sr-field__label">Program</span><p class="sr-field__value"><?= esc($s['program_name'] ?? '—') ?> <?= $s['program_code'] ? '(' . esc($s['program_code']) . ')' : '' ?></p></div>
        <div>
            <span class="sr-field__label">Curriculum</span>
            <p class="sr-field__value <?= $s['curriculum_code'] ? '' : 'sr-field__value--muted' ?>">
                <?= $s['curriculum_code'] ? esc($s['curriculum_code']) : 'Not assigned' ?>
            </p>
        </div>
    </div>

    <div class="sr-subcards">
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">swap_horiz</span></span>
                <span class="sr-subcard__title">Assign Curriculum</span>
            </div>
            <form method="post" action="<?= site_url($basePath . '/students/' . $s['student_id'] . '/curriculum') ?>" style="display:grid; grid-template-columns:1fr 2fr auto; gap:10px; align-items:end;">
                <?= csrf_field() ?>
                <div class="ac-field" style="margin:0;">
                    <label>Curriculum</label>
                    <select name="curriculum_id" class="ac-input" required>
                        <option value="">— Select —</option>
                        <?php foreach ($s['available_curricula'] as $c): ?>
                            <option value="<?= $c['curriculum_id'] ?>" <?= (int) $s['curriculum_id'] === (int) $c['curriculum_id'] ? 'disabled' : '' ?>>
                                <?= esc($c['curriculum_code']) ?> — <?= esc($c['curriculum_name']) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="ac-field" style="margin:0;">
                    <label>Reason (required)</label>
                    <input type="text" name="reason" class="ac-input" placeholder="Why is this student moving curriculum?" required minlength="5">
                </div>
                <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Reassign this student's curriculum? This is recorded permanently.">Assign</button>
            </form>
            <?php if (empty($s['available_curricula'])): ?>
                <p class="sr-field__value--muted" style="font-size:11.5px; margin-top:10px;">No curriculum exists for this student's program yet — create one from Admin &rarr; Curricula.</p>
            <?php endif ?>
        </div>

        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">history</span></span>
                <span class="sr-subcard__title">Curriculum History</span>
            </div>
            <?php if (empty($s['curriculum_history'])): ?>
                <div class="sr-empty sr-empty--card">
                    <span class="material-symbols-outlined" aria-hidden="true">history_toggle_off</span>
                    <p>No curriculum reassignments recorded yet.</p>
                </div>
            <?php else: ?>
                <table class="ac-table">
                    <thead><tr><th>When</th><th>From</th><th>To</th><th>Reason</th><th>Changed By</th></tr></thead>
                    <tbody>
                    <?php foreach ($s['curriculum_history'] as $log): ?>
                        <tr>
                            <td><?= esc(date('M j, Y g:i A', strtotime($log['created_at']))) ?></td>
                            <td><?= esc($log['from_code'] ?? '—') ?></td>
                            <td><?= esc($log['to_code'] ?? '—') ?></td>
                            <td><?= esc($log['reason']) ?></td>
                            <td><?= esc($log['changed_by_username'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            <?php endif ?>
            <p class="sr-field__value--muted" style="font-size:11px; margin:12px 0 0;">
                Governs the <code>curriculum</code>/<code>curriculum_subjects</code> system — the sole supported curriculum source of truth.
            </p>
        </div>
    </div>
</div>

<!-- Current Section -->
<div class="ac-table-card sr-panel" id="sr-section" hidden>
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">groups</span><span class="sr-panel-head__title">Current Section</span></div>
    <?php if ($s['section']): ?>
        <div class="sr-info-grid--3" style="padding:16px 24px 20px; display:grid; grid-template-columns:repeat(3,1fr); gap:18px 24px;">
            <div><span class="sr-field__label">Section</span><p class="sr-field__value"><?= esc($s['section']['section']) ?></p></div>
            <div><span class="sr-field__label">Year Level</span><p class="sr-field__value"><?= esc($s['section']['year_level']) ?></p></div>
            <div><span class="sr-field__label">Academic Year</span><p class="sr-field__value"><?= esc($s['section']['academic_year']) ?></p></div>
        </div>
    <?php else: ?>
        <div class="sr-empty">
            <span class="material-symbols-outlined" aria-hidden="true">groups</span>
            <p>Not yet assigned to a section.</p>
        </div>
    <?php endif ?>
    <p class="sr-note">Read-only here by design — section assignment is owned by the Chairperson (<code>ChairpersonController::assignStudent</code>), scoped to their own sub-department. Reassign from Chairperson &rarr; Sections.</p>
</div>

<!-- Enrollment History -->
<div class="ac-table-card sr-panel" id="sr-history" hidden>
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">history_edu</span><span class="sr-panel-head__title">Enrollment History</span></div>
    <table class="ac-table">
        <thead><tr><th>Academic Year</th><th>Subject</th><th>Section</th><th>Method</th><th>Status</th><th>Enrolled On</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($s['enrollment_history'])): ?>
            <tr><td colspan="7" class="ac-muted">No enrollment records yet.</td></tr>
        <?php endif ?>
        <?php foreach ($s['enrollment_history'] as $h): ?>
            <tr>
                <td><?= esc($h['academic_year']) ?></td>
                <td><?= esc($h['subject_code']) ?></td>
                <td><?= esc($h['program']) ?> &middot; <?= esc($h['year_level']) ?> &middot; <?= esc($h['section']) ?></td>
                <td><?= esc(ucfirst($h['method'])) ?></td>
                <td><?= esc(ucfirst($h['status'])) ?></td>
                <td><?= esc(date('M j, Y', strtotime($h['created_at']))) ?></td>
                <td>
                    <?php if ($h['status'] === 'enrolled'): ?>
                        <form method="post" action="<?= site_url($basePath . '/students/' . $s['student_id'] . '/enrollments/' . $h['enrollment_id'] . '/drop') ?>" style="display:flex; gap:6px;" data-confirm="Drop <?= esc($h['subject_code'], 'attr') ?> for this student?">
                            <?= csrf_field() ?>
                            <input type="text" name="reason" class="ac-input" placeholder="Reason (required)" minlength="5" required style="min-width:150px;">
                            <button type="submit" class="ac-btn ac-btn-secondary">Drop</button>
                        </form>
                    <?php endif ?>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <p class="sr-note">Append-only — dropped subjects stay listed with status &ldquo;Dropped&rdquo;; every drop/re-enroll is logged in <code>enrollment_logs</code>. A subject with a recorded grade can&rsquo;t be dropped here.</p>

    <div class="sr-subcards" style="padding-top:4px;">
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">add_circle</span></span>
                <span class="sr-subcard__title">Enroll in a Subject</span>
            </div>
            <?php if (empty($classOptions)): ?>
                <p class="sr-field__value--muted" style="margin:0;">No plotted classes for this student's program in the active term<?= $activeYear ? ' (' . esc($activeYear) . ')' : '' ?>.</p>
            <?php else: ?>
                <p style="font-size:11.5px; color:var(--sr-muted); margin:0 0 14px;">Schedule conflicts and the student's curriculum still apply. An unmet <b>prerequisite</b> or a <b>full section</b> can be overridden, each needs a reason.</p>
                <form method="post" action="<?= site_url($basePath . '/students/' . $s['student_id'] . '/enroll') ?>" style="display:grid; grid-template-columns:1fr 1fr; gap:16px 24px;">
                    <?= csrf_field() ?>
                    <div class="ac-field" style="margin:0;">
                        <label for="enrollClass">Class (<?= esc($activeYear) ?>)</label>
                        <select id="enrollClass" name="class" class="ac-input" required>
                            <option value="">Choose a class…</option>
                            <?php foreach ($classOptions as $o): ?>
                                <option value="<?= esc($o['section_id'] . '|' . $o['subject_code'], 'attr') ?>"><?= esc($o['subject_code']) ?> — <?= esc($o['subject_title']) ?> (<?= esc($o['year_level']) ?> &middot; <?= esc($o['section']) ?>)</option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label for="enrollReason">Override reason (if overriding below)</label>
                        <input type="text" id="enrollReason" name="reason" class="ac-input" placeholder="e.g. Credited from previous school">
                    </div>
                    <div style="grid-column:1 / -1; display:flex; flex-wrap:wrap; gap:16px;">
                        <label style="display:flex; align-items:center; gap:6px; font-size:12px; text-transform:none;">
                            <input type="checkbox" name="override_prerequisites" value="1"> Override unmet prerequisites
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; font-size:12px; text-transform:none;">
                            <input type="checkbox" name="override_capacity" value="1"> Override full section/class capacity
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; font-size:12px; text-transform:none;">
                            <input type="checkbox" name="override_corequisites" value="1"> Override unmet corequisites
                        </label>
                    </div>
                    <div style="grid-column:1 / -1;">
                        <button type="submit" class="ac-btn ac-btn-primary">Enroll</button>
                    </div>
                </form>
            <?php endif ?>
        </div>
    </div>
</div>

<!-- Transfer/Shift Crediting -->
<div class="ac-table-card sr-panel" id="sr-crediting" hidden>
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">move_up</span><span class="sr-panel-head__title">Transfer/Shift Crediting</span></div>
    <table class="ac-table">
        <thead><tr><th>Subject</th><th>External School</th><th>External Course</th><th>External Grade</th><th>Units</th><th>Credited</th></tr></thead>
        <tbody>
        <?php if (empty($creditedSubjects)): ?>
            <tr><td colspan="6" class="ac-muted">No subjects credited yet.</td></tr>
        <?php else: ?>
            <?php foreach ($creditedSubjects as $cr): ?>
                <tr>
                    <td><?= esc($cr['subject_code']) ?> — <?= esc($cr['subject_name']) ?></td>
                    <td><?= esc($cr['external_school']) ?></td>
                    <td><?= esc($cr['external_course_code']) ?><?= $cr['external_course_title'] ? ' — ' . esc($cr['external_course_title']) : '' ?></td>
                    <td><?= esc($cr['external_grade'] ?? '—') ?></td>
                    <td><?= esc($cr['units']) ?></td>
                    <td><?= esc($cr['created_at']) ?></td>
                </tr>
            <?php endforeach ?>
        <?php endif ?>
        </tbody>
    </table>
    <p class="sr-note">Every credit is permanent and audit-logged — there is no "uncredit" action here; contact a superadmin if one was entered in error.</p>

    <div class="sr-subcards" style="padding-top:4px;">
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">assignment_turned_in</span></span>
                <span class="sr-subcard__title">Credit an External/Prior-Program Subject</span>
            </div>
            <?php if (empty($creditCandidates)): ?>
                <p class="sr-field__value--muted" style="margin:0;">Nothing left to credit — every required subject is already passed or credited.</p>
            <?php else: ?>
                <p style="font-size:11.5px; color:var(--sr-muted); margin:0 0 14px;">Use this for a transferee's prior-school coursework or a shiftee's prior-program coursework — never for a subject actually taught locally (use "Enroll" for that).</p>
                <form method="post" action="<?= site_url($basePath . '/students/' . $s['student_id'] . '/credit-subject') ?>" style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; align-items:end;">
                    <?= csrf_field() ?>
                    <div class="ac-field" style="margin:0;">
                        <label for="creditSubject">Required Subject</label>
                        <select id="creditSubject" name="subject_code" class="ac-input" required>
                            <option value="">Choose a subject…</option>
                            <?php foreach ($creditCandidates as $c): ?>
                                <option value="<?= esc($c['code'], 'attr') ?>"><?= esc($c['code']) ?> — <?= esc($c['title']) ?> (<?= esc($c['units']) ?> units)</option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label for="creditExternalSchool">External School</label>
                        <input type="text" id="creditExternalSchool" name="external_school" class="ac-input" required>
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label for="creditExternalCode">External Course Code</label>
                        <input type="text" id="creditExternalCode" name="external_course_code" class="ac-input" required>
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label for="creditExternalTitle">External Course Title (optional)</label>
                        <input type="text" id="creditExternalTitle" name="external_course_title" class="ac-input">
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label for="creditExternalGrade">External Grade (optional)</label>
                        <input type="text" id="creditExternalGrade" name="external_grade" class="ac-input">
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label for="creditUnits">Units (defaults to local subject's units)</label>
                        <input type="number" step="0.5" id="creditUnits" name="units" class="ac-input">
                    </div>
                    <div class="ac-field" style="margin:0; grid-column:1 / -1;">
                        <label for="creditReason">Reason</label>
                        <input type="text" id="creditReason" name="reason" class="ac-input" placeholder="e.g. Transfer credit evaluation approved by the Registrar" required>
                    </div>
                    <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Credit this subject toward the student's curriculum?">Credit Subject</button>
                </form>
            <?php endif ?>
        </div>
    </div>
</div>

<!-- Academic Status -->
<div class="ac-table-card sr-panel" id="sr-status" hidden>
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">verified_user</span><span class="sr-panel-head__title">Academic Status</span></div>

    <div class="sr-status-banner">
        <span class="sr-status-banner__icon"><span class="material-symbols-outlined" aria-hidden="true">info</span></span>
        <span>Currently <strong><span class="ac-status-dot ac-status-dot--<?= $s['student_status'] === 'active' ? 'active' : ($s['student_status'] === 'dropped' ? 'pending' : 'inactive') ?>"><?= esc(ucfirst($s['student_status'])) ?></span></strong>. Changing this is recorded permanently in the history below.</span>
    </div>

    <div class="sr-subcards">
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">swap_horiz</span></span>
                <span class="sr-subcard__title">Change Status</span>
            </div>
            <form method="post" action="<?= site_url($basePath . '/students/' . $s['student_id'] . '/status') ?>" style="display:grid; grid-template-columns:1fr 2fr auto; gap:10px; align-items:end; max-width:760px;">
                <?= csrf_field() ?>
                <div class="ac-field" style="margin:0;">
                    <label>New Status</label>
                    <select name="student_status" class="ac-input" required>
                        <?php foreach ($statuses as $st): ?>
                            <option value="<?= esc($st) ?>" <?= $st === $s['student_status'] ? 'disabled' : '' ?>><?= esc(ucfirst($st)) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="ac-field" style="margin:0;">
                    <label>Reason (required)</label>
                    <input type="text" name="reason" class="ac-input" placeholder="Why is this status changing?" required minlength="5">
                </div>
                <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Change this student's status? This is recorded permanently.">Change Status</button>
            </form>
        </div>

        <?php if ($basePath === 'registrar'): ?>
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">school</span></span>
                <span class="sr-subcard__title">Graduation Clearance</span>
            </div>
            <?php if (empty($clearanceCase)): ?>
                <p class="sr-field__value--muted" style="font-size:11.5px; margin:0 0 12px;">No clearance case has been opened for this student yet.</p>
                <form method="post" action="<?= site_url($basePath . '/students/' . $s['student_id'] . '/clearance/initiate') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="ac-btn ac-btn-secondary" data-confirm="Open a graduation clearance case for this student?">Initiate Clearance</button>
                </form>
            <?php else: ?>
                <p class="sr-field__value--muted" style="margin:0 0 10px;">Clearance case open (<?= esc(ucfirst($clearanceCase['status'])) ?>) since <?= esc(date('M j, Y', strtotime($clearanceCase['created_at']))) ?>.</p>
                <a href="<?= site_url('registrar/clearance/' . $clearanceCase['id']) ?>" class="ac-btn ac-btn-secondary">View Clearance Case</a>
            <?php endif ?>
        </div>
        <?php endif ?>

        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">history</span></span>
                <span class="sr-subcard__title">Status History</span>
            </div>
            <?php if (empty($s['status_history'])): ?>
                <div class="sr-empty sr-empty--card">
                    <span class="material-symbols-outlined" aria-hidden="true">history_toggle_off</span>
                    <p>No status changes recorded yet.</p>
                </div>
            <?php else: ?>
                <table class="ac-table">
                    <thead><tr><th>When</th><th>From</th><th>To</th><th>Reason</th><th>Changed By</th></tr></thead>
                    <tbody>
                    <?php foreach ($s['status_history'] as $log): ?>
                        <tr>
                            <td><?= esc(date('M j, Y g:i A', strtotime($log['created_at']))) ?></td>
                            <td><?= esc($log['from_status'] ? ucfirst($log['from_status']) : '—') ?></td>
                            <td><?= esc(ucfirst($log['to_status'])) ?></td>
                            <td><?= esc($log['reason']) ?></td>
                            <td><?= esc($log['changed_by_username'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            <?php endif ?>
        </div>
    </div>
</div>

<!-- Tuition & Fees -->
<div class="ac-table-card sr-panel" id="sr-tuition" hidden>
    <div class="sr-panel-head"><span class="material-symbols-outlined" aria-hidden="true">payments</span><span class="sr-panel-head__title">Tuition &amp; Fees</span></div>
    <table class="ac-table">
        <thead><tr><th>Academic Year</th><th>Units</th><th>Discounts</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead>
        <tbody>
        <?php if (empty($s['tuition_assessments'])): ?>
            <tr><td colspan="7" class="ac-muted">No tuition assessments yet — one is created automatically once the student enrolls.</td></tr>
        <?php endif ?>
        <?php foreach ($s['tuition_assessments'] as $a): ?>
            <tr>
                <td><?= esc($a['academic_year']) ?></td>
                <td><?= esc((string) $a['total_units']) ?></td>
                <td><?= ((float) ($a['discount_amount'] ?? 0)) > 0 ? '−' . number_format((float) $a['discount_amount'], 2) : '—' ?></td>
                <td><?= number_format((float) $a['total_amount'], 2) ?></td>
                <td><?= number_format((float) $a['amount_paid'], 2) ?></td>
                <td><?= number_format((float) $a['balance'], 2) ?></td>
                <td><?= esc(ucfirst($a['status'])) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>

    <?php $canManageFees = auth()->user()->can('fees.manage'); ?>

    <div class="sr-subcards">
        <?php if (!empty($s['assessment_items'])): ?>
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">receipt_long</span></span>
                <span class="sr-subcard__title">Current Assessment Breakdown</span>
            </div>
            <table class="ac-table">
                <thead><tr><th>Category</th><th>Fee</th><th style="text-align:right;">Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($s['assessment_items'] as $category => $rows): ?>
                        <?php foreach ($rows as $i => $item): ?>
                            <tr>
                                <td><?= $i === 0 ? esc(ucfirst($category)) : '' ?></td>
                                <td><?= esc($item['label']) ?></td>
                                <td style="text-align:right;"><?= number_format((float) $item['amount'], 2) ?></td>
                            </tr>
                        <?php endforeach ?>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php endif ?>

        <?php if (!empty($s['payment_schedule'])): ?>
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">event_upcoming</span></span>
                <span class="sr-subcard__title">Payment Schedule</span>
            </div>
            <table class="ac-table">
                <thead><tr><th>Payment For</th><th>Due Date</th><th style="text-align:right;">Amount</th><th style="text-align:right;">Balance</th></tr></thead>
                <tbody>
                    <?php foreach ($s['payment_schedule'] as $row): ?>
                        <tr>
                            <td><?= esc($row['label']) ?></td>
                            <td><?= $row['due_date'] ? esc(date('M j, Y', strtotime($row['due_date']))) : '—' ?></td>
                            <td style="text-align:right;"><?= number_format((float) $row['amount'], 2) ?></td>
                            <td style="text-align:right;"><?= number_format((float) $row['balance'], 2) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php endif ?>

        <?php if (!empty($s['pending_proofs'])): ?>
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">pending_actions</span></span>
                <span class="sr-subcard__title">Pending Proofs of Payment</span>
            </div>
            <?php if ($canManageFees): ?>
                <p class="sr-field__value--muted" style="font-size:11.5px; margin:0 0 10px;">Review and act on these from <a href="<?= site_url($basePath . '/payment-proofs') ?>">Payment Proofs</a>.</p>
            <?php else: ?>
                <p class="sr-field__value--muted" style="font-size:11.5px; margin:0 0 10px;">Reviewed by the Finance office.</p>
            <?php endif ?>
            <ul style="margin:0; padding-left:18px;">
                <?php foreach ($s['pending_proofs'] as $proof): ?>
                    <li><a href="<?= site_url('student/tuition/proof/' . $proof['proof_id']) ?>" target="_blank"><?= esc($proof['original_filename']) ?></a> — <?= esc(date('M j, Y', strtotime($proof['created_at']))) ?></li>
                <?php endforeach ?>
            </ul>
        </div>
        <?php endif ?>

        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">add_card</span></span>
                <span class="sr-subcard__title">Record a Payment</span>
            </div>
            <?php if (! $canManageFees): ?>
                <p class="sr-field__value--muted" style="margin:0; font-size:11.5px;">Payment recording has moved to the Finance portal. This view is read-only.</p>
            <?php elseif (empty($s['tuition_assessments'])): ?>
                <p class="sr-field__value--muted" style="margin:0;">No assessment exists yet for this student — nothing to record a payment against.</p>
            <?php else: ?>
                <form method="post" action="<?= site_url($basePath . '/students/' . $s['student_id'] . '/tuition/payment') ?>" style="display:grid; grid-template-columns:1fr 1fr 1fr 1fr auto; gap:10px; align-items:end;">
                    <?= csrf_field() ?>
                    <div class="ac-field" style="margin:0;">
                        <label>Academic Year</label>
                        <select name="academic_year" class="ac-input" required>
                            <?php foreach ($s['tuition_assessments'] as $a): ?>
                                <option value="<?= esc($a['academic_year']) ?>"><?= esc($a['academic_year']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label>Amount</label>
                        <input type="number" name="amount" class="ac-input" step="0.01" min="0.01" required>
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label>Method</label>
                        <input type="text" name="method" class="ac-input" placeholder="Cash, Bank Transfer, etc." required>
                    </div>
                    <div class="ac-field" style="margin:0;">
                        <label>Reference No.</label>
                        <input type="text" name="reference_no" class="ac-input" placeholder="Optional">
                    </div>
                    <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Record this payment? It will update the student's balance.">Record</button>
                </form>
            <?php endif ?>
        </div>

        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">payments</span></span>
                <span class="sr-subcard__title">Payment History</span>
            </div>
            <?php if (empty($s['payment_history'])): ?>
                <div class="sr-empty sr-empty--card">
                    <span class="material-symbols-outlined" aria-hidden="true">receipt_long</span>
                    <p>No payments recorded yet.</p>
                </div>
            <?php else: ?>
                <table class="ac-table">
                    <thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Reference</th><th>Receipt</th></tr></thead>
                    <tbody>
                    <?php foreach ($s['payment_history'] as $p): ?>
                        <tr>
                            <td><?= esc(date('M j, Y', strtotime($p['payment_date']))) ?></td>
                            <td><?= number_format((float) $p['amount'], 2) ?></td>
                            <td><?= esc(ucfirst(str_replace('_', ' ', $p['method']))) ?></td>
                            <td><?= $p['reference_no'] !== null ? esc($p['reference_no']) : '—' ?></td>
                            <td>
                                <?php if (! empty($p['or_number'])): ?>
                                    <a href="<?= site_url('student/tuition/receipt/' . $p['receipt_id']) ?>" target="_blank"><?= esc($p['or_number']) ?></a>
                                    <?php if ($p['receipt_status'] === 'voided'): ?><span class="ac-muted">(voided)</span><?php endif ?>
                                <?php else: ?>
                                    <span class="ac-muted">—</span>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            <?php endif ?>
        </div>

        <?php if (auth()->user()->can('documents.issue')): ?>
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">description</span></span>
                <span class="sr-subcard__title">Certificate of Registration</span>
            </div>
            <?php if ($corEligible): ?>
                <form method="post" action="<?= site_url('registrar/documents/generate') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="student_id" value="<?= (int) $s['student_id'] ?>">
                    <input type="hidden" name="document_type" value="cor">
                    <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Generate and release a COR for this student?">Generate COR</button>
                </form>
            <?php else: ?>
                <p class="sr-field__value--muted" style="margin:0;"><?= esc($corReason) ?></p>
            <?php endif ?>
        </div>

        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">description</span></span>
                <span class="sr-subcard__title">Certificate of Enrollment</span>
            </div>
            <?php if ($coeEligible): ?>
                <form method="post" action="<?= site_url('registrar/documents/generate') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="student_id" value="<?= (int) $s['student_id'] ?>">
                    <input type="hidden" name="document_type" value="certificate_enrollment">
                    <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Generate and release a COE for this student?">Generate COE</button>
                </form>
            <?php else: ?>
                <p class="sr-field__value--muted" style="margin:0;"><?= esc($coeReason) ?></p>
            <?php endif ?>
        </div>

        <?php if (! empty($recentDocuments)): ?>
        <div class="sr-subcard">
            <div class="sr-subcard__head">
                <span class="sr-subcard__icon"><span class="material-symbols-outlined" aria-hidden="true">folder_open</span></span>
                <span class="sr-subcard__title">Issued Documents</span>
            </div>
            <table class="ac-table">
                <thead><tr><th>Document</th><th>Issued</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($recentDocuments as $doc): ?>
                        <tr>
                            <td><?= esc(\App\Models\DocumentRequestModel::TYPE_LABELS[$doc['document_type']] ?? $doc['document_type']) ?></td>
                            <td><?= esc(date('M j, Y', strtotime($doc['generated_at']))) ?></td>
                            <td><a href="<?= site_url('registrar/documents/download/' . $doc['id']) ?>" class="ac-btn-outline">Download</a></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php endif ?>
        <?php endif ?>
    </div>
</div>

</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
function srTab(e, name) {
    e.preventDefault();
    document.querySelectorAll('.sr-panel').forEach(function (p) { p.hidden = true; });
    document.querySelectorAll('.ac-tabs__link').forEach(function (l) { l.classList.remove('is-active'); });
    document.getElementById('sr-' + name).hidden = false;
    document.querySelector('.ac-tabs__link[data-tab="' + name + '"]').classList.add('is-active');
    return false;
}
</script>
<?= $this->endSection() ?>
