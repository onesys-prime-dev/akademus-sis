<?= $this->extend('layouts/admin_console') ?>

<?php
$activeAdmin   = 'curriculum';
$pageTitle     = 'Curriculum Checklist';
$brandSub      = 'Student Portal';
$userName      = auth()->user()->username;
$userRoleLabel = 'Student';
$navGroups     = require __DIR__ . '/_nav.php';
$this->setData(compact('activeAdmin', 'pageTitle', 'brandSub', 'userName', 'userRoleLabel', 'navGroups'));

$ordinal = static function (int $year): string {
    $labels = [1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year', 4 => '4th Year', 5 => '5th Year'];

    return $labels[$year] ?? $year . 'th Year';
};

$semesterLabel = static function (int $semester): string {
    $labels = [1 => '1st Semester', 2 => '2nd Semester', 3 => 'Summer'];

    return $labels[$semester] ?? 'Term ' . $semester;
};

$statusMeta = [
    'passed'     => ['label' => 'Passed',     'class' => 'sg-pill--pass'],
    'failed'     => ['label' => 'Failed',     'class' => 'sg-pill--fail'],
    'incomplete' => ['label' => 'Incomplete', 'class' => ''],
    'unresolved' => ['label' => 'Unresolved', 'class' => ''],
    'enrolled'   => ['label' => 'Currently Enrolled', 'class' => ''],
    'remaining'  => ['label' => 'Remaining',  'class' => ''],
];

$standingMeta = [
    'deans_list'    => 'sg-pill--pass',
    'good_standing' => 'sg-pill--pass',
    'probation'     => 'sg-pill--fail',
    'dismissal'     => 'sg-pill--fail',
];
?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/portal-shell.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/portal-shell.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/pages/student-grades.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/student-grades.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="sg-page">
    <header class="sg-hero">
        <div class="sg-hero__content">
            <span class="sg-eyebrow">ACADEMIC RECORD</span>
            <h1>Curriculum Checklist</h1>
            <p>Your whole curriculum, checked off against your locked grades and current enrollments.</p>
        </div>
        <span class="sg-official">Read-only</span>
    </header>

    <?php if ($checklist === null || $checklist['terms'] === []): ?>
        <section class="sg-card sg-empty">
            <span class="material-symbols-outlined" aria-hidden="true">checklist</span>
            <h2>No curriculum assigned yet</h2>
            <p>Your program hasn't had a curriculum checklist set up yet, or it has no subjects configured. Contact your department if this seems wrong.</p>
        </section>
    <?php else: ?>

        <section class="sg-gwa">
            <div class="sg-gwa__copy">
                <span>Cumulative GWA</span>
                <small>Units-weighted across every locked numeric grade on record</small>
            </div>
            <strong><?= $checklist['gwa'] !== null ? esc(number_format($checklist['gwa'], 2)) : '—' ?></strong>
        </section>

        <?php if ($standing !== null): ?>
            <section class="sg-card sg-filters">
                <div class="sg-filters__intro">
                    <div><strong>Academic Standing</strong><span><?= esc($standing['reason']) ?></span></div>
                </div>
                <div class="sg-filters__controls">
                    <span class="sg-pill <?= esc($standingMeta[$standing['standing']] ?? '') ?>"><?= esc($standing['label']) ?></span>
                </div>
            </section>
        <?php endif ?>

        <section class="sg-card sg-filters">
            <div class="sg-filters__intro">
                <div><strong>Progress</strong><span><?= esc(number_format($checklist['completed_units'], 1)) ?> of <?= esc(number_format($checklist['total_units'], 1)) ?> units completed</span></div>
            </div>
            <div class="sg-filters__controls">
                <span class="sg-pill sg-pill--pass"><?= $checklist['completion_pct'] !== null ? esc(number_format($checklist['completion_pct'], 1)) . '%' : '—' ?> complete</span>
            </div>
        </section>

        <?php foreach ($checklist['terms'] as $term): ?>
            <?php
            $termUnits = array_sum(array_column($term['subjects'], 'units'));
            ?>
            <section class="sg-card sg-table-card">
                <header class="sg-table-head">
                    <div>
                        <span class="sg-section-label"><?= esc($ordinal($term['year_level'])) ?></span>
                        <h2><?= esc($semesterLabel($term['semester'])) ?></h2>
                        <p><?= count($term['subjects']) ?> subjects in this term</p>
                    </div>
                    <div class="sg-table-metrics">
                        <span><strong><?= count($term['subjects']) ?></strong> courses</span>
                        <span><strong><?= esc(number_format($termUnits, 1)) ?></strong> units</span>
                    </div>
                </header>
                <div class="sg-table-scroll">
                    <table class="sg-table">
                        <thead>
                            <tr>
                                <th scope="col">Course</th>
                                <th scope="col">Units</th>
                                <th scope="col">Grade</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($term['subjects'] as $subj): ?>
                                <?php $meta = $statusMeta[$subj['status']] ?? ['label' => ucfirst($subj['status']), 'class' => '']; ?>
                                <tr>
                                    <td>
                                        <span class="sg-course-code"><?= esc($subj['code']) ?></span>
                                        <span class="sg-course-title"><?= esc($subj['title']) ?></span>
                                        <?php if ($subj['via'] !== null): ?>
                                            <span class="sg-cell-secondary">Credited via <?= esc($subj['via']) ?></span>
                                        <?php endif ?>
                                        <?php if (! empty($subj['credited'])): ?>
                                            <span class="sg-cell-secondary">Transfer/shift credit<?= $subj['external_school'] !== null ? ' — ' . esc($subj['external_school']) : '' ?></span>
                                        <?php endif ?>
                                        <?php if ($subj['status'] === 'incomplete' && $subj['inc_deadline'] !== null): ?>
                                            <span class="sg-cell-secondary">Complete by <?= esc($subj['inc_deadline']) ?></span>
                                        <?php endif ?>
                                    </td>
                                    <td><?= esc(number_format($subj['units'], 1)) ?></td>
                                    <td>
                                        <?php if ($subj['grade_value'] !== null): ?>
                                            <span class="sg-grade <?= $subj['status'] === 'failed' ? 'is-fail' : '' ?>"><?= esc($subj['grade_value']) ?></span>
                                        <?php else: ?>
                                            <span class="sg-grade--pending">—</span>
                                        <?php endif ?>
                                    </td>
                                    <td><span class="sg-pill <?= esc($meta['class']) ?>"><?= esc($meta['label']) ?></span></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endforeach ?>

    <?php endif ?>
</div>

<?= $this->endSection() ?>
