<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('headerActions') ?>
<button type="button" onclick="acOpenModal('modalEditDetails')" class="ac-btn ac-btn-secondary">
    <span class="material-symbols-outlined" style="font-size:18px;">edit</span>
    <span>Edit Details</span>
</button>
<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/dean-college.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/dean-college.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <span class="mc-eyebrow"><span class="material-symbols-outlined">account_balance</span> My College</span>
        <h1 class="ac-page-header__title"><?= esc($college['name']) ?></h1>
        <p class="ac-page-header__sub">
            <?= esc($college['location'] ?: 'Location not set') ?><?= $college['established_year'] ? ' &middot; Established ' . esc($college['established_year']) : '' ?>
        </p>
    </div>
    <span class="mc-code-pill"><?= esc($college['code']) ?></span>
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
                <div class="ac-metric-card__icon"><span class="material-symbols-outlined icon-fill">hub</span></div>
                <span style="font-size:11px; font-weight:800; letter-spacing:.04em; text-transform:uppercase;">Departments</span>
            </div>
            <div class="ac-metric-card__value"><?= count($subDepartments) ?></div>
        </div>

    </div>

    <div class="ac-panel mc-dept-panel">
        <div class="ac-panel__head">
            <h3><span class="material-symbols-outlined" style="vertical-align:-5px; color:var(--color-primary); margin-right:6px;">hub</span>Departments <span class="mc-code-pill"><?= count($subDepartments) ?></span></h3>
            <button type="button" onclick="acOpenModal('modalAddDept')" class="ac-btn-outline">+ Add Department</button>
        </div>
        <div>
            <?php if (empty($subDepartments)): ?>
                <div class="mc-dept-empty">
                    <span class="material-symbols-outlined">domain_add</span>
                    <strong>No departments yet</strong>
                    <span>Add the first department to start organizing your college.</span>
                </div>
            <?php else: ?>
                <?php foreach ($subDepartments as $dept): ?>
                    <a href="<?= site_url('dean/college/departments/' . $dept['dept_id']) ?>" class="ac-program-row" style="text-decoration:none; cursor:pointer; <?= $dept['is_active'] ? '' : 'opacity:.6;' ?>">
                        <div class="ac-program-row__left">
                            <div class="ac-program-icon"><span class="material-symbols-outlined">domain</span></div>
                            <div>
                                <p class="ac-program-title"><?= esc($dept['code']) ?> &middot; <?= esc($dept['name']) ?></p>
                                <p class="ac-program-sub">
                                    <?= $dept['chair'] ? 'Chair: ' . esc($dept['chair']['username']) : 'No chairperson' ?>
                                    &bull; <?= esc($dept['faculty_count']) ?> faculty
                                    &bull; <?= esc($dept['program_count']) ?> program<?= $dept['program_count'] === 1 ? '' : 's' ?>
                                    <?php if (! $dept['is_active']): ?>
                                        &bull; <span style="color:#747686; font-weight:700;">Inactive</span>
                                    <?php endif ?>
                                </p>
                            </div>
                        </div>
                        <span class="material-symbols-outlined mc-program-row__arrow">arrow_forward</span>
                    </a>
                <?php endforeach ?>
            <?php endif ?>
        </div>
    </div>

</div>

<!-- Edit details modal -->
<div class="ac-modal" id="modalEditDetails">
    <div class="ac-modal__panel">
        <div class="ac-modal__header">
            <div class="ac-modal__title">Edit College Details</div>
            <button type="button" onclick="acCloseModal('modalEditDetails')" class="ac-modal__close">
                <span class="material-symbols-outlined" style="font-size:18px;">close</span>
            </button>
        </div>

        <form method="post" action="<?= site_url('dean/college/' . $college['college_id'] . '/update') ?>">
            <?= csrf_field() ?>
            <div class="ac-modal__body">
                <div class="ac-field">
                    <label>College Name</label>
                    <input type="text" name="name" class="ac-input" value="<?= esc($college['name']) ?>" required>
                </div>
                <div class="ac-field">
                    <label>Location</label>
                    <input type="text" name="location" class="ac-input" placeholder="North Campus, Building 4" value="<?= esc($college['location'] ?? '') ?>">
                </div>
                <div class="ac-field">
                    <label>Established Year</label>
                    <input type="number" name="established_year" class="ac-input" placeholder="1985" value="<?= esc($college['established_year'] ?? '') ?>">
                </div>
                <div class="ac-notice">
                    <span class="material-symbols-outlined" style="font-size:14px; color:var(--color-info); margin-top:1px;">info</span>
                    <span class="ac-notice__text">College code (<?= esc($college['code']) ?>) is set by an administrator and can't be changed here.</span>
                </div>
            </div>
            <div class="ac-modal__actions">
                <button type="button" onclick="acCloseModal('modalEditDetails')" class="ac-btn ac-btn-secondary">Cancel</button>
                <button type="submit" class="ac-btn ac-btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Add department modal -->
<div class="ac-modal" id="modalAddDept">
    <div class="ac-modal__panel">
        <div class="ac-modal__header">
            <div>
                <div class="ac-modal__title">Add Department</div>
                <div class="ac-modal__subtitle">Adds a new department under <?= esc($college['name']) ?>.</div>
            </div>
            <button type="button" onclick="acCloseModal('modalAddDept')" class="ac-modal__close">
                <span class="material-symbols-outlined" style="font-size:18px;">close</span>
            </button>
        </div>

        <form method="post" action="<?= site_url('dean/college/' . $college['college_id'] . '/departments') ?>">
            <?= csrf_field() ?>
            <div class="ac-modal__body">
                <div class="ac-field">
                    <label>Department Code</label>
                    <input type="text" name="dept_code" class="ac-input" placeholder="CS-DEPT" value="<?= old('dept_code') ?>" required>
                </div>
                <div class="ac-field">
                    <label>Department Name</label>
                    <input type="text" name="dept_name" class="ac-input" placeholder="Department of Computer Studies" value="<?= old('dept_name') ?>" required>
                </div>
            </div>
            <div class="ac-modal__actions">
                <button type="button" onclick="acCloseModal('modalAddDept')" class="ac-btn ac-btn-secondary">Cancel</button>
                <button type="submit" class="ac-btn ac-btn-primary">Add</button>
            </div>
        </form>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if (session('errors')): ?>
<script>
    <?php if (old('dept_code') || old('dept_name')): ?>
        document.getElementById('modalAddDept').classList.add('is-open');
    <?php else: ?>
        document.getElementById('modalEditDetails').classList.add('is-open');
    <?php endif ?>
</script>
<?php endif ?>
<?= $this->endSection() ?>
