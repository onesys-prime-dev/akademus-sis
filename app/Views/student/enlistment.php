<?= $this->extend('layouts/admin_console') ?>

<?php
$activeAdmin   = 'enlistment';
$pageTitle     = 'Enlistment';
$brandSub      = 'Student Portal';
$userName      = auth()->user()->username;
$userRoleLabel = 'Student';
$navGroups     = require __DIR__ . '/_nav.php';
$this->setData(compact('activeAdmin', 'pageTitle', 'brandSub', 'userName', 'userRoleLabel', 'navGroups'));

// Three meaningful stages the student actually sees (not a breakdown of
// every internal chair->dean->registrar step, which has its own staff-side
// queues/notifications but is a single "Pending Approval" wait from the
// student's point of view — matching the reference flow's own generic
// "subject for approval" note instead of a granular review tracker).
$STEPS = ['draft' => 1, 'submitted' => 2, 'chair_recommended' => 2, 'dean_noted' => 2, 'enrolled' => 3, 'conversion_failed' => 3];
$STEP_LABELS = ['Course Selection' => 1, 'Pending Approval' => 2, 'Enrolled' => 3];
$status = $enlistment['status'] ?? null;
$itemIds = array_map(static fn ($i) => $i['section_id'] . '|' . $i['subject_code'], $items);
$DAY_NAMES = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

$STATUS_LABELS = [
    'draft'              => 'Draft',
    'submitted'          => 'Pending Approval',
    'chair_recommended'  => 'Pending Approval',
    'dean_noted'         => 'Pending Approval',
    'enrolled'           => 'Enrolled',
    'conversion_failed'  => 'Needs Attention',
];
?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/student-enlistment.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/student-enlistment.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Online Enlistment</h2>
        <p class="ac-page-header__sub">
            <?= esc($enlistTerm ?? 'No upcoming term set yet') ?>
            <?php if ($activeTerm !== null && $enlistTerm !== null): ?><span class="en-current-term-note">&middot; currently enrolled in <?= esc($activeTerm) ?></span><?php endif ?>
        </p>
        <?php if ($status !== null): ?><span class="en-pill en-pill--header <?= esc($status) ?>"><?= esc($STATUS_LABELS[$status] ?? ucfirst($status)) ?></span><?php endif ?>
    </div>
</div>

<?php if (session('errors')): ?>
    <div class="ac-alert" style="background:var(--color-danger-soft); border-color:var(--color-danger-border);">
        <div class="ac-alert__text" style="color:var(--color-danger);">
            <?php foreach (session('errors') as $error): ?><p><?= esc($error) ?></p><?php endforeach ?>
        </div>
    </div>
<?php endif ?>
<?php if (session('message')): ?>
    <div class="ac-notice" style="margin-bottom:16px;"><span class="ac-notice__text"><?= esc(session('message')) ?></span></div>
<?php endif ?>

<?php if ($enlistTerm === null): ?>
    <div class="ac-empty-block">No upcoming academic term has been set up yet. Contact the registrar.</div>
