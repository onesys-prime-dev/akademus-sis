<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/finance-reports.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/finance-reports.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <a href="<?= site_url('finance/reports') ?>" class="ac-back-link"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Back to Reports</a>
        <h2 class="ac-page-header__title" style="margin-top:6px;">Room &amp; Faculty Utilization</h2>
        <p class="ac-page-header__sub"><?= $activeTerm !== null ? esc($activeTerm) : 'No active term' ?> &middot; weekly room usage and teaching-load distribution across every department.</p>
    </div>
</div>

<?php if ($activeTerm === null): ?>
    <div class="ac-empty-block">No academic term is currently active.</div>
<?php else: ?>

<div class="fr-section">
    <div class="fr-card" style="padding:0; overflow:hidden; margin-bottom:24px;">
        <div style="padding:16px 20px; border-bottom:1px solid var(--color-border);">
            <h3 class="fr-card__title" style="margin:0;">Room Utilization</h3>
            <p class="fr-card__hint" style="margin:4px 0 0;">Scheduled hours per week against a configurable available-hours baseline.</p>
        </div>
        <div class="ac-table-card" style="border:none; border-radius:0; margin:0; box-shadow:none;">
            <table class="ac-table">
                <thead><tr><th>Room</th><th>Capacity</th><th style="text-align:right;">Weekly Hours</th><th style="text-align:right;">Utilization</th></tr></thead>
                <tbody>
                    <?php if ($rooms === []): ?>
                        <tr><td colspan="4" class="ac-muted" style="padding:24px 16px; text-align:center;">No rooms plotted this term.</td></tr>
                    <?php endif ?>
                    <?php foreach ($rooms as $r): ?>
                        <tr>
                            <td><?= esc($r['room']) ?></td>
                            <td><?= $r['capacity'] !== null ? (int) $r['capacity'] : '—' ?></td>
                            <td style="text-align:right;"><?= esc(number_format($r['weekly_hours'], 1)) ?></td>
                            <td style="text-align:right;">
                                <span class="ac-pill <?= $r['utilization_pct'] >= 80 ? 'ac-pill--success' : ($r['utilization_pct'] >= 40 ? 'ac-pill--warning' : 'ac-pill--neutral') ?>"><?= esc(number_format($r['utilization_pct'], 1)) ?>%</span>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="fr-card" style="padding:0; overflow:hidden;">
        <div style="padding:16px 20px; border-bottom:1px solid var(--color-border);">
            <h3 class="fr-card__title" style="margin:0;">Faculty Load Distribution</h3>
            <p class="fr-card__hint" style="margin:4px 0 0;">Every department's faculty, by total teaching load this term.</p>
        </div>

        <?php if ($departments === []): ?>
            <div class="ac-empty-block">No faculty assignments this term.</div>
        <?php else: ?>
            <?php foreach ($departments as $dept): ?>
                <div style="padding:16px 20px; border-bottom:1px solid var(--color-border);">
                    <h4 style="margin:0 0 8px; font-size:13px;"><?= esc($dept['department']) ?></h4>
                    <div class="ac-table-card" style="border:none; border-radius:0; margin:0; box-shadow:none;">
                        <table class="ac-table">
                            <thead><tr><th>Faculty</th><th style="text-align:right;">Units</th><th style="text-align:right;">Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($dept['faculty'] as $f): ?>
                                    <tr>
                                        <td><?= esc($f['username']) ?></td>
                                        <td style="text-align:right;"><?= esc(number_format($f['units'], 1)) ?> / <?= esc(number_format($f['cap'], 0)) ?></td>
                                        <td style="text-align:right;"><span class="ac-pill <?= $f['over_cap'] ? 'ac-pill--warning' : 'ac-pill--success' ?>"><?= $f['over_cap'] ? 'Over cap' : 'Within cap' ?></span></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach ?>
        <?php endif ?>
    </div>
</div>

<?php endif ?>

<?= $this->endSection() ?>
