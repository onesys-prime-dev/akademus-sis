<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('content') ?>

<div class="ac-page-header mc-page-header">
    <div>
        <span class="mc-eyebrow"><span class="material-symbols-outlined">account_balance</span> Dean workspace</span>
        <h2 class="ac-page-header__title">My Colleges</h2>
        <p class="ac-page-header__sub">Your colleges, departments, and academic operations in one place.</p>
    </div>
    <?php if (! empty($colleges)): ?>
        <div class="mc-count"><strong><?= count($colleges) ?></strong><span>college<?= count($colleges) === 1 ? '' : 's' ?> under your oversight</span></div>
    <?php endif ?>
</div>

<?php if (empty($colleges)): ?>
    <div class="mc-empty ac-panel">
        <div class="mc-empty__icon"><span class="material-symbols-outlined">domain_disabled</span></div>
        <div class="mc-empty__copy">
            <span class="mc-eyebrow">Workspace setup</span>
            <h3>No college assigned yet</h3>
            <p>Your Dean workspace will appear here once an administrator assigns a college to your account.</p>
        </div>
    </div>
<?php else: ?>

<section class="mc-college-grid" aria-label="Colleges under your oversight">
    <?php foreach ($colleges as $c): ?>
        <a href="<?= site_url('dean/college/' . $c['college_id']) ?>" class="mc-college-card">
            <div class="mc-college-card__top">
                <div class="mc-college-card__icon"><span class="material-symbols-outlined">account_balance</span></div>
                <span class="mc-college-card__open" aria-hidden="true"><span class="material-symbols-outlined">arrow_outward</span></span>
            </div>
            <div class="mc-college-card__body">
                <span class="mc-college-card__code"><?= esc($c['code']) ?></span>
                <h3><?= esc($c['name']) ?></h3>
            </div>
            <div class="mc-college-card__footer">
                <span><span class="material-symbols-outlined">hub</span><?= esc($c['dept_count']) ?> department<?= $c['dept_count'] === 1 ? '' : 's' ?></span>
                <span class="mc-college-card__link">Open college <span class="material-symbols-outlined">arrow_forward</span></span>
            </div>
        </a>
    <?php endforeach ?>
</section>

<?php endif ?>

<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/dean-college.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/dean-college.css') ?>">
<?= $this->endSection() ?>
