<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Admin Access — <?= esc($target->username) ?></h2>
        <p class="ac-page-header__sub">Admin accounts get their capabilities from per-user permissions. Apply a preset as a starting point, then fine-tune individual permissions on top.</p>
    </div>
    <a href="<?= site_url('admin/users') ?>" class="ac-btn ac-btn-secondary">Back to User Accounts</a>
</div>

<div style="display:grid; grid-template-columns:minmax(280px, 1fr) 1.6fr; gap:16px; align-items:start;">

    <div class="ac-card">
        <h3 style="margin:0 0 4px; font-size:14px; font-weight:700;">Apply a Preset</h3>
        <p style="font-size:12px; color:var(--color-text-secondary); margin:0 0 14px;">
            Replaces every per-user permission on this account with the preset's list — capped to the permissions you hold yourself.
        </p>

        <form method="post" action="<?= site_url('admin/users/' . (int) $target->id . '/access/apply-preset') ?>">
            <?= csrf_field() ?>
            <div class="ac-field">
                <label for="acAccessPreset">Preset</label>
                <select name="preset" id="acAccessPreset" class="ac-input">
                    <?php foreach ($presets as $slug => $preset): ?>
                        <option value="<?= esc($slug, 'attr') ?>"><?= esc($preset['label']) ?> (<?= (int) $preset['count'] ?> permissions)</option>
                    <?php endforeach ?>
                </select>
            </div>
            <button type="submit" class="ac-btn ac-btn-primary"
                    data-confirm="Replace all of <?= esc($target->username, 'attr') ?>'s permissions with the selected preset?">
                Apply Preset
            </button>
        </form>
    </div>

    <div class="ac-card">
        <h3 style="margin:0 0 4px; font-size:14px; font-weight:700;">Individual Permissions</h3>
        <p style="font-size:12px; color:var(--color-text-secondary); margin:0 0 14px;">
            Checked boxes are what this account currently holds. Only permissions you hold yourself are listed here.
        </p>

        <form method="post" action="<?= site_url('admin/users/' . (int) $target->id . '/access/update') ?>">
            <?= csrf_field() ?>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px 16px;">
                <?php foreach ($permissions as $p): ?>
                    <label style="display:flex; align-items:flex-start; gap:8px; font-size:13px; cursor:pointer;">
                        <input type="checkbox" name="permissions[]" value="<?= esc($p['key'], 'attr') ?>" <?= $p['checked'] ? 'checked' : '' ?> style="margin-top:2px;">
                        <span>
                            <span style="font-weight:600;"><?= esc($p['key']) ?></span><br>
                            <span style="font-size:11.5px; color:var(--color-text-secondary);"><?= esc($p['label']) ?></span>
                        </span>
                    </label>
                <?php endforeach ?>
            </div>

            <?php if ($unmanageable !== []): ?>
                <div class="ac-notice" style="margin-top:14px;">
                    <span class="material-symbols-outlined" style="font-size:16px; color:var(--color-info); margin-top:1px;" aria-hidden="true">info</span>
                    <span class="ac-notice__text">
                        This account also holds permissions you cannot manage yourself — they are left untouched when you save:
                        <?= esc(implode(', ', array_map(static fn (string $key): string => $key, $unmanageable))) ?>
                    </span>
                </div>
            <?php endif ?>

            <div style="margin-top:16px;">
                <button type="submit" class="ac-btn ac-btn-primary">Save Permissions</button>
            </div>
        </form>
    </div>

</div>

<?= $this->endSection() ?>
