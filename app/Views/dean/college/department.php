<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/chair-assignment.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/chair-assignment.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/pages/dean-college.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/dean-college.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-breadcrumb">
    <a href="<?= site_url('dean/college') ?>">My College</a>
    <span class="material-symbols-outlined">chevron_right</span>
    <a href="<?= site_url('dean/college/' . $college['college_id']) ?>"><?= esc($college['name']) ?></a>
    <span class="material-symbols-outlined">chevron_right</span>
    <span class="current"><?= esc($department['name']) ?></span>
</div>

<div class="ac-page-header mc-page-header">
    <div>
        <span class="mc-eyebrow"><span class="material-symbols-outlined">domain</span> Department</span>
        <h1 class="ac-page-header__title"><?= esc($department['name']) ?></h1>
        <p class="ac-page-header__sub">
            <span class="mc-code-pill"><?= esc($department['code']) ?></span>
            <span class="ac-status-dot <?= $department['is_active'] ? 'ac-status-dot--active' : 'ac-status-dot--inactive' ?>" style="margin-left:8px;">
                <?= $department['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
        </p>
    </div>
</div>

<!-- Chairperson spotlight — the one thing on this page a dean most needs to act on -->
<div class="mc-chair-hero <?= $department['chairs'] ? '' : 'mc-chair-hero--empty' ?>">
    <div class="mc-chair-hero__left">
        <div class="mc-chair-hero__icon">
            <span class="material-symbols-outlined"><?= $department['chairs'] ? 'supervisor_account' : 'person_off' ?></span>
        </div>
        <div>
            <span class="mc-chair-hero__label">Department Chairperson</span>
            <?php if ($department['chairs']): ?>
                <div class="mc-chair-list">
                    <?php foreach ($department['chairs'] as $c): ?>
                        <span class="mc-chair-pill">
                            <?= esc($c['username']) ?><?= $c['is_primary'] ? '' : ' (shared)' ?>
                            <form method="post" action="<?= site_url('dean/college/departments/' . $department['dept_id'] . '/chair/' . $c['id'] . '/remove') ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="mc-chair-pill__remove" title="Remove <?= esc($c['username'], 'attr') ?> as chairperson" data-confirm="Remove <?= esc($c['username'], 'attr') ?> as chairperson of <?= esc($department['name'], 'attr') ?>?">
                                    <span class="material-symbols-outlined">close</span>
                                </button>
                            </form>
                        </span>
                    <?php endforeach ?>
                </div>
            <?php else: ?>
                <strong>No chairperson assigned yet</strong>
                <p>This department has no one leading it. Assign a faculty member, or invite someone new.</p>
            <?php endif ?>
        </div>
    </div>
    <button type="button" id="chairAssignBtn" onclick="acOpenModal('modalChair')" class="ac-btn <?= $department['chair'] ? 'ac-btn-secondary' : 'ac-btn-primary' ?>">
        <span class="material-symbols-outlined" style="font-size:18px;"><?= $department['chair'] ? 'sync_alt' : 'person_add' ?></span>
        <span><?= $department['chair'] ? 'Reassign Chairperson' : 'Assign Chairperson' ?></span>
    </button>
</div>

<div class="ac-detail-grid">

    <div class="ac-metric-stack">

        <div class="ac-metric-card">
            <div class="ac-metric-card__top">
                <div class="ac-metric-card__icon"><span class="material-symbols-outlined icon-fill">groups</span></div>
                <span style="font-size:11px; font-weight:800; letter-spacing:.04em; text-transform:uppercase;">Total Students</span>
            </div>
            <div class="ac-metric-card__value"><?= esc($studentCount) ?></div>
        </div>

        <div class="ac-metric-card">
            <div class="ac-metric-card__top">
                <div class="ac-metric-card__icon"><span class="material-symbols-outlined icon-fill">badge</span></div>
                <span style="font-size:11px; font-weight:800; letter-spacing:.04em; text-transform:uppercase;">Faculty Members</span>
            </div>
            <div class="ac-metric-card__value"><?= esc($facultyCount) ?></div>
        </div>

        <div class="ac-metric-card">
            <div class="ac-metric-card__top">
                <span class="material-symbols-outlined" style="color:var(--color-text-secondary);">account_balance</span>
                <span style="font-size:11px; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:var(--color-text-secondary);">College</span>
            </div>
            <p class="ac-metric-card__text"><?= esc($college['name']) ?> (<?= esc($college['code']) ?>)</p>
            <p class="ac-metric-card__note"><a href="<?= site_url('dean/college/' . $college['college_id']) ?>" style="color:var(--color-primary); text-decoration:none;">View college &rarr;</a></p>
        </div>

    </div>

    <div style="display:flex; flex-direction:column; gap:16px;">

        <!-- Faculty members — hiring and primary-department changes stay with the
     chairperson/Admin; a dean may only add/remove the lighter secondary
     "also teaches" access this page's own actions grant (see
     Dean\CollegeController::addFacultyAccess()/removeFacultyAccess()). -->
        <div class="ac-panel mc-dept-panel">
            <div class="ac-panel__head">
                <h3><span class="material-symbols-outlined" style="vertical-align:-5px; color:var(--color-primary); margin-right:6px;">badge</span>Faculty Members <span class="mc-code-pill"><?= count($facultyMembers) ?></span></h3>
                <?php if (! $deanAlreadyFaculty): ?>
                    <form method="post" action="<?= site_url('dean/college/departments/' . $department['dept_id'] . '/add-faculty-access') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="ac-btn-outline" title="Lets you appear in the instructor list for this department">+ Add Myself as Faculty</button>
                    </form>
                <?php endif ?>
            </div>
            <div>
                <?php if (empty($facultyMembers)): ?>
                    <div class="mc-dept-empty">
                        <span class="material-symbols-outlined">person_search</span>
                        <strong>No faculty members yet</strong>
                        <span>Faculty are added by the department's chairperson once one is assigned.</span>
                    </div>
                <?php else: ?>
                    <?php foreach ($facultyMembers as $fm): ?>
                        <?php
                        $primaryAff   = null;
                        $secondaryAff = [];
                        foreach ($fm['affiliations'] as $aff) {
                            if ($aff['is_primary']) { $primaryAff = $aff; } else { $secondaryAff[] = $aff; }
                        }
                        ?>
                        <div class="ac-program-row">
                            <div class="ac-program-row__left">
                                <?php $fmPhotoUrl = avatar_photo_url((int) $fm['id'], $fm['photo_mime'] ?? null); ?>
                                <div class="ac-avatar" style="<?= $fmPhotoUrl === null ? 'background:' . esc(avatar_color($fm['username']), 'attr') . ';color:#fff;' : '' ?>">
                                    <?php if ($fmPhotoUrl !== null): ?>
                                        <img src="<?= esc($fmPhotoUrl) ?>" alt="">
                                    <?php else: ?>
                                        <?= esc(strtoupper(substr($fm['username'], 0, 1))) ?>
                                    <?php endif ?>
                                </div>
                                <div>
                                    <p class="ac-program-title"><?= esc($fm['username']) ?></p>
                                    <p class="ac-program-sub"><?= esc($fm['email']) ?></p>
                                    <p class="ac-program-sub" style="margin-top:3px;">
                                        <?php if ($primaryAff): ?>
                                            <span style="color:var(--color-text-secondary);">Home department: <strong style="color:var(--color-text-primary);"><?= esc($primaryAff['name']) ?></strong></span>
                                        <?php endif ?>
                                        <?php if ($secondaryAff !== []): ?>
                                            <span style="margin-left:8px; color:var(--color-text-secondary);">Also teaches: <?= esc(implode(', ', array_column($secondaryAff, 'name'))) ?></span>
                                        <?php endif ?>
                                    </p>
                                </div>
                            </div>
                            <div style="display:flex; align-items:center; gap:10px;">
                                <?php if ($fm['employment_status']): ?>
                                    <span class="ac-status-dot" style="background:#eef2ff; color:#4338ca;">
                                        <?= $fm['employment_status'] === 'full_time' ? 'Full-Time' : 'Part-Time' ?>
                                    </span>
                                <?php endif ?>
                                <span class="ac-status-dot <?= $fm['active'] ? 'ac-status-dot--active' : 'ac-status-dot--pending' ?>">
                                    <?= $fm['active'] ? 'Active' : 'Invited' ?>
                                </span>
                                <form method="post" action="<?= site_url('dean/college/departments/' . $department['dept_id'] . '/remove-faculty-access') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int) $fm['id'] ?>">
                                    <button type="submit" class="ac-icon-action ac-icon-action--danger" title="Remove faculty access" data-confirm="Remove <?= esc($fm['username'], 'attr') ?>'s faculty access to this department? A secondary affiliation is removed outright; their home department is never removed this way.">
                                        <span class="material-symbols-outlined" style="font-size:16px;">person_remove</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach ?>
                <?php endif ?>
            </div>
            <?php
            $alreadyHereIds  = array_column($facultyMembers, 'id');
            $addableExisting = array_values(array_filter($staffCandidates, static fn (array $u): bool => ! in_array($u['id'], $alreadyHereIds, true)));
            ?>
            <?php if ($addableExisting !== []): ?>
                <form method="post" action="<?= site_url('dean/college/departments/' . $department['dept_id'] . '/add-faculty-access') ?>" style="display:flex; gap:8px; padding:14px 20px; border-top:1px solid var(--color-border);">
                    <select name="user_id" class="ac-input" required>
                        <option value="">Add an existing staff member as faculty here…</option>
                        <?php foreach ($addableExisting as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= esc($u['username']) ?><?= $u['email'] !== null ? ' — ' . esc($u['email']) : '' ?></option>
                        <?php endforeach ?>
                    </select>
                    <?= csrf_field() ?>
                    <button type="submit" class="ac-btn ac-btn-secondary" style="white-space:nowrap;">Add</button>
                </form>
            <?php endif ?>
        </div>

        <!-- Programs (read-only — curriculum/program ownership stays with Admin) -->
        <div class="ac-panel mc-dept-panel">
            <div class="ac-panel__head">
                <h3><span class="material-symbols-outlined" style="vertical-align:-5px; color:var(--color-primary); margin-right:6px;">local_library</span>Programs <span class="mc-code-pill"><?= count($programs) ?></span></h3>
            </div>
            <div>
                <?php if (empty($programs)): ?>
                    <div class="mc-dept-empty">
                        <span class="material-symbols-outlined">menu_book</span>
                        <strong>No programs yet</strong>
                        <span>Programs are added to a department by an administrator.</span>
                    </div>
                <?php else: ?>
                    <?php foreach ($programs as $program): ?>
                        <div class="ac-program-row">
                            <div class="ac-program-row__left">
                                <div class="ac-program-icon"><span class="material-symbols-outlined">school</span></div>
                                <div>
                                    <p class="ac-program-title"><?= esc($program['program_name']) ?></p>
                                    <p class="ac-program-sub"><?= esc($program['program_code']) ?></p>
                                </div>
                            </div>
                            <span class="ac-status-dot <?= $program['is_active'] ? 'ac-status-dot--active' : 'ac-status-dot--inactive' ?>">
                                <?= $program['is_active'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>
                    <?php endforeach ?>
                <?php endif ?>
            </div>
        </div>

    </div>

</div>

<?php
$oldChairUserId   = (int) (old('existing_user_id') ?? 0);
$initialChairMode = old('chair_mode') === 'new' ? 'new' : 'existing';
?>
<!-- Assign / reassign chairperson modal -->
<div class="ac-modal ac-modal--chair" id="modalChair">
    <div class="ac-modal__panel chair-modal">
        <div class="ac-modal__header chair-modal__header">
            <div class="chair-modal__heading">
                <span class="chair-modal__icon material-symbols-outlined" aria-hidden="true">supervisor_account</span>
                <div>
                    <h2 class="ac-modal__title"><?= $department['chair'] ? 'Reassign chairperson' : 'Assign chairperson' ?></h2>
                    <p class="ac-modal__subtitle"><?= $department['chair'] ? 'Choose who leads ' . esc($department['name']) . ' from now on.' : 'Give ' . esc($department['name']) . ' a leader.' ?></p>
                </div>
            </div>
            <button type="button" onclick="acCloseModal('modalChair')" class="ac-modal__close" aria-label="Close">
                <span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">close</span>
            </button>
        </div>

        <form method="post" action="<?= site_url('dean/college/departments/' . $department['dept_id'] . '/store-chair') ?>" id="formChair" data-no-dirty-tracking>
            <?= csrf_field() ?>
            <input type="hidden" name="chair_mode" value="<?= $initialChairMode ?>" id="chairModeValue">

            <div class="ac-modal__body chair-modal__body">
                <div class="chair-mode" id="chairModeSwitch" role="group" aria-label="How to add the chairperson">
                    <button type="button" class="chair-mode__btn<?= $initialChairMode === 'existing' ? ' is-active' : '' ?>" data-chair-mode="existing" aria-pressed="<?= $initialChairMode === 'existing' ? 'true' : 'false' ?>">
                        <span class="material-symbols-outlined" aria-hidden="true">person_search</span>
                        <span class="chair-mode__text"><strong>Promote someone</strong><small>A faculty member in your college</small></span>
                    </button>
                    <button type="button" class="chair-mode__btn<?= $initialChairMode === 'new' ? ' is-active' : '' ?>" data-chair-mode="new" aria-pressed="<?= $initialChairMode === 'new' ? 'true' : 'false' ?>">
                        <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
                        <span class="chair-mode__text"><strong>Invite someone new</strong><small>Create an account for them</small></span>
                    </button>
                </div>

                <div id="chairExistingField" class="chair-existing"<?= $initialChairMode === 'new' ? ' hidden' : '' ?>>
                    <span class="chair-label" id="chairPickerLabel">Chairperson</span>

                    <div class="chair-picker" id="chairPicker" hidden>
                        <div class="chair-picker__search">
                            <span class="material-symbols-outlined" aria-hidden="true">search</span>
                            <input type="search" id="chairUserSearch" class="chair-picker__input" placeholder="Search by name or email…" autocomplete="off" aria-labelledby="chairPickerLabel" aria-controls="chairUserList">
                            <kbd class="chair-picker__kbd" aria-hidden="true">/</kbd>
                        </div>
                        <div class="chair-picker__filters" role="group" aria-label="Filter candidates by role">
                            <button type="button" class="chair-filter" data-chair-filter="chairperson" aria-pressed="false">Chairpersons<span class="chair-filter__count" data-chair-count="chairperson">0</span></button>
                            <button type="button" class="chair-filter" data-chair-filter="faculty" aria-pressed="false">Faculty<span class="chair-filter__count" data-chair-count="faculty">0</span></button>
                            <button type="button" class="chair-filter" data-chair-filter="all" aria-pressed="false">Everyone<span class="chair-filter__count" data-chair-count="all">0</span></button>
                        </div>
                        <div class="chair-picker__list" id="chairUserList" role="listbox" aria-labelledby="chairPickerLabel"></div>
                        <div class="chair-picker__empty" id="chairUserEmpty" hidden>
                            <span class="material-symbols-outlined" aria-hidden="true">person_search</span>
                            <p id="chairUserEmptyText">No staff match your search.</p>
                            <button type="button" class="chair-picker__empty-action" id="chairUserEmptyReset" hidden>Show everyone</button>
                        </div>
                        <p class="chair-picker__foot">
                            <span class="material-symbols-outlined" aria-hidden="true">verified_user</span>
                            <span>Only faculty and chairpersons already in your college are shown.<?php if ($staffCandidates === []): ?> <button type="button" class="chair-link" data-chair-mode-switch="new">Invite someone new instead</button>.<?php endif ?></span>
                        </p>
                    </div>

                    <select name="existing_user_id" id="chairExistingSelect" class="ac-input chair-picker__native" required aria-labelledby="chairPickerLabel">
                        <option value="">Choose a staff member…</option>
                        <?php foreach ($staffCandidates as $u): ?>
                            <?php
                            $shownRoles = array_values(array_intersect($u['roles'], ['chairperson', 'faculty']));
                            $optionText = $u['username']
                                . ($u['email'] !== null ? ' — ' . $u['email'] : '')
                                . ($shownRoles !== [] ? ' (' . implode(', ', $shownRoles) . ')' : '');
                            ?>
                            <option value="<?= (int) $u['id'] ?>"
                                data-name="<?= esc($u['username'], 'attr') ?>"
                                data-email="<?= esc($u['email'] ?? '', 'attr') ?>"
                                data-roles="<?= esc(implode(' ', $shownRoles), 'attr') ?>"
                                data-chair-of="<?= esc(implode(', ', $u['chair_of']), 'attr') ?>"
                                data-current="<?= $u['is_current'] ? '1' : '0' ?>"
                                data-user-id="<?= (int) $u['id'] ?>"
                                data-photo-mime="<?= esc($u['photo_mime'] ?? '', 'attr') ?>"
                                <?= (int) $u['id'] === $oldChairUserId ? 'selected' : '' ?>><?= esc($optionText) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>

                <div id="chairNewFields" class="chair-new"<?= $initialChairMode === 'new' ? '' : ' hidden' ?>>
                    <div class="chair-new__grid">
                        <div class="chair-field">
                            <label for="chairNewName">Full name</label>
                            <div class="chair-field__control">
                                <span class="material-symbols-outlined" aria-hidden="true">badge</span>
                                <input type="text" name="username" id="chairNewName" class="ac-input" placeholder="Prof. Maria Reyes" value="<?= esc(old('username') ?? '') ?>" autocomplete="name">
                            </div>
                        </div>
                        <div class="chair-field">
                            <label for="chairNewEmail">Email address</label>
                            <div class="chair-field__control">
                                <span class="material-symbols-outlined" aria-hidden="true">alternate_email</span>
                                <input type="email" name="email" id="chairNewEmail" class="ac-input" placeholder="name@example.com" value="<?= esc(old('email') ?? '') ?>" autocomplete="email">
                            </div>
                        </div>
                    </div>
                    <div class="chair-new__note">
                        <span class="material-symbols-outlined" aria-hidden="true">mark_email_read</span>
                        <div>
                            <strong>They'll chair <?= esc($department['name']) ?>.</strong>
                            <span>A temporary password is generated and shown to you once saved — share it with them so they can sign in.</span>
                        </div>
                    </div>
                </div>

                <div class="chair-summary-note" id="chairReplaceNote">
                    <span class="material-symbols-outlined" aria-hidden="true">info</span>
                    <span>Existing accounts keep their other roles — this only adds chairperson access here.<?php if ($department['chair']): ?> Assigning someone new replaces the current chairperson.<?php endif ?></span>
                </div>
            </div>

            <div class="ac-modal__actions chair-modal__actions">
                <span class="chair-modal__selection" id="chairSelectedSummary" aria-live="polite"></span>
                <button type="button" onclick="acCloseModal('modalChair')" class="ac-btn ac-btn-secondary">Cancel</button>
                <button type="submit" class="ac-btn ac-btn-primary" id="chairSubmitBtn"
                        data-label-existing="<?= $department['chair'] ? 'Reassign chairperson' : 'Assign chairperson' ?>"
                        data-label-new="Create &amp; assign">
                    <span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">check_circle</span>
                    <span id="chairSubmitLabel"><?= $department['chair'] ? 'Reassign chairperson' : 'Assign chairperson' ?></span>
                </button>
            </div>
        </form>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>window.AVATAR_BASE_URL = <?= json_encode(site_url('avatar')) ?>;</script>
<script src="<?= base_url('assets/js/avatar-helper.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/avatar-helper.js') ?>"></script>
<script src="<?= base_url('assets/js/chair-assignment.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/chair-assignment.js') ?>"></script>
<?php if (session('errors') && old('chair_mode')): ?>
<script>
    (function () {
        if (window.acSetChairMode) window.acSetChairMode(<?= old('chair_mode') === 'new' ? "'new'" : "'existing'" ?>);
        setTimeout(function () {
            if (window.acOpenChairModal) { window.acOpenChairModal(); return; }
            document.getElementById('modalChair').classList.add('is-open');
        }, 0);
    })();
</script>
<?php endif ?>
<?= $this->endSection() ?>
