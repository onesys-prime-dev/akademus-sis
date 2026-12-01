<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('headerActions') ?>
<a href="<?= site_url('admin/programs/create') ?>" class="ac-btn ac-btn-primary">
    <span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">add</span>
    <span>Add Program</span>
</a>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Programs</h2>
        <p class="ac-page-header__sub">Degree programs offered across colleges — the basis for curricula and student sections.</p>
    </div>
</div>

<?php if (session()->has('message')): ?>
    <div class="ac-notice" style="margin-bottom:16px;">
        <span class="material-symbols-outlined" style="font-size:16px; color:var(--color-success); margin-top:1px;" aria-hidden="true">check_circle</span>
        <span class="ac-notice__text"><?= esc(session('message')) ?></span>
    </div>
<?php endif ?>

<?php if (empty($programs)): ?>
    <div class="ac-empty-block">
        <span class="material-symbols-outlined" aria-hidden="true">workspace_premium</span>
        <p>No programs yet.</p>
        <p style="margin-top:6px;"><a href="<?= site_url('admin/programs/create') ?>">Add the first program</a> to get started.</p>
    </div>
<?php else: ?>
    <?php $activeCount = count(array_filter($programs, static fn (array $p) => (bool) $p['is_active'])); ?>
    <div class="ac-stat-grid" style="margin-bottom:20px;">
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">workspace_premium</span><span>Total Programs</span></div>
            <div class="ac-metric-card__value"><?= count($programs) ?></div>
        </div>
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px; color:var(--color-success);" aria-hidden="true">check_circle</span><span>Active</span></div>
            <div class="ac-metric-card__value"><?= $activeCount ?></div>
        </div>
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">pause_circle</span><span>Inactive</span></div>
            <div class="ac-metric-card__value"><?= count($programs) - $activeCount ?></div>
        </div>
    </div>

    <div class="ac-dtable ac-prtable">
        <div class="ac-dtable__head">
            <div>Code</div>
            <div>Name</div>
            <div>Description</div>
            <div>Status</div>
            <div style="text-align:right;">Actions</div>
        </div>
        <?php foreach ($programs as $program): ?>
            <div class="ac-dtable__row">
                <div data-label="Code"><span class="ac-cell-bold"><?= esc($program['program_code']) ?></span></div>
                <div data-label="Name"><?= esc($program['program_name']) ?></div>
                <div class="ac-cell-muted" data-label="Description"><?= esc($program['description']) ?: '—' ?></div>
                <div data-label="Status">
                    <span class="ac-status-dot <?= $program['is_active'] ? 'ac-status-dot--active' : 'ac-status-dot--inactive' ?>">
                        <?= $program['is_active'] ? 'Active' : 'Inactive' ?>
                    </span>
                </div>
                <div class="ac-actions-cell" data-label="Actions">
                    <a href="<?= site_url('admin/programs/edit/' . $program['program_id']) ?>" class="ac-btn-outline">Edit</a>
                    <form method="post" action="<?= site_url('admin/programs/toggle-status/' . $program['program_id']) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="ac-btn-outline" data-confirm="Change program status?">
                            <?= $program['is_active'] ? 'Deactivate' : 'Activate' ?>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach ?>
    </div>
<?php endif ?>

<?= $this->endSection() ?>
