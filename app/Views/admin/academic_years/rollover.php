<?= $this->extend('layouts/admin_console') ?>

<?php $basePath = $basePath ?? 'admin'; ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Term Closeout &amp; Rollover</h2>
        <p class="ac-page-header__sub">Check for loose ends before moving the active term forward — unlocked grades, pending corrections, and unfinalized enlistments are easy to lose track of once a term stops being "the current one."</p>
    </div>
</div>

<?php if ($current === null): ?>
    <div class="ac-empty-block" style="margin-top:16px;">No term is currently active.</div>
<?php else: ?>
    <div class="ac-card" style="max-width:720px;">
        <h3 style="margin:0 0 4px;">Currently Active: <?= esc($term) ?></h3>

        <?php if ($readiness['clear']): ?>
            <div class="ac-notice" style="margin:12px 0;">
                <span class="material-symbols-outlined" style="font-size:16px; color:var(--color-success);" aria-hidden="true">check_circle</span>
                <span class="ac-notice__text">No blockers — this term is ready to close.</span>
            </div>
        <?php else: ?>
            <div class="ac-alert" style="background:var(--color-warning-soft); border-color:var(--color-warning-border); margin:12px 0;">
                <span class="material-symbols-outlined" style="color:var(--color-warning);" aria-hidden="true">warning</span>
                <div class="ac-alert__text">
                    <strong>This term has unresolved blockers:</strong>
                    <ul style="margin:6px 0 0; padding-left:18px;">
                        <?php foreach ($readiness['blockers'] as $b): ?>
                            <li><?= esc($b['label']) ?></li>
                        <?php endforeach ?>
                    </ul>
                </div>
            </div>
        <?php endif ?>

        <?php if (empty($targets)): ?>
            <p class="ac-muted">No other term exists yet to roll over to — add one first.</p>
        <?php else: ?>
            <form method="post" action="<?= site_url($basePath . '/academic-' . ($basePath === 'admin' ? 'years' : 'calendar') . '/rollover') ?>" style="display:grid; gap:12px; max-width:480px;" <?= $readiness['clear'] ? '' : 'data-confirm="This term still has unresolved blockers — closing it anyway will be recorded as an override. Continue?"' ?>>
                <?= csrf_field() ?>
                <div class="ac-field">
                    <label for="targetAyId">Roll over to</label>
                    <select id="targetAyId" name="target_ay_id" class="ac-input" required>
                        <option value="">Choose a term…</option>
                        <?php foreach ($targets as $t): ?>
                            <option value="<?= (int) $t['ay_id'] ?>"><?= esc($t['label']) ?> — <?= esc($t['semester']) ?> Semester<?= $t['is_active'] ? ' (active)' : '' ?></option>
                        <?php endforeach ?>
                    </select>
                </div>

                <?php if (! $readiness['clear']): ?>
                    <div class="ac-field">
                        <label for="overrideReason">Override reason <span>Required — blockers exist</span></label>
                        <textarea id="overrideReason" name="override_reason" rows="2" class="ac-input" placeholder="Why proceed despite the blockers above?"></textarea>
                    </div>
                <?php endif ?>

                <div>
                    <button type="submit" class="ac-btn ac-btn-primary"><?= $readiness['clear'] ? 'Close term & Roll over' : 'Override & Roll over anyway' ?></button>
                </div>
            </form>
        <?php endif ?>
    </div>
<?php endif ?>

<?= $this->endSection() ?>
