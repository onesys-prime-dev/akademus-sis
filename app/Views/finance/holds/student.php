<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('content') ?>

<?php $s = $student; ?>

<div class="ac-page-header">
    <div>
        <a href="<?= site_url('finance/holds') ?>" class="ac-back-link"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Back to Holds</a>
        <h2 class="ac-page-header__title" style="margin-top:6px;"><?= esc(trim($s['first_name'] . ' ' . $s['last_name'])) ?></h2>
        <p class="ac-page-header__sub"><?= esc($s['student_number']) ?> &middot; <?= esc($s['program_name'] ?? 'No program set') ?></p>
    </div>
</div>

<?php $hasActive = false; foreach ($holds as $h) { if ($h['status'] === 'active') { $hasActive = true; break; } } ?>

<?php if (! $hasActive): ?>
<div class="ac-card" style="margin-bottom:20px;">
    <h3>Place a Hold</h3>
    <form method="post" action="<?= site_url('finance/holds/student/' . $s['student_id'] . '/place') ?>" style="display:grid; grid-template-columns:1fr 2fr auto; gap:10px; align-items:end;">
        <?= csrf_field() ?>
        <div class="ac-field" style="margin:0;">
            <label>Type</label>
            <select name="hold_type" class="ac-input" required>
                <option value="delinquent">Delinquent</option>
                <option value="unpaid_balance">Unpaid Balance</option>
                <option value="manual">Manual</option>
                <option value="other">Other</option>
            </select>
        </div>
        <div class="ac-field" style="margin:0;">
            <label>Reason</label>
            <input type="text" name="reason" class="ac-input" required minlength="5">
        </div>
        <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Place this hold? It will block enrollment, dropping classes, and document release until released.">Place Hold</button>
    </form>
</div>
<?php endif ?>

<?php $hasActiveBalanceHold = false; foreach ($holds as $h) { if ($h['status'] === 'active' && $h['hold_type'] === 'unpaid_balance') { $hasActiveBalanceHold = true; break; } } ?>
<?php if ($hasActiveBalanceHold): ?>
<div class="ac-card" style="margin-bottom:20px;">
    <h3>Record a Promissory Note</h3>
    <p class="ac-muted" style="margin-top:0;">A promised payment date temporarily defers this student's unpaid-balance hold (enrollment, dropping, and document requests) until that date — the hold resumes automatically if it passes unresolved.</p>
    <form method="post" action="<?= site_url('finance/holds/student/' . $s['student_id'] . '/promissory-note') ?>" style="display:grid; grid-template-columns:1fr 1fr 2fr auto; gap:10px; align-items:end;">
        <?= csrf_field() ?>
        <div class="ac-field" style="margin:0;">
            <label>Amount</label>
            <input type="number" step="0.01" min="0.01" name="amount" class="ac-input" required>
        </div>
        <div class="ac-field" style="margin:0;">
            <label>Promised Date</label>
            <input type="date" name="promised_date" class="ac-input" min="<?= esc(date('Y-m-d')) ?>" required>
        </div>
        <div class="ac-field" style="margin:0;">
            <label>Reason</label>
            <input type="text" name="reason" class="ac-input" required minlength="5">
        </div>
        <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Record this promissory note? It will defer the balance hold until the promised date.">Record Note</button>
    </form>
</div>
<?php endif ?>

<h3>Promissory Notes</h3>
<div class="ac-table-card" style="margin-bottom:20px;">
    <table class="ac-table">
        <thead><tr><th>Amount</th><th>Promised Date</th><th>Reason</th><th>Status</th><th></th></tr></thead>
        <tbody>
            <?php if (empty($promissoryNotes)): ?>
                <tr><td colspan="5" class="ac-muted">No promissory notes on record.</td></tr>
            <?php endif ?>
            <?php foreach ($promissoryNotes as $n): ?>
                <tr>
                    <td><?= esc(number_format((float) $n['amount'], 2)) ?></td>
                    <td><?= esc(date('M j, Y', strtotime($n['promised_date']))) ?></td>
                    <td><?= esc($n['reason']) ?></td>
                    <td><span class="ac-status-dot <?= $n['status'] === 'active' ? 'ac-status-dot--active' : ($n['status'] === 'fulfilled' ? 'ac-status-dot--inactive' : 'ac-status-dot--danger') ?>"><?= esc(ucfirst($n['status'])) ?></span></td>
                    <td>
                        <?php if ($n['status'] === 'active'): ?>
                            <div style="display:flex; gap:6px;">
                                <form method="post" action="<?= site_url('finance/holds/student/' . $s['student_id'] . '/promissory-note/' . $n['id'] . '/resolve') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="resolution" value="fulfilled">
                                    <button type="submit" class="ac-btn-outline" data-confirm="Mark this note fulfilled?">Fulfilled</button>
                                </form>
                                <form method="post" action="<?= site_url('finance/holds/student/' . $s['student_id'] . '/promissory-note/' . $n['id'] . '/resolve') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="resolution" value="defaulted">
                                    <button type="submit" class="ac-btn-outline" data-confirm="Mark this note defaulted?">Defaulted</button>
                                </form>
                            </div>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
</div>

<h3>Hold History</h3>
<div class="ac-table-card">
    <table class="ac-table">
        <thead><tr><th>Type</th><th>Reason</th><th>Status</th><th>Placed</th><th>Released</th><th></th></tr></thead>
        <tbody>
            <?php if ($holds === []): ?>
                <tr><td colspan="6" class="ac-muted">No holds on record.</td></tr>
            <?php endif ?>
            <?php foreach ($holds as $h): ?>
                <tr>
                    <td><?= esc(ucfirst(str_replace('_', ' ', $h['hold_type']))) ?></td>
                    <td><?= esc($h['reason']) ?></td>
                    <td><span class="ac-status-dot <?= $h['status'] === 'active' ? 'ac-status-dot--danger' : 'ac-status-dot--inactive' ?>"><?= esc(ucfirst($h['status'])) ?></span></td>
                    <td><?= esc(date('M j, Y', strtotime($h['placed_at']))) ?></td>
                    <td><?= $h['released_at'] !== null ? esc(date('M j, Y', strtotime($h['released_at']))) : '—' ?></td>
                    <td>
                        <?php if ($h['status'] === 'active'): ?>
                            <form method="post" action="<?= site_url('finance/holds/' . $h['id'] . '/release') ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="ac-btn-outline" data-confirm="Release this hold?">Release</button>
                            </form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
        </tbody>
    </table>
</div>

<?= $this->endSection() ?>