<?php else: ?>

    <div class="en-steps">
        <?php foreach ($STEP_LABELS as $label => $n): ?>
            <div class="en-step <?= ($STEPS[$status] ?? 1) === $n ? 'is-active' : (($STEPS[$status] ?? 1) > $n ? 'is-done' : '') ?>">
                <span class="en-step__dot"><?= ($STEPS[$status] ?? 1) > $n ? '&check;' : $n ?></span>
                <span class="en-step__label"><?= esc($label) ?></span>
            </div>
        <?php endforeach ?>
    </div>

    <?php if (($enlistment['return_notes'] ?? null) && $status === 'draft'): ?>
        <div class="ac-alert" style="background:var(--color-warning-soft); margin-bottom:16px;">
            <div class="ac-alert__text">Returned by <?= esc($enlistment['returned_by_role']) ?>: <?= esc($enlistment['return_notes']) ?></div>
        </div>
    <?php endif ?>

    <!-- Personal Information -->
    <div class="ac-card en-info-card" style="margin-bottom:16px;">
        <div class="en-info-card__head">
            <div class="ac-dept-name">Personal Information</div>
            <a href="<?= site_url('student/profile') ?>" class="en-edit-link"><span class="material-symbols-outlined" aria-hidden="true">edit</span>Edit</a>
        </div>
        <?php if ($studentDetail === null): ?>
            <p class="en-units-note">No student record is linked to your account yet.</p>
        <?php else: ?>
            <div class="en-info-grid">
                <div class="en-info-field"><span>Student No.</span><strong><?= esc($studentDetail['student_number'] ?? '—') ?></strong></div>
                <div class="en-info-field"><span>Status</span><strong><?= esc($studentDetail['student_status'] !== null ? ucfirst($studentDetail['student_status']) : '—') ?></strong></div>
                <div class="en-info-field"><span>Full Name</span><strong><?= esc(trim(($studentDetail['first_name'] ?? '') . ' ' . ($studentDetail['middle_name'] ?? '') . ' ' . ($studentDetail['last_name'] ?? '')) ?: '—') ?></strong></div>
                <div class="en-info-field"><span>Email</span><strong><?= esc($studentDetail['email'] ?? '—') ?></strong></div>
                <div class="en-info-field"><span>Mobile Number</span><strong><?= esc($studentDetail['contact_number'] ?? 'Not set') ?></strong></div>
                <div class="en-info-field"><span>Program</span><strong><?= esc($studentDetail['program_name'] ?? 'Not set') ?></strong></div>
                <div class="en-info-field"><span>Year &amp; Section</span><strong><?= $studentDetail['section'] !== null ? esc($studentDetail['section']['year_level'] . ' · ' . $studentDetail['section']['section']) : 'Not assigned' ?></strong></div>
                <div class="en-info-field"><span>Curriculum</span><strong><?= esc($studentDetail['curriculum_code'] ?? 'Not assigned') ?></strong></div>
                <div class="en-info-field"><span>Date of Birth</span><strong><?= esc($studentDetail['date_of_birth'] ?? 'Not set') ?></strong></div>
                <div class="en-info-field"><span>Gender</span><strong><?= esc($studentDetail['gender'] ?? 'Not set') ?></strong></div>
                <div class="en-info-field"><span>Home Address</span><strong><?= esc($studentDetail['home_address'] ?? 'Not set') ?></strong></div>
                <div class="en-info-field"><span>City</span><strong><?= esc($studentDetail['city'] ?? 'Not set') ?></strong></div>
                <div class="en-info-field"><span>Emergency Contact</span><strong><?= esc($studentDetail['emergency_contact_name'] ?? 'Not set') ?></strong></div>
                <div class="en-info-field"><span>Emergency Contact No.</span><strong><?= esc($studentDetail['emergency_contact_number'] ?? 'Not set') ?></strong></div>
            </div>
        <?php endif ?>
    </div>

    <?php if ($status === 'draft'): ?>
        <?php if (! $windowOpen): ?>
            <div class="en-splash">
                <span class="material-symbols-outlined en-splash__icon" aria-hidden="true">event_busy</span>
                <h3>Enlistment is not yet open</h3>
                <p>Pre-registration for <?= esc($enlistTerm) ?> hasn't started yet. Check back once the window opens.</p>
            </div>
        <?php elseif (! $eligible): ?>
            <div class="en-splash en-splash--blocked">
                <span class="material-symbols-outlined en-splash__icon" aria-hidden="true">block</span>
                <h3>Unable to enlist online</h3>
                <p class="en-splash__warning">You have an outstanding balance of &#8369;<?= number_format($balance, 2) ?>.</p>
                <p>Please settle your balance with the Finance office, or contact the registrar, before enlisting online.</p>
            </div>
        <?php else: ?>
            <!-- Course Selection -->
            <div class="ac-card" style="margin-bottom:16px;">
                <div class="en-section-head">
                    <div class="ac-dept-name">Course Selection</div>
                    <div class="en-section-head__right">
                        <?php if ($dueSubjects !== []): ?>
                            <label class="en-select-all">
                                <span class="en-select-check"><input type="checkbox" id="enSelectAll" form="enCourseForm"></span>
                                <span>Select all</span>
                            </label>
                        <?php endif ?>
                        <span class="en-units-pill">Units: <?= esc((string) $unitsUsed) ?> / <?= esc((string) $cap) ?></span>
                    </div>
                </div>
                <p class="en-units-note">Subjects your curriculum says you still need.</p>

                <?php if ($dueSubjects === []): ?>
                    <div class="ac-empty-block">Nothing left to enlist in right now — either you're all caught up, or no curriculum is assigned to your record yet.</div>
                <?php else: ?>
                    <form method="post" action="<?= site_url('student/enlistment/add-items') ?>" id="enCourseForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="enlistment_id" value="<?= (int) $enlistment['id'] ?>">
                    <?php foreach ($dueSubjects as $subj): ?>
                        <?php
                            $subjectInCartIds = array_filter($itemIds, static fn (string $id): bool => str_ends_with($id, '|' . $subj['code']));
                            $subjectInCart    = $subjectInCartIds !== [];
                        ?>
                        <div class="en-subject">
                            <div class="en-subject__head">
                                <div>
                                    <span class="en-subject__code"><?= esc($subj['code']) ?></span>
                                    <span class="en-subject__title"><?= esc($subj['title']) ?></span>
                                    <span class="en-subject__units"><?= esc((string) $subj['units']) ?> units</span>
                                </div>
                                <div class="en-subject__badges">
                                    <?php if ($subj['has_lecture']): ?><span class="en-check" aria-label="Has lecture">L</span><?php endif ?>
                                    <?php if ($subj['has_lab']): ?><span class="en-check en-check--lab" aria-label="Has laboratory">Lab</span><?php endif ?>
                                    <?php if (in_array($subj['status'], ['failed', 'unresolved'], true)): ?>
                                        <span class="en-badge en-badge--retake">Retake</span>
                                    <?php endif ?>
                                    <?php if (! empty($subj['override_granted'])): ?>
                                        <span class="en-badge en-badge--waived">Requirement Waived</span>
                                    <?php endif ?>
                                </div>
                            </div>
                            <?php if (! empty($subj['corequisites'])): ?>
                                <p class="en-coreq-note"><span class="material-symbols-outlined" aria-hidden="true">link</span>Pairs with: <?= esc(implode(', ', $subj['corequisites'])) ?> — must both be selected together.</p>
                            <?php endif ?>

                            <?php if ($subj['offerings'] === []): ?>
                                <div class="en-muted" style="padding:10px 0;">
                                    Not yet offered this term &mdash; check back once your chairperson schedules it.
                                </div>
                            <?php else: ?>
                                <div class="en-table-scroll">
                                <table class="ac-table en-class-table">
                                    <thead>
                                        <tr>
                                            <th>Section</th>
                                            <th>Day &amp; Time</th><th>Room</th><th>Instructor</th>
                                            <th>Slots</th><th>Select</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($subj['offerings'] as $off): ?>
                                        <?php $rowInCart = in_array($off['section_id'] . '|' . $subj['code'], $itemIds, true); ?>
                                        <tr<?= (! $rowInCart && ! $subjectInCart) ? ' class="en-row-selectable"' : '' ?>>
                                            <td data-label="Section"><?= esc($off['section_label']) ?></td>
                                            <td data-label="Day & Time">
                                                <?php if ($off['meetings'] === []): ?><span class="en-muted">TBA</span><?php endif ?>
                                                <?php foreach ($off['meetings'] as $m): ?>
                                                    <div class="en-meeting"><?= esc($DAY_NAMES[$m['day']] ?? '?') ?> <?= esc($m['start']) ?>&ndash;<?= esc($m['end']) ?></div>
                                                <?php endforeach ?>
                                            </td>
                                            <td data-label="Room"><?php foreach ($off['meetings'] as $m): ?><div class="en-meeting"><?= esc($m['room'] ?: 'Room to be assigned') ?></div><?php endforeach ?></td>
                                            <td data-label="Instructor"><?php foreach ($off['meetings'] as $m): ?><div class="en-meeting"><?= esc($m['prof'] ?: 'Instructor to be assigned') ?></div><?php endforeach ?></td>
                                            <td data-label="Slots">
                                                <?php if ($off['capacity'] === null): ?>
                                                    <span class="ac-pill ac-pill--neutral">Unlimited</span>
                                                <?php else: ?>
                                                    <?php
                                                        $slotsAvailable = max(0, $off['available']);
                                                        $slotsFillPct   = $off['capacity'] > 0 ? $slotsAvailable / $off['capacity'] : 0;
                                                        $slotsClass     = $slotsAvailable <= 0 ? 'en-slots--full' : ($slotsFillPct <= 0.2 ? 'ac-pill--warning' : 'ac-pill--success');
                                                    ?>
                                                    <span class="ac-pill <?= esc($slotsClass) ?>"><span class="en-slots-dot" aria-hidden="true"></span><?= esc((string) $slotsAvailable) ?> / <?= esc((string) $off['capacity']) ?></span>
                                                <?php endif ?>
                                            </td>
                                            <td data-label="Select" class="en-action-cell">
                                                <?php if ($rowInCart): ?>
                                                    <span class="ac-pill ac-pill--success">Selected</span>
                                                <?php elseif ($subjectInCart): ?>
                                                    <span class="en-muted">&mdash;</span>
                                                <?php else: ?>
                                                    <label class="en-select-check">
                                                        <input type="checkbox" name="selections[]" value="<?= (int) $off['section_id'] ?>|<?= esc($subj['code'], 'attr') ?>">
                                                        <span class="en-sr-only">Select <?= esc($subj['code']) ?> &mdash; <?= esc($off['section_label']) ?></span>
                                                    </label>
                                                <?php endif ?>
                                            </td>
                                        </tr>
                                    <?php endforeach ?>
                                    </tbody>
                                </table>
                                </div>
                            <?php endif ?>
                        </div>
                    <?php endforeach ?>
                        <button type="submit" class="ac-btn ac-btn-primary en-add-selected-btn">Add Selected Subjects</button>
                    </form>
                <?php endif ?>
            </div>

            <?php if ($blockedSubjects !== [] || $exceptionRequests !== [] || (int) $unitsUsed >= (int) $cap): ?>
            <!-- Overload / Prerequisite Exception Requests -->
            <div class="ac-card" style="margin-bottom:16px;">
                <div class="en-section-head">
                    <div class="ac-dept-name">Overload &amp; Prerequisite Exceptions</div>
                </div>
                <p class="en-units-note">Blocked by the unit cap or a missing prerequisite? Submit a request below — your chairperson will review it.</p>

                <?php if ($exceptionRequests !== []): ?>
                    <div class="en-table-scroll" style="margin-bottom:14px;">
                    <table class="ac-table en-mini-table">
                        <thead><tr><th>Type</th><th>Subject / Units</th><th>Reason</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($exceptionRequests as $req): ?>
                            <?php
                                $statusClass = ['pending' => 'ac-pill--warning', 'approved' => 'ac-pill--success', 'denied' => 'en-slots--full'][$req['status']] ?? 'ac-pill--neutral';
                            ?>
                            <tr>
                                <td data-label="Type"><?= $req['type'] === 'overload' ? 'Overload' : 'Prerequisite' ?></td>
                                <td data-label="Subject / Units"><?= $req['type'] === 'overload' ? esc($req['requested_units']) . ' extra unit(s)' : esc($req['subject_code'] ?? '—') ?></td>
                                <td data-label="Reason"><?= esc($req['reason']) ?></td>
                                <td data-label="Status"><span class="ac-pill <?= esc($statusClass) ?>"><?= esc(ucfirst($req['status'])) ?></span></td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif ?>

                <?php foreach ($blockedSubjects as $blocked): ?>
                    <?php $alreadyRequested = array_filter($exceptionRequests, static fn (array $r): bool => $r['type'] === 'prerequisite' && $r['subject_code'] === $blocked['code'] && $r['status'] === 'pending'); ?>
                    <div class="en-subject">
                        <div class="en-subject__head">
                            <div>
                                <span class="en-subject__code"><?= esc($blocked['code']) ?></span>
                                <span class="en-subject__title"><?= esc($blocked['title']) ?></span>
                            </div>
                        </div>
                        <p class="en-coreq-note"><span class="material-symbols-outlined" aria-hidden="true">block</span>Missing prerequisite(s): <?= esc(implode(', ', $blocked['missing_prerequisites'])) ?></p>
                        <?php if ($alreadyRequested !== []): ?>
                            <span class="ac-pill ac-pill--warning">Request pending review</span>
                        <?php else: ?>
                            <form method="post" action="<?= site_url('student/enlistment/request-exception') ?>" class="en-submit-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="type" value="prerequisite">
                                <input type="hidden" name="subject_code" value="<?= esc($blocked['code'], 'attr') ?>">
                                <input type="text" name="reason" placeholder="Reason for requesting this exception" required style="flex:1; min-width:220px; padding:8px 10px; border:1px solid #ccd7e8; border-radius:6px; font-size:12.5px;">
                                <button type="submit" class="ac-btn-outline">Request Exception</button>
                            </form>
                        <?php endif ?>
                    </div>
                <?php endforeach ?>

                <?php $overloadPending = array_filter($exceptionRequests, static fn (array $r): bool => $r['type'] === 'overload' && $r['status'] === 'pending'); ?>
                <?php if ((int) $unitsUsed >= (int) $cap): ?>
                    <div class="en-subject">
                        <div class="en-subject__head">
                            <div>
                                <span class="en-subject__title">Need more units than the <?= esc((string) $cap) ?>-unit cap allows?</span>
                            </div>
                        </div>
                        <?php if ($overloadPending !== []): ?>
                            <span class="ac-pill ac-pill--warning">Overload request pending review</span>
                        <?php else: ?>
                            <form method="post" action="<?= site_url('student/enlistment/request-exception') ?>" class="en-submit-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="type" value="overload">
                                <input type="number" step="0.5" min="0.5" name="requested_units" placeholder="Extra units needed" required style="width:140px; padding:8px 10px; border:1px solid #ccd7e8; border-radius:6px; font-size:12.5px;">
                                <input type="text" name="reason" placeholder="Reason for requesting an overload" required style="flex:1; min-width:220px; padding:8px 10px; border:1px solid #ccd7e8; border-radius:6px; font-size:12.5px;">
                                <button type="submit" class="ac-btn-outline">Request Overload</button>
                            </form>
                        <?php endif ?>
                    </div>
                <?php endif ?>
            </div>
            <?php endif ?>

            <!-- Review & Submit -->
            <div class="ac-card">
                <div class="en-section-head">
                    <div class="ac-dept-name">Review &amp; Submit</div>
                    <span class="en-units-pill">Units: <?= esc((string) $unitsUsed) ?> / <?= esc((string) $cap) ?></span>
                </div>
                <?php if ($items === []): ?>
                    <div class="ac-empty-block">You haven't selected any subjects yet. Choose from the list above to get started.</div>
                <?php else: ?>
                    <div class="en-table-scroll">
                    <table class="ac-table en-mini-table">
                        <thead><tr><th>Subject</th><th>Year/Section</th><th>Units</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td data-label="Subject"><?= esc($item['subject_code']) ?></td>
                                <td data-label="Year/Section"><?= esc($item['year_level']) ?> &middot; <?= esc($item['section']) ?></td>
                                <td data-label="Units"><?= esc($item['units']) ?></td>
                                <td data-label="Action" class="en-action-cell">
                                    <form method="post" action="<?= site_url('student/enlistment/remove-item') ?>" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="enlistment_id" value="<?= (int) $enlistment['id'] ?>">
                                        <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                        <button type="submit" class="ac-btn-outline">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                    </div>

                    <form method="post" action="<?= site_url('student/enlistment/submit') ?>" class="en-submit-form" id="enSubmitForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="enlistment_id" value="<?= (int) $enlistment['id'] ?>">
                        <button type="submit" class="ac-btn ac-btn-primary">Submit for Review</button>
                    </form>
                <?php endif ?>
            </div>
        <?php endif ?>
    <?php elseif (in_array($status, ['submitted', 'chair_recommended', 'dean_noted'], true)): ?>
        <!-- Status Tracker -->
        <div class="ac-card">
            <div class="en-pending-banner">
                <span class="material-symbols-outlined" aria-hidden="true">hourglass_top</span>
                <div>
                    <strong>Pending Approval</strong>
                    <p>Your enlistment is being reviewed. You can't edit your subjects while it's in review — a notification will let you know once a decision is made.</p>
                </div>
            </div>
            <div class="en-table-scroll">
            <table class="ac-table en-mini-table">
                <thead><tr><th>Subject</th><th>Year/Section</th><th>Units</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr><td data-label="Subject"><?= esc($item['subject_code']) ?></td><td data-label="Year/Section"><?= esc($item['year_level']) ?> &middot; <?= esc($item['section']) ?></td><td data-label="Units"><?= esc($item['units']) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
            </div>
            <form method="post" action="<?= site_url('student/enlistment/send-reminder') ?>" class="en-submit-form">
                <?= csrf_field() ?>
                <input type="hidden" name="enlistment_id" value="<?= (int) $enlistment['id'] ?>">
                <button type="submit" class="ac-btn-outline">Send Reminder</button>
            </form>
        </div>
    <?php elseif ($status === 'enrolled'): ?>
        <div class="ac-card">
            <div class="en-splash en-splash--success">
                <span class="material-symbols-outlined en-splash__icon" aria-hidden="true">check_circle</span>
                <h3>You're enrolled</h3>
                <p>Your approved subjects are now on <a href="<?= site_url('student/schedule') ?>">My Schedule</a>, and your tuition assessment is on <a href="<?= site_url('student/tuition') ?>">Tuition &amp; Fees</a>.</p>
            </div>
            <?php if (! empty($conversionFailures)): ?>
                <div class="en-splash en-splash--blocked" style="margin-top:12px;">
                    <span class="material-symbols-outlined en-splash__icon" aria-hidden="true">error</span>
                    <h3>Some subjects could not be enrolled</h3>
                    <p>Everything else on your cart went through, but the following didn't make it — contact the registrar if you need another section:</p>
                    <ul style="text-align:left; margin:8px auto 0; max-width:480px;">
                        <?php foreach ($conversionFailures as $cf): ?>
                            <li><strong><?= esc($cf['subject_code']) ?></strong> — <?= esc($cf['error']) ?></li>
                        <?php endforeach ?>
                    </ul>
                </div>
            <?php endif ?>
            <div class="en-splash-actions">
                <a href="<?= site_url('student/enlistment/print-form') ?>" target="_blank" class="ac-btn ac-btn-primary">Print Student Form</a>
            </div>
        </div>
    <?php elseif ($status === 'conversion_failed'): ?>
        <div class="en-splash en-splash--blocked">
            <span class="material-symbols-outlined en-splash__icon" aria-hidden="true">error</span>
            <h3>Could not complete enrollment</h3>
            <p>Your enlistment was approved but could not be converted to enrollments:</p>
            <?php if (! empty($conversionFailures)): ?>
                <ul style="text-align:left; margin:8px auto 0; max-width:480px;">
                    <?php foreach ($conversionFailures as $cf): ?>
                        <li><strong><?= esc($cf['subject_code']) ?></strong> — <?= esc($cf['error']) ?></li>
                    <?php endforeach ?>
                </ul>
            <?php else: ?>
                <p>Check your notifications for details, or contact the registrar.</p>
            <?php endif ?>
        </div>
    <?php endif ?>

