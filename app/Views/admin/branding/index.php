<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Branding</h2>
        <p class="ac-page-header__sub">Your institution's logo, shown in the sidebar of every portal, on the login and password pages, and as the browser-tab icon (favicon).</p>
    </div>
</div>

<?php if (session()->has('errors')): ?>
    <div class="ac-alert" style="background:var(--color-danger-soft); border-color:var(--color-danger-border);">
        <span class="material-symbols-outlined" style="color:var(--color-danger);" aria-hidden="true">error</span>
        <div class="ac-alert__text" style="color:var(--color-danger);">
            <?php foreach ((array) session('errors') as $error): ?>
                <p><?= esc($error) ?></p>
            <?php endforeach ?>
        </div>
    </div>
<?php endif ?>

<?php if (session()->has('message')): ?>
    <div class="ac-notice" style="margin-bottom:16px;">
        <span class="material-symbols-outlined" style="font-size:16px; color:var(--color-success); margin-top:1px;" aria-hidden="true">check_circle</span>
        <span class="ac-notice__text"><?= esc(session('message')) ?></span>
    </div>
<?php endif ?>

<div class="ac-card" style="max-width:640px;">
    <h3 style="margin:0 0 4px; font:var(--text-heading);">Logo &amp; favicon</h3>
    <p style="margin:0 0 20px; color:var(--color-text-muted, #64748b); font-size:13px;">
        <?= $hasCustom ? 'Your institution\'s logo is in use in the sidebar, the login pages and browser tabs.' : 'The Akademus logo is in use (default). Upload your own to replace it everywhere.' ?>
    </p>

    <div style="display:flex; gap:24px; align-items:center; flex-wrap:wrap; margin-bottom:24px;">
        <!-- Large preview -->
        <div style="width:96px; height:96px; border:1px solid var(--color-border); border-radius:var(--radius-md, 12px); display:grid; place-items:center; background:repeating-conic-gradient(#f1f5f9 0 25%, #fff 0 50%) 0 0/16px 16px;">
            <img src="<?= esc($faviconUrl, 'attr') ?>" alt="Current logo" width="64" height="64" style="object-fit:contain;">
        </div>

        <!-- How it looks in a browser tab -->
        <div>
            <div style="font-size:12px; color:var(--color-text-muted, #64748b); margin-bottom:6px;">Browser tab preview</div>
            <div style="display:flex; align-items:center; gap:8px; padding:8px 14px; min-width:220px; background:#fff; border:1px solid var(--color-border); border-radius:10px 10px 0 0; box-shadow:0 1px 2px rgba(15,23,42,.06);">
                <img src="<?= esc($faviconUrl, 'attr') ?>" alt="" width="16" height="16" style="object-fit:contain;">
                <span style="font-size:13px; white-space:nowrap;">Akademus SIS</span>
                <span class="material-symbols-outlined" style="font-size:14px; margin-left:auto; color:#94a3b8;" aria-hidden="true">close</span>
            </div>
        </div>
    </div>

    <?php if ($hasCustom): ?>
        <p style="margin:0 0 20px; font-size:13px; color:var(--color-text-muted, #64748b);">
            Uploaded file: <strong><?= esc($customName ?? 'icon') ?></strong>
            <?php if ($customUpdated): ?>&middot; updated <?= esc(date('M j, Y g:i A', strtotime($customUpdated))) ?><?php endif ?>
        </p>
    <?php endif ?>

    <form method="post" action="<?= site_url('admin/branding/favicon') ?>" enctype="multipart/form-data" data-no-dirty-tracking>
        <?= csrf_field() ?>
        <div class="ac-field">
            <label for="favicon"><?= $hasCustom ? 'Replace logo' : 'Upload your institution\'s logo' ?></label>
            <input type="file" id="favicon" name="favicon" class="ac-input" accept="image/png,image/jpeg,image/webp" required>
            <div style="font-size:12px; color:var(--color-text-muted, #64748b); margin-top:6px;">
                PNG, JPG or WEBP, up to 2 MB. A square image of at least 192×192 px looks best; transparent PNGs work well.
                It is automatically resized to a <?= (int) \App\Libraries\Branding::FAVICON_SIZE ?>×<?= (int) \App\Libraries\Branding::FAVICON_SIZE ?> icon.
            </div>
        </div>
        <div style="display:flex; gap:8px; margin-top:16px; flex-wrap:wrap;">
            <button type="submit" class="ac-btn ac-btn-primary">
                <span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">upload</span>
                <?= $hasCustom ? 'Upload new logo' : 'Upload logo' ?>
            </button>
        </div>
    </form>

    <?php if ($hasCustom): ?>
        <form method="post" action="<?= site_url('admin/branding/favicon/reset') ?>" style="margin-top:20px; padding-top:20px; border-top:1px solid var(--color-border); display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <?= csrf_field() ?>
            <img src="<?= esc($defaultUrl, 'attr') ?>" alt="" width="24" height="24">
            <span style="font-size:13px; flex:1; min-width:200px;">Go back to the Akademus logo.</span>
            <button type="submit" class="ac-btn ac-btn-secondary" data-confirm="Remove your institution's logo and go back to the Akademus default everywhere?">Reset to default</button>
        </form>
    <?php endif ?>
</div>

<?= $this->endSection() ?>
