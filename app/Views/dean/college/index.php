<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">My Colleges</h2>
        <p class="ac-page-header__sub">Every college you've been delegated oversight of.</p>
    </div>
</div>

<?php if (empty($colleges)): ?>
    <div class="ac-alert-card">
        <div class="ac-alert-card__icon"><span class="material-symbols-outlined">domain_disabled</span></div>
        <div>
            <h4 class="ac-alert-card__title">No college assigned</h4>
            <p class="ac-alert-card__text">Contact an administrator to assign a college to your account.</p>
        </div>
    </div>
<?php else: ?>

<div class="ac-panel">
    <div>
        <?php foreach ($colleges as $c): ?>
            <a href="<?= site_url('dean/college/' . $c['college_id']) ?>" class="ac-program-row" style="text-decoration:none; cursor:pointer;">
                <div class="ac-program-row__left">
                    <div class="ac-program-icon"><span class="material-symbols-outlined">account_balance</span></div>
                    <div>
                        <p class="ac-program-title"><?= esc($c['name']) ?> (<?= esc($c['code']) ?>)</p>
                        <p class="ac-program-sub"><?= esc($c['dept_count']) ?> department<?= $c['dept_count'] === 1 ? '' : 's' ?></p>
                    </div>
                </div>
                <span class="material-symbols-outlined" style="color:var(--color-border-strong);">arrow_forward</span>
            </a>
        <?php endforeach ?>
    </div>
</div>

<?php endif ?>

<?= $this->endSection() ?>
