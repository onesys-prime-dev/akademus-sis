<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/dean-college.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/dean-college.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header mc-page-header">
    <div>
        <span class="mc-eyebrow"><span class="material-symbols-outlined">rule_folder</span> Enlistment</span>
        <h1 class="ac-page-header__title">Exception Requests</h1>
        <p class="ac-page-header__sub">Unit overload requests students submitted themselves during enlistment, across your whole college. Prerequisite exceptions stay with each department's chairperson.</p>
    </div>
</div>

<?php if ($noUnits): ?>
    <div class="ac-alert-card">
        <div class="ac-alert-card__icon"><span class="material-symbols-outlined">domain_disabled</span></div>
        <div>
            <h4 class="ac-alert-card__title">No college assigned</h4>
            <p class="ac-alert-card__text">Contact an administrator to assign a college to your account.</p>
        </div>
    </div>
<?php elseif ($requests === []): ?>
    <div class="ac-panel">
        <div class="mc-dept-empty">
            <span class="material-symbols-outlined">task_alt</span>
            <strong>Nothing pending</strong>
            <span>No overload requests are waiting on your review right now.</span>
        </div>
    </div>
<?php else: ?>
    <div class="ac-panel">
        <div style="overflow-x:auto;">
        <table class="ac-table">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Program</th>
                    <th>Extra Units</th>
                    <th>Reason</th>
                    <th>Term</th>
                    <th>Decision</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($requests as $req): ?>
                    <tr>
                        <td><span class="ac-cell-bold"><?= esc($req['student_name']) ?></span><br><span style="color:var(--color-text-secondary); font-size:12px;"><?= esc($req['student_number'] ?? '—') ?></span></td>
                        <td><?= esc($req['program_code'] ?? '—') ?></td>
                        <td><?= esc($req['requested_units']) ?></td>
                        <td style="max-width:280px;"><?= esc($req['reason']) ?></td>
                        <td><?= esc($req['academic_year']) ?></td>
                        <td>
                            <div style="display:flex; gap:6px;">
                                <form method="post" action="<?= site_url('dean/exception-requests/approve') ?>" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="request_id" value="<?= (int) $req['id'] ?>">
                                    <button type="submit" class="ac-btn ac-btn-primary">Approve</button>
                                </form>
                                <form method="post" action="<?= site_url('dean/exception-requests/deny') ?>" style="display:inline;">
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
    </div>
<?php endif ?>

<?= $this->endSection() ?>
