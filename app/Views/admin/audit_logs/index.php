<?= $this->extend('layouts/admin_console') ?>

<?php
/**
 * Categorizes an action string (e.g. "user.password_reset",
 * "department.chair_removed") into a pill tone + icon purely from its verb —
 * no action-to-category table to keep in sync as new actions are added
 * elsewhere in the app (see AuditLogModel::record() callers).
 */
if (! function_exists('audit_action_style')) {
    function audit_action_style(string $action): array
    {
        $leaf = substr($action, strrpos($action, '.') === false ? 0 : strrpos($action, '.') + 1);

        $danger  = ['deleted', 'removed', 'rejected', 'revoked', 'denied', 'deactivated', 'cancelled'];
        $success = ['created', 'added', 'granted', 'assigned', 'activated', 'approved', 'cleared', 'issued', 'submitted', 'recorded', 'placed', 'released'];
        $info    = ['updated', 'changed', 'transferred', 'resolved', 'reset', 'closed'];

        foreach ($danger as $kw) {
            if (str_contains($leaf, $kw)) {
                return ['tone' => 'danger', 'icon' => 'cancel'];
            }
        }

        foreach ($success as $kw) {
            if (str_contains($leaf, $kw)) {
                return ['tone' => 'success', 'icon' => 'check_circle'];
            }
        }

        foreach ($info as $kw) {
            if (str_contains($leaf, $kw)) {
                return ['tone' => 'info', 'icon' => 'sync_alt'];
            }
        }

        return ['tone' => 'neutral', 'icon' => 'history'];
    }
}

/**
 * Turns before/after JSON snapshots into one key-aligned row set — a
 * before/after diff table scans far faster than two separate raw JSON
 * blobs, and highlighting only the rows that actually changed draws the
 * eye straight to what matters.
 *
 * @return list<array{key: string, before: mixed, after: mixed, changed: bool}>
 */
if (! function_exists('audit_diff_rows')) {
    function audit_diff_rows(?string $beforeJson, ?string $afterJson): array
    {
        $before = $beforeJson !== null ? (json_decode($beforeJson, true) ?? []) : [];
        $after  = $afterJson !== null ? (json_decode($afterJson, true) ?? []) : [];

        if (! is_array($before)) {
            $before = ['value' => $before];
        }

        if (! is_array($after)) {
            $after = ['value' => $after];
        }

        $keys = array_values(array_unique(array_merge(array_keys($before), array_keys($after))));
        $rows = [];

        foreach ($keys as $key) {
            $hasBefore = array_key_exists($key, $before);
            $hasAfter  = array_key_exists($key, $after);

            $rows[] = [
                'key'     => $key,
                'before'  => $hasBefore ? $before[$key] : null,
                'after'   => $hasAfter ? $after[$key] : null,
                'has_before' => $hasBefore,
                'has_after'  => $hasAfter,
                'changed' => ! $hasBefore || ! $hasAfter || json_encode($before[$key]) !== json_encode($after[$key]),
            ];
        }

        return $rows;
    }
}

if (! function_exists('audit_diff_cell')) {
    function audit_diff_cell(bool $has, mixed $value): string
    {
        if (! $has) {
            return '<span class="aud-diff__empty">&mdash;</span>';
        }

        if ($value === null) {
            return '<span class="aud-diff__empty">null</span>';
        }

        return esc(is_scalar($value) ? (string) $value : json_encode($value));
    }
}

if (! function_exists('audit_initials')) {
    function audit_initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name));
        $first = $parts[0][0] ?? '?';
        $last  = count($parts) > 1 ? ($parts[count($parts) - 1][0] ?? '') : '';

        return strtoupper($first . $last);
    }
}
?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/audit-logs.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/audit-logs.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="ac-page-header">
    <div>
        <h2 class="ac-page-header__title">Audit Logs</h2>
        <p class="ac-page-header__sub">Every official action the system records: who did it, when, and what changed. Append-only — nothing here can be edited or deleted.</p>
        <div class="aud-summary">
            <span class="aud-summary__count"><strong><?= number_format($total) ?></strong> entries recorded</span>
        </div>
    </div>
</div>

<div class="ac-table-card aud-filter-card">
    <form method="get" class="aud-filter-form">
        <div class="ac-field aud-filter-form__field aud-filter-form--entity">
            <label for="audEntityType">Entity type</label>
            <select name="entity_type" id="audEntityType" class="ac-input">
                <option value="">All entity types</option>
                <?php foreach ($entityTypes as $type): ?>
                    <option value="<?= esc($type) ?>" <?= $filters['entity_type'] === $type ? 'selected' : '' ?>><?= esc($type) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div class="ac-field aud-filter-form--action">
            <label for="audAction">Action starts with</label>
            <input type="text" name="action" id="audAction" class="ac-input" value="<?= esc($filters['action']) ?>" placeholder="e.g. grade, user.password">
        </div>
        <div class="ac-field aud-filter-form--actor">
            <label for="audActorId">Actor user ID</label>
            <input type="number" name="actor_id" id="audActorId" class="ac-input" value="<?= esc($filters['actor_id']) ?>" placeholder="Any">
        </div>
        <div class="aud-filter-form__actions">
            <?php if ($filters['entity_type'] !== '' || $filters['action'] !== '' || $filters['actor_id'] !== ''): ?>
                <a class="ac-btn ac-btn-secondary" href="<?= site_url('admin/audit-logs') ?>">Clear</a>
            <?php endif ?>
            <button type="submit" class="ac-btn ac-btn-primary">
                <span class="material-symbols-outlined" style="font-size:18px;">filter_alt</span>
                <span>Filter</span>
            </button>
        </div>
    </form>
