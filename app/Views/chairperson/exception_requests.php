<?= $this->extend('layouts/admin_console') ?>

<?php
$activeAdmin   = 'exception-requests';
$pageTitle     = 'Exception Requests';
$brandSub      = 'Chairperson Portal';
$userName      = auth()->user()->username ?? 'Chairperson';
$userRoleLabel = 'Chairperson';
$navGroups     = require __DIR__ . '/_nav.php';
$this->setData(compact('activeAdmin', 'pageTitle', 'brandSub', 'userName', 'userRoleLabel', 'navGroups'));
?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/student-progress.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/student-progress.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="sp-page">
    <header class="sp-heading">
        <div>
            <span class="sp-eyebrow">ENLISTMENT</span>
            <h1>Exception Requests</h1>
            <p>Prerequisite exception requests your authorized programs' students submitted themselves. Unit overload requests go to the Dean instead — a college-level decision.</p>
        </div>
    </header>

    <?php if ($noUnits): ?>
        <section class="sp-card sp-empty"><span class="material-symbols-outlined" aria-hidden="true">domain_disabled</span><div><h3>No department assigned</h3><p>Contact an administrator to assign a department to your account.</p></div></section>
    <?php elseif ($requests === []): ?>
        <section class="sp-card sp-empty"><span class="material-symbols-outlined" aria-hidden="true">task_alt</span><div><h3>Nothing pending</h3><p>No exception requests are waiting on your review right now.</p></div></section>
    <?php else: ?>
        <section class="sp-card">
            <div class="ac-table-scroll">
            <table class="ac-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Program</th>
                        <th>Type</th>
                        <th>Subject</th>
                        <th>Reason</th>
                        <th>Term</th>
                        <th>Decision</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $req): ?>
                        <tr>
                            <td data-label="Student"><?= esc($req['student_name']) ?><br><span style="color:var(--color-text-secondary); font-size:11px;"><?= esc($req['student_number'] ?? '—') ?></span></td>
                            <td data-label="Program"><?= esc($req['program_code'] ?? '—') ?></td>
                            <td data-label="Type"><?= $req['type'] === 'overload' ? 'Overload' : 'Prerequisite' ?></td>
                            <td data-label="Subject"><?= esc($req['subject_code'] ?? '—') ?></td>
                            <td data-label="Reason" style="max-width:260px;"><?= esc($req['reason']) ?></td>
                            <td data-label="Term"><?= esc($req['academic_year']) ?></td>
                            <td data-label="Decision">
                                <div style="display:flex; gap:6px;">
                                    <form method="post" action="<?= site_url('chairperson/exception-requests/approve') ?>" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                                        <button type="submit" class="ac-btn ac-btn-primary">Approve</button>
                                    </form>
                                    <form method="post" action="<?= site_url('chairperson/exception-requests/deny') ?>" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                                        <button type="submit" class="ac-btn-outline">Deny</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
            </div>
        </section>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
