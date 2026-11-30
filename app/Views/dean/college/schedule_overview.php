<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/dean-college.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/dean-college.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-breadcrumb">
    <a href="<?= site_url('dean/college') ?>">My College</a>
    <span class="material-symbols-outlined">chevron_right</span>
    <span class="current">Schedule &amp; Load Oversight</span>
</div>

<div class="ac-page-header mc-page-header">
    <div>
        <span class="mc-eyebrow"><span class="material-symbols-outlined">calendar_view_week</span> Read-only</span>
        <h1 class="ac-page-header__title">Schedule &amp; Load Oversight</h1>
        <p class="ac-page-header__sub">Every plotted class and every faculty member's teaching load across your college. Plotting itself stays with each department's chairperson — nothing here is editable.</p>
    </div>
    <form method="get" action="">
        <select name="academic_year" class="ac-input" onchange="this.form.submit()">
            <?php foreach ($terms as $term): ?>
                <option value="<?= esc($term, 'attr') ?>" <?= $term === $academicYear ? 'selected' : '' ?>><?= esc($term) ?></option>
            <?php endforeach ?>
        </select>
    </form>
</div>

<?php if ($academicYear === null): ?>
    <div class="ac-alert-card">
        <div class="ac-alert-card__icon"><span class="material-symbols-outlined">event_busy</span></div>
        <div>
            <h4 class="ac-alert-card__title">No academic year configured</h4>
            <p class="ac-alert-card__text">Contact an administrator to set up an academic year before schedules can be reviewed.</p>
        </div>
    </div>
<?php else: ?>

<div class="ac-detail-grid">

    <div style="display:flex; flex-direction:column; gap:16px;">
        <?php if (empty($departments)): ?>
            <div class="ac-panel">
                <div class="mc-dept-empty">
                    <span class="material-symbols-outlined">event_busy</span>
                    <strong>No departments under your college yet</strong>
                </div>
            </div>
        <?php endif ?>

        <?php foreach ($departments as $dept): ?>
            <div class="ac-panel mc-dept-panel">
                <div class="ac-panel__head">
                    <h3><span class="material-symbols-outlined" style="vertical-align:-5px; color:var(--color-primary); margin-right:6px;">domain</span><?= esc($dept['code']) ?> &middot; <?= esc($dept['name']) ?> <span class="mc-code-pill"><?= count($dept['rows']) ?> meetings</span></h3>
                </div>
                <div>
                    <?php if (empty($dept['rows'])): ?>
                        <div class="mc-dept-empty">
                            <span class="material-symbols-outlined">event_busy</span>
                            <strong>Nothing plotted yet for this term</strong>
                            <span>The chairperson hasn't plotted any classes for <?= esc($academicYear) ?>.</span>
                        </div>
                    <?php else: ?>
                        <?php
                        $dayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
                        ?>
                        <div style="overflow-x:auto;">
                        <table class="ac-table">
                            <thead>
                                <tr>
                                    <th>Program / Section</th>
                                    <th>Subject</th>
                                    <th>Day</th>
                                    <th>Time</th>
                                    <th>Room</th>
                                    <th>Faculty</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dept['rows'] as $row): ?>
                                    <tr>
                                        <td><span class="ac-cell-bold"><?= esc($row['program']) ?></span><br><span style="color:var(--color-text-secondary); font-size:12px;"><?= esc($row['year_level']) ?> &middot; <?= esc($row['section']) ?></span></td>
                                        <td><?= esc($row['subject_code']) ?></td>
                                        <td><?= esc($dayLabels[(int) $row['day']] ?? $row['day']) ?></td>
                                        <td><?= esc($row['time_label']) ?></td>
                                        <td><?= esc($row['room'] ?: '—') ?></td>
                                        <td><?= $row['prof'] ? esc($row['prof']) : '<span style="color:var(--color-warning);">Not assigned</span>' ?></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif ?>
                </div>
            </div>
        <?php endforeach ?>
    </div>

    <div class="ac-panel">
        <div class="ac-panel__head">
            <h3><span class="material-symbols-outlined" style="vertical-align:-5px; color:var(--color-primary); margin-right:6px;">badge</span>Faculty Load <span class="mc-code-pill"><?= count($faculty) ?></span></h3>
        </div>
        <div>
            <?php if (empty($faculty)): ?>
                <div class="mc-dept-empty">
                    <span class="material-symbols-outlined">person_search</span>
                    <strong>No faculty found</strong>
                </div>
            <?php else: ?>
                <?php foreach ($faculty as $f): ?>
                    <?php $photoUrl = avatar_photo_url($f['id'], $f['photo_mime']); ?>
                    <div class="ac-program-row">
                        <div class="ac-program-row__left">
                            <div class="ac-avatar" style="<?= $photoUrl === null ? 'background:' . esc(avatar_color($f['username']), 'attr') . ';color:#fff;' : '' ?>">
                                <?php if ($photoUrl !== null): ?>
                                    <img src="<?= esc($photoUrl) ?>" alt="">
                                <?php else: ?>
                                    <?= esc(strtoupper(substr($f['username'], 0, 1))) ?>
                                <?php endif ?>
                            </div>
                            <div>
                                <p class="ac-program-title"><?= esc($f['username']) ?></p>
                                <p class="ac-program-sub"><?= esc(number_format($f['units'], 1)) ?> / <?= esc(number_format($f['cap'], 0)) ?> units</p>
                            </div>
                        </div>
                        <span class="ac-status-dot <?= $f['over_cap'] ? 'ac-status-dot--inactive' : 'ac-status-dot--active' ?>">
                            <?= $f['over_cap'] ? 'Over cap' : 'Within cap' ?>
                        </span>
                    </div>
                <?php endforeach ?>
            <?php endif ?>
        </div>
    </div>

</div>

<?php endif ?>

<?= $this->endSection() ?>