</div>

<div class="ac-table-card">
    <?php if ($rows === []): ?>
        <div class="empty-state">
            <div class="material-symbols-outlined">manage_search</div>
            <p>No log entries match these filters.</p>
        </div>
    <?php else: ?>
        <table class="ac-table aud-table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Actor</th>
                    <th>Action</th>
                    <th>Entity</th>
                    <th>Reason</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                        $style    = audit_action_style($row['action']);
                        $isSystem = $row['actor_id'] === null;
                    ?>
                    <tr>
                        <td class="ac-muted" style="white-space:nowrap;"><?= esc($row['created_at']) ?></td>
                        <td>
                            <div class="aud-actor">
                                <div class="aud-actor__avatar <?= $isSystem ? 'aud-actor__avatar--system' : '' ?>"
                                     style="<?= $isSystem ? '' : 'background:' . esc(avatar_color($row['actor_name']), 'attr') . ';' ?>" aria-hidden="true">
                                    <?php if ($isSystem): ?>
                                        <span class="material-symbols-outlined">smart_toy</span>
                                    <?php else: ?>
                                        <?= esc(audit_initials($row['actor_name'])) ?>
                                    <?php endif ?>
                                </div>
                                <div>
                                    <div class="aud-actor__name"><?= esc($row['actor_name']) ?></div>
                                    <?php if ($row['actor_role']): ?>
                                        <div class="aud-actor__role"><span class="aud-pill aud-pill--neutral"><?= esc($row['actor_role']) ?></span></div>
                                    <?php endif ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="aud-action">
                                <span class="aud-pill aud-pill--<?= $style['tone'] ?>">
                                    <span class="material-symbols-outlined" aria-hidden="true"><?= $style['icon'] ?></span>
                                </span>
                                <code class="aud-action__code"><?= esc($row['action']) ?></code>
                            </span>
                        </td>
                        <td>
                            <div class="aud-entity__type"><?= esc($row['entity_type']) ?></div>
                            <?php if ($row['entity_id'] !== null): ?>
                                <div class="aud-entity__id">#<?= esc($row['entity_id']) ?></div>
                            <?php endif ?>
                        </td>
                        <td class="aud-reason" title="<?= $row['reason'] !== null ? esc($row['reason'], 'attr') : '' ?>">
                            <?= $row['reason'] !== null ? esc($row['reason']) : '—' ?>
                        </td>
                        <td>
                            <?php if ($row['before_json'] !== null || $row['after_json'] !== null): ?>
                                <details>
                                    <summary class="aud-details-toggle">
                                        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
                                        <span>Details</span>
                                    </summary>
                                    <div class="aud-diff">
                                        <table>
                                            <thead>
                                                <tr><th>Field</th><th>Before</th><th>After</th></tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach (audit_diff_rows($row['before_json'], $row['after_json']) as $diff): ?>
                                                    <tr class="<?= $diff['changed'] ? 'is-changed' : '' ?>">
                                                        <td class="aud-diff__key"><?= esc($diff['key']) ?></td>
                                                        <td class="aud-diff__before"><?= audit_diff_cell($diff['has_before'], $diff['before']) ?></td>
                                                        <td class="aud-diff__after"><?= audit_diff_cell($diff['has_after'], $diff['after']) ?></td>
                                                    </tr>
                                                <?php endforeach ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <div class="aud-pagination-footer">
            <span class="ac-muted" style="font-size:11px;"><?= number_format($total) ?> entries &middot; page <?= (int) $page ?> of <?= (int) $lastPage ?></span>
            <?php if ($lastPage > 1): ?>
                <div class="ac-pagination__pages">
                    <?php
                        $query = array_filter($filters);
                        $pageUrl = static fn (int $p): string => '?' . http_build_query($query + ['page' => $p]);
                    ?>
                    <a class="ac-pagination__link" href="<?= $pageUrl(max(1, $page - 1)) ?>" aria-disabled="<?= $page <= 1 ? 'true' : 'false' ?>" aria-label="Previous page">
                        <span class="material-symbols-outlined" style="font-size:16px;" aria-hidden="true">chevron_left</span>
                    </a>
                    <?php
                        // Windowed page list (first, last, current ±2) rather
                        // than every page — this log can run into hundreds of
                        // pages, unlike the small lists ac-pagination elsewhere
                        // in the app was built for.
                        $window = range(max(1, $page - 2), min($lastPage, $page + 2));
                        $shown  = array_unique(array_merge([1, $lastPage], $window));
                        sort($shown);
                        $prev = null;
                    ?>
                    <?php foreach ($shown as $p): ?>
                        <?php if ($prev !== null && $p > $prev + 1): ?>
                            <span class="ac-pagination__link" aria-hidden="true" style="pointer-events:none;">&hellip;</span>
                        <?php endif ?>
                        <a class="ac-pagination__link <?= $p === $page ? 'is-active' : '' ?>" href="<?= $pageUrl($p) ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>><?= $p ?></a>
                        <?php $prev = $p; ?>
                    <?php endforeach ?>
                    <a class="ac-pagination__link" href="<?= $pageUrl(min($lastPage, $page + 1)) ?>" aria-disabled="<?= $page >= $lastPage ? 'true' : 'false' ?>" aria-label="Next page">
                        <span class="material-symbols-outlined" style="font-size:16px;" aria-hidden="true">chevron_right</span>
                    </a>
                </div>
            <?php endif ?>
        </div>
    <?php endif ?>
</div>

<?= $this->endSection() ?>