<?php endif ?>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    var form = document.getElementById('enCourseForm');
    if (!form) return;

    var master = document.getElementById('enSelectAll');

    function checkboxes() {
        return Array.prototype.slice.call(form.querySelectorAll('.en-select-check input[type="checkbox"]'));
    }

    function groupOf(cb) {
        return cb.closest('.en-subject');
    }

    function updateRowClass(cb) {
        var tr = cb.closest('tr');
        if (tr) tr.classList.toggle('en-row-selected', cb.checked);

        var scroll = cb.closest('.en-table-scroll');
        if (scroll) scroll.classList.toggle('en-offerings--selected', !!scroll.querySelector('.en-select-check input[type="checkbox"]:checked'));
    }

    // Only one section per subject can ever actually be added (the server
    // rejects a second), so checking one offering in a subject's group
    // clears any other checked offering in that same group instead of
    // letting the student build a submission that's silently half-rejected.
    function enforceSingleInGroup(changed) {
        if (!changed.checked) return;
        var group = groupOf(changed);
        checkboxes().forEach(function (cb) {
            if (cb !== changed && groupOf(cb) === group && cb.checked) {
                cb.checked = false;
                updateRowClass(cb);
            }
        });
    }

    function updateMaster() {
        if (!master) return;
        var groups = Array.prototype.slice.call(document.querySelectorAll('.en-subject'))
            .filter(function (g) { return g.querySelector('.en-select-check input[type="checkbox"]'); });

        if (groups.length === 0) {
            master.checked = false;
            master.indeterminate = false;
            return;
        }

        var selectedGroups = groups.filter(function (g) {
            return !!g.querySelector('.en-select-check input[type="checkbox"]:checked');
        });

        master.checked = selectedGroups.length === groups.length;
        master.indeterminate = selectedGroups.length > 0 && selectedGroups.length < groups.length;
    }

    checkboxes().forEach(function (cb) {
        cb.addEventListener('change', function () {
            enforceSingleInGroup(cb);
            updateRowClass(cb);
            updateMaster();
        });
    });

    // Click anywhere on an offering's row to toggle it — not just the tiny
    // checkbox — while leaving the checkbox's own native click alone so it
    // doesn't get toggled twice.
    form.querySelectorAll('tr.en-row-selectable').forEach(function (tr) {
        tr.addEventListener('click', function (e) {
            if (e.target.closest('.en-select-check')) return;
            var cb = tr.querySelector('.en-select-check input[type="checkbox"]');
            if (!cb) return;
            cb.checked = !cb.checked;
            cb.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });

    if (master) {
        master.addEventListener('change', function () {
            if (master.checked) {
                document.querySelectorAll('.en-subject').forEach(function (group) {
                    var boxes = Array.prototype.slice.call(group.querySelectorAll('.en-select-check input[type="checkbox"]'));
                    if (boxes.length === 0 || boxes.some(function (b) { return b.checked; })) return;
                    boxes[0].checked = true;
                    updateRowClass(boxes[0]);
                });
            } else {
                checkboxes().forEach(function (cb) {
                    cb.checked = false;
                    updateRowClass(cb);
                });
            }
            updateMaster();
        });
    }

    updateMaster();
})();

(function () {
    var submitForm = document.getElementById('enSubmitForm');
    if (!submitForm) return;

    var itemCount = <?= (int) count($items) ?>;
    var unitsUsed  = <?= (int) $unitsUsed ?>;

    submitForm.addEventListener('submit', function (e) {
        // typeof check happens here, not at page-load — interface.js (which
        // defines window.acConfirm) loads with `defer`, so it may not have
        // run yet at the point this inline script block executes, but it is
        // guaranteed to have by the time a user actually clicks submit.
        if (submitForm.dataset.confirmed === '1' || typeof window.acConfirm !== 'function') return;
        e.preventDefault();

        var message = 'Submit ' + itemCount + ' subject' + (itemCount === 1 ? '' : 's') + ' (' + unitsUsed + ' units) for approval? '
            + 'You won\'t be able to change your selections again until a decision is made.';

        window.acConfirm(message, { title: 'Submit for approval?', confirmLabel: 'Submit for Review' }).then(function (ok) {
            if (!ok) return;
            submitForm.dataset.confirmed = '1';
            if (submitForm.requestSubmit) { submitForm.requestSubmit(); } else { submitForm.submit(); }
        });
    });
})();
</script>
<?= $this->endSection() ?>
