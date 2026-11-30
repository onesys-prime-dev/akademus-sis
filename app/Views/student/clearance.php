<?= $this->extend('layouts/admin_console') ?>

<?php
$activeAdmin   = 'clearance';
$pageTitle     = 'Clearance Status';
$brandSub      = 'Student Portal';
$userName      = auth()->user()->username;
$userRoleLabel = 'Student';
$navGroups     = require __DIR__ . '/_nav.php';
$this->setData(compact('activeAdmin', 'pageTitle', 'brandSub', 'userName', 'userRoleLabel', 'navGroups'));
?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/portal-shell.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/portal-shell.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Clearance Status</h2>
        <p class="ac-page-header__sub">Read-only — each office signs off independently; contact that office directly if an item needs attention.</p>
    </div>
</div>

<?php if ($case === null): ?>
    <div class="panel">
        <div class="ac-empty-panel">
            <strong>No clearance case yet</strong>
            <p>Your graduation clearance case is opened by the registrar once you're identified as a graduation candidate. Nothing to show here until then.</p>
        </div>
    </div>
<?php else: ?>
    <div class="panel">
        <div class="avatar-row" style="align-items:center; justify-content:space-between;">
            <div>
                <div class="avatar-name">AY <?= esc($case['academic_year']) ?></div>
                <div class="avatar-role">Opened <?= esc(date('F j, Y', strtotime($case['created_at']))) ?></div>
            </div>
            <span class="ac-status-dot <?= $case['status'] === 'cleared' ? 'ac-status-dot--active' : ($case['status'] === 'denied' ? 'ac-status-dot--inactive' : 'ac-status-dot--pending') ?>">
                <?= esc(ucfirst($case['status'])) ?>
            </span>
        </div>
    </div>

    <div class="panel">
        <h2>Clearance Items</h2>
        <div class="panel-sub">One row per office that needs to sign off before graduation can be finalized.</div>

        <?php foreach ($items as $item): ?>
            <div class="field-row" style="align-items:flex-start; justify-content:space-between; margin-top:10px; padding-bottom:10px; border-bottom:1px solid var(--color-border, #e2e8f0);">
                <div>
                    <strong><?= esc($item['requirement_name']) ?></strong>
                    <?php if ($item['remarks']): ?>
                        <div class="hint"><?= esc($item['remarks']) ?></div>
                    <?php endif ?>
                </div>
                <span class="ac-status-dot <?= $item['status'] === 'cleared' ? 'ac-status-dot--active' : ($item['status'] === 'denied' ? 'ac-status-dot--inactive' : 'ac-status-dot--pending') ?>">
                    <?= esc(ucfirst($item['status'])) ?>
                </span>
            </div>
        <?php endforeach ?>
    </div>
<?php endif ?>

<?= $this->endSection() ?>
