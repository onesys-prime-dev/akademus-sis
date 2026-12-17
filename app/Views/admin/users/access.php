<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('styles') ?>
<style>
.access-page { max-width: 1440px; margin: 0 auto; }
.access-heading { align-items: center; }
.access-heading__copy { display: flex; align-items: flex-start; gap: 16px; }
.access-heading__icon, .access-panel__icon { display: grid; place-items: center; flex: 0 0 auto; color: var(--color-primary); background: var(--color-primary-soft); border: 1px solid color-mix(in srgb, var(--color-primary) 12%, white); }
.access-heading__icon { width: 48px; height: 48px; border-radius: 14px; }
.access-heading__icon .material-symbols-outlined { font-size: 24px; }
.access-heading__meta { display: flex; align-items: center; gap: 8px; margin-top: 10px; }
.access-chip { display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border-radius: 999px; background: var(--color-surface); border: 1px solid var(--color-border); color: var(--color-text-secondary); font-size: 12px; font-weight: 600; }
.access-chip .material-symbols-outlined { font-size: 15px; }
.access-group-switch { display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
.access-group-switch__label { color: var(--color-text-secondary); font-size: 12px; font-weight: 600; }
.access-switch-link { display: inline-flex; align-items: center; padding: 5px 10px; border: 1px solid var(--color-border); border-radius: 999px; background: var(--color-surface); color: var(--color-text-secondary); font-size: 12px; font-weight: 600; text-decoration: none; }
.access-switch-link:hover { background: var(--color-surface-secondary); }
.access-switch-link.is-active { border-color: color-mix(in srgb, var(--color-primary) 40%, var(--color-border)); background: var(--color-primary-soft); color: var(--color-primary); }
.access-panel { padding: 0; overflow: hidden; border-radius: 14px; box-shadow: var(--shadow-xs); }
.access-editor { display: grid; grid-template-columns: 248px minmax(0, 1fr); align-items: stretch; }
.access-editor__rail { padding: 20px; background: var(--color-surface-secondary); border-right: 1px solid var(--color-border); }
.access-editor__main { min-width: 0; }
.access-editor__rail-title { margin: 0 0 5px; font-size: 14px; font-weight: 700; }
.access-editor__rail-copy { margin: 0 0 18px; color: var(--color-text-secondary); font-size: 12px; line-height: 1.5; }
.access-editor__rail .ac-field { margin-bottom: 12px; }
.access-editor__rail .ac-btn { width: 100%; }
.access-editor__safety { margin: 14px 0 0; color: var(--color-text-secondary); font-size: 11.5px; line-height: 1.5; }
.access-editor__toolbar { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 18px 22px; border-bottom: 1px solid var(--color-border); }
.access-editor__toolbar-copy { color: var(--color-text-secondary); font-size: 12px; }
.access-editor__tools { display: flex; align-items: center; gap: 10px; }
.access-search { position: relative; }
.access-search .material-symbols-outlined { position: absolute; top: 50%; left: 11px; transform: translateY(-50%); color: var(--color-text-tertiary); font-size: 18px; pointer-events: none; }
.access-search input { width: min(240px, 25vw); min-height: 38px; padding: 7px 10px 7px 36px; border: 1px solid var(--color-border-control); border-radius: var(--radius-sm); background: white; color: var(--color-text-primary); font: var(--text-body-sm); }
.access-search input:focus { outline: 2px solid var(--color-primary); outline-offset: 1px; border-color: var(--color-primary); }
.access-filter { display: flex; gap: 4px; padding: 3px; border: 1px solid var(--color-border); border-radius: 9px; background: var(--color-surface-secondary); }
.access-filter button { min-height: 30px; padding: 4px 9px; border: 0; border-radius: 6px; background: transparent; color: var(--color-text-secondary); font: 600 11px/1.2 var(--font-family); cursor: pointer; }
.access-filter button[aria-pressed="true"] { background: white; color: var(--color-primary); box-shadow: var(--shadow-xs); }
.access-editor__permissions { padding: 16px 22px 22px; }
.access-panel__icon { width: 38px; height: 38px; border-radius: 11px; }
.access-panel__icon .material-symbols-outlined { font-size: 20px; }
.access-panel__title { margin: 1px 0 4px; font-size: 15px; font-weight: 700; color: var(--color-text-primary); }
.access-panel__description { margin: 0; max-width: 68ch; color: var(--color-text-secondary); font-size: 12.5px; line-height: 1.55; }
.access-permission-summary { display: inline-flex; align-items: center; gap: 6px; margin-left: auto; padding: 5px 9px; white-space: nowrap; border-radius: 999px; background: var(--color-primary-soft); color: var(--color-primary); font-size: 12px; font-weight: 700; }
.access-permission-summary .material-symbols-outlined { font-size: 15px; }
.access-permission-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.access-permission { display: flex; align-items: flex-start; gap: 11px; min-width: 0; min-height: 66px; padding: 12px 14px; border: 1px solid var(--color-border); border-radius: 10px; background: var(--color-surface); cursor: pointer; transition: border-color .16s ease, background-color .16s ease, box-shadow .16s ease; }
.access-permission:hover { border-color: color-mix(in srgb, var(--color-primary) 35%, var(--color-border)); background: var(--color-surface-secondary); }
.access-permission:has(input:checked) { border-color: color-mix(in srgb, var(--color-primary) 32%, var(--color-border)); background: color-mix(in srgb, var(--color-primary-soft) 48%, white); }
.access-permission input { flex: 0 0 auto; width: 17px; height: 17px; margin: 1px 0 0; accent-color: var(--color-primary); }
.access-permission__copy { min-width: 0; }
.access-permission__key { display: block; overflow-wrap: anywhere; color: var(--color-text-primary); font-size: 12.5px; font-weight: 700; line-height: 1.4; }
.access-permission__description { display: -webkit-box; overflow: hidden; margin-top: 3px; color: var(--color-text-secondary); font-size: 11.5px; line-height: 1.4; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.access-savebar { position: sticky; bottom: 0; z-index: 2; display: flex; align-items: center; justify-content: space-between; gap: 16px; margin: 18px -22px -22px; padding: 12px 22px; border-top: 1px solid var(--color-border); background: color-mix(in srgb, white 94%, transparent); backdrop-filter: blur(12px); }
.access-savebar__hint { display: inline-flex; align-items: center; gap: 7px; color: var(--color-text-secondary); font-size: 12px; }
.access-savebar__hint .material-symbols-outlined { font-size: 16px; }
.access-notice { margin-top: 14px; }
.access-permission[hidden] { display: none; }
@media (max-width: 640px) {
    .access-editor { grid-template-columns: 1fr; }
    .access-editor__rail { border-right: 0; border-bottom: 1px solid var(--color-border); }
    .access-editor__toolbar { align-items: flex-start; flex-direction: column; padding: 16px; }
    .access-editor__tools { width: 100%; flex-wrap: wrap; }
    .access-search { flex: 1 1 100%; }
    .access-search input { width: 100%; }
    .access-editor__permissions { padding: 12px 16px 16px; }
    .access-heading__copy { gap: 12px; }
    .access-heading__icon { width: 42px; height: 42px; border-radius: 12px; }
    .access-permission-grid { grid-template-columns: 1fr; }
    .access-savebar { margin: 14px -16px -16px; padding: 12px 16px; }
    .access-savebar__hint { display: none; }
    .access-savebar .ac-btn { width: 100%; }
}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="access-page">
    <div class="ac-page-header access-heading">
        <div class="access-heading__copy">
            <span class="access-heading__icon"><span class="material-symbols-outlined" aria-hidden="true">admin_panel_settings</span></span>
            <div>
                <h2 class="ac-page-header__title"><?= esc($roleTitle ?? 'Admin') ?> access</h2>
                <p class="ac-page-header__sub">Manage the permissions assigned to <strong><?= esc($target->username) ?></strong>. Choose a starting preset, then fine-tune access below.</p>
                <div class="access-heading__meta">
                    <span class="access-chip"><span class="material-symbols-outlined" aria-hidden="true">person</span><?= esc($target->username) ?></span>
                    <span class="access-chip"><span class="material-symbols-outlined" aria-hidden="true">verified_user</span><?= esc($roleTitle ?? 'Admin') ?></span>
                </div>
                <?php if (count($groupOptions ?? []) > 1): ?>
                    <div class="access-group-switch" role="group" aria-label="Manage permissions as">
                        <span class="access-group-switch__label">Manage as:</span>
                        <?php foreach ($groupOptions as $slug => $title): ?>
                            <a href="<?= site_url('admin/users/' . (int) $target->id . '/access?as=' . rawurlencode($slug)) ?>"
                               class="access-switch-link<?= $slug === ($selectedGroup ?? '') ? ' is-active' : '' ?>"
                               <?= $slug === ($selectedGroup ?? '') ? 'aria-current="page"' : '' ?>><?= esc($title) ?></a>
                        <?php endforeach ?>
                    </div>
                <?php endif ?>
            </div>
        </div>
        <a href="<?= site_url('admin/users') ?>" class="ac-btn ac-btn-secondary"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>Back to User Accounts</a>
    </div>

    <section class="ac-card access-panel access-editor" aria-labelledby="access-permissions-title">
        <aside class="access-editor__rail" aria-labelledby="access-preset-title">
            <h3 class="access-editor__rail-title" id="access-preset-title">Start from a preset</h3>
            <p class="access-editor__rail-copy">Use a ready-made access profile as a starting point.</p>
            <form method="post" action="<?= site_url('admin/users/' . (int) $target->id . '/access/apply-preset') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="as" value="<?= esc($selectedGroup ?? '', 'attr') ?>">
                <div class="ac-field">
                    <label for="acAccessPreset">Permission preset</label>
                    <select name="preset" id="acAccessPreset" class="ac-input">
                        <?php foreach ($presets as $slug => $preset): ?>
                            <option value="<?= esc($slug, 'attr') ?>"><?= esc($preset['label']) ?> · <?= (int) $preset['count'] ?> permissions</option>
                        <?php endforeach ?>
                    </select>
                </div>
                <button type="submit" class="ac-btn ac-btn-primary" data-confirm="Replace all of <?= esc($target->username, 'attr') ?>'s permissions with the selected preset?"><span class="material-symbols-outlined" aria-hidden="true">playlist_add_check</span>Apply preset</button>
                <p class="access-editor__safety"><?= ! empty($capped)
                    ? 'Applying a preset replaces manageable permissions. Your access limits which permissions can be granted.'
                    : 'Applying a preset replaces all of this account\'s permissions.' ?></p>
            </form>
        </aside>

        <div class="access-editor__main">
            <div class="access-editor__toolbar">
                <div>
                    <h3 class="access-panel__title" id="access-permissions-title">Individual permissions</h3>
                    <span class="access-editor__toolbar-copy">Choose the capabilities assigned to this account.</span>
                </div>
                <div class="access-editor__tools">
                    <label class="access-search"><span class="material-symbols-outlined" aria-hidden="true">search</span><input type="search" id="accessPermissionSearch" placeholder="Find a permission" aria-label="Find a permission"></label>
                    <div class="access-filter" role="group" aria-label="Filter permissions">
                        <button type="button" data-access-filter="all" aria-pressed="true">All</button>
                        <button type="button" data-access-filter="enabled" aria-pressed="false">Enabled</button>
                        <button type="button" data-access-filter="disabled" aria-pressed="false">Disabled</button>
                    </div>
                    <span class="access-permission-summary"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span><span id="accessPermissionCount"><?= count(array_filter($permissions, static fn (array $permission): bool => $permission['checked'])) ?></span> / <?= count($permissions) ?></span>
                </div>
            </div>

            <div class="access-editor__permissions">
                <form method="post" action="<?= site_url('admin/users/' . (int) $target->id . '/access/update') ?>" id="accessPermissionsForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="as" value="<?= esc($selectedGroup ?? '', 'attr') ?>">
                    <div class="access-permission-grid">
                        <?php foreach ($permissions as $p): ?>
                            <label class="access-permission" data-permission-card data-permission-key="<?= esc(strtolower($p['key']), 'attr') ?>" data-permission-description="<?= esc(strtolower($p['label']), 'attr') ?>">
                                <input type="checkbox" name="permissions[]" value="<?= esc($p['key'], 'attr') ?>" <?= $p['checked'] ? 'checked' : '' ?> data-access-permission>
                                <span class="access-permission__copy">
                                    <span class="access-permission__key"><?= esc($p['key']) ?></span>
                                    <span class="access-permission__description"><?= esc($p['label']) ?></span>
                                </span>
                            </label>
                        <?php endforeach ?>
                    </div>

                    <?php if ($unmanageable !== []): ?>
                        <div class="ac-notice access-notice">
                            <span class="material-symbols-outlined" style="font-size:16px; color:var(--color-info);" aria-hidden="true">info</span>
                            <span class="ac-notice__text">This account also holds permissions you cannot manage. They will be left unchanged when you save: <?= esc(implode(', ', $unmanageable)) ?></span>
                        </div>
                    <?php endif ?>

                    <div class="access-savebar">
                        <span class="access-savebar__hint"><span class="material-symbols-outlined" aria-hidden="true">lock</span>Changes apply to this account immediately.</span>
                        <button type="submit" class="ac-btn ac-btn-primary"><span class="material-symbols-outlined" aria-hidden="true">save</span>Save permissions</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var boxes = document.querySelectorAll('[data-access-permission]');
    var count = document.getElementById('accessPermissionCount');
    var cards = document.querySelectorAll('[data-permission-card]');
    var search = document.getElementById('accessPermissionSearch');
    var filters = document.querySelectorAll('[data-access-filter]');
    var activeFilter = 'all';
    if (!count) return;
    var updateCount = function () {
        count.textContent = document.querySelectorAll('[data-access-permission]:checked').length;
    };
    var filterCards = function () {
        var query = (search ? search.value : '').trim().toLowerCase();
        cards.forEach(function (card) {
            var checkbox = card.querySelector('[data-access-permission]');
            var textMatches = !query || (card.dataset.permissionKey + ' ' + card.dataset.permissionDescription).indexOf(query) !== -1;
            var stateMatches = activeFilter === 'all' || (activeFilter === 'enabled' ? checkbox.checked : !checkbox.checked);
            card.hidden = !textMatches || !stateMatches;
        });
    };
    boxes.forEach(function (box) { box.addEventListener('change', function () { updateCount(); filterCards(); }); });
    if (search) search.addEventListener('input', filterCards);
    filters.forEach(function (button) {
        button.addEventListener('click', function () {
            activeFilter = button.dataset.accessFilter;
            filters.forEach(function (item) { item.setAttribute('aria-pressed', item === button ? 'true' : 'false'); });
            filterCards();
        });
    });
});
</script>

<?= $this->endSection() ?>
