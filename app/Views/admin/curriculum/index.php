<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('headerActions') ?>
<a href="<?= site_url('admin/curriculum/create') ?>" class="ac-btn ac-btn-primary">
    <span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">add</span>
    <span>Add Curriculum</span>
</a>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Curricula</h2>
        <p class="ac-page-header__sub">Curriculum sets per program and academic year — subjects are assigned to these from Curriculum Subjects.</p>
    </div>
</div>

<?php if (session()->has('message')): ?>
    <div class="ac-notice" style="margin-bottom:16px;">
        <span class="material-symbols-outlined" style="font-size:16px; color:var(--color-success); margin-top:1px;" aria-hidden="true">check_circle</span>
        <span class="ac-notice__text"><?= esc(session('message')) ?></span>
    </div>
<?php endif ?>

<?php if (session()->has('errors')): ?>
    <div class="ac-alert" style="background:var(--color-danger-soft); border-color:var(--color-danger-border); margin-bottom:16px;">
        <span class="material-symbols-outlined" style="color:var(--color-danger);" aria-hidden="true">error</span>
        <div class="ac-alert__text" style="color:var(--color-danger);">
            <?php foreach (session('errors') as $error): ?>
                <p><?= esc($error) ?></p>
            <?php endforeach ?>
        </div>
    </div>
<?php endif ?>

<?php if (empty($curriculum)): ?>
    <div class="ac-empty-block">
        <span class="material-symbols-outlined" aria-hidden="true">auto_stories</span>
        <p>No curricula yet.</p>
        <p style="margin-top:6px;"><a href="<?= site_url('admin/curriculum/create') ?>">Add the first curriculum</a> to get started.</p>
    </div>
<?php else: ?>
    <?php $visibleCount = count(array_filter($curriculum, static fn (array $c) => (bool) $c['is_active'])); ?>
    <div class="ac-stat-grid" style="margin-bottom:20px;">
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">auto_stories</span><span>Total Curricula</span></div>
            <div class="ac-metric-card__value"><?= count($curriculum) ?></div>
        </div>
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px; color:var(--color-success);" aria-hidden="true">visibility</span><span>Visible</span></div>
            <div class="ac-metric-card__value"><?= $visibleCount ?></div>
        </div>
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">visibility_off</span><span>Hidden</span></div>
            <div class="ac-metric-card__value"><?= count($curriculum) - $visibleCount ?></div>
        </div>
    </div>

    <div class="ac-dtable ac-cutable">
        <div class="ac-dtable__head">
            <div>Code</div>
            <div>Curriculum</div>
            <div>Program</div>
            <div>Academic Year</div>
            <div>Visibility</div>
            <div style="text-align:right;">Actions</div>
        </div>
        <?php foreach ($curriculum as $item): ?>
            <div class="ac-dtable__row">
                <div data-label="Code"><span class="ac-cell-bold"><?= esc($item['curriculum_code']) ?></span></div>
                <div data-label="Curriculum"><?= esc($item['curriculum_name']) ?></div>
                <div class="ac-cell-muted" data-label="Program"><?= esc($item['program_name']) ?></div>
                <div class="ac-cell-muted" data-label="Academic Year"><?= esc($item['academic_year']) ?></div>
                <div data-label="Visibility">
                    <span class="ac-status-dot <?= $item['is_active'] ? 'ac-status-dot--active' : 'ac-status-dot--inactive' ?>">
                        <?= $item['is_active'] ? 'Visible' : 'Hidden' ?>
                    </span>
                </div>
                <div class="ac-actions-cell" data-label="Actions">
                    <a href="<?= site_url('admin/curriculum/edit/' . $item['curriculum_id']) ?>" class="ac-btn-outline">Edit</a>
                    <form method="post" action="<?= site_url('admin/curriculum/toggle/' . $item['curriculum_id']) ?>" style="display:inline;">
                        <?= csrf_field() ?>
                        <button type="submit" class="ac-btn-outline" data-confirm="Change curriculum visibility?">
                            <?= $item['is_active'] ? 'Hide' : 'Show' ?>
                        </button>
                    </form>
                    <form method="post" action="<?= site_url('admin/curriculum/delete/' . $item['curriculum_id']) ?>" style="display:inline;">
                        <?= csrf_field() ?>
                        <button type="submit" class="ac-icon-action ac-icon-action--danger" title="Delete <?= esc($item['curriculum_code'], 'attr') ?>" data-confirm="Permanently delete <?= esc($item['curriculum_code'], 'attr') ?>? Its subject assignments are removed too. This cannot be undone.">
                            <span class="material-symbols-outlined" style="font-size:18px;">delete</span>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach ?>
    </div>
<?php endif ?>

<?= $this->endSection() ?>
