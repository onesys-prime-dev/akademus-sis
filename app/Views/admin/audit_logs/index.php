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

<?php
if (! function_exists('audit_day_label')) {
    function audit_day_label(string $createdAt): string
    {
        $date      = date('Y-m-d', strtotime($createdAt));
        $today     = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        return match ($date) {
            $today     => 'Today',
            $yesterday => 'Yesterday',
            default    => date('F j, Y', strtotime($createdAt)),
        };
    }
}

// Bucket the already newest-first rows by day label, so the feed can render
// one sticky date divider per group instead of repeating the date on every
// single entry.
$dayGroups = [];

foreach ($rows as $row) {
    $dayGroups[audit_day_label($row['created_at'])][] = $row;
}
?>

<div class="ac-table-card aud-feed-card">
    <?php if ($rows === []): ?>
        <div class="empty-state">
            <div class="material-symbols-outlined">manage_search</div>
            <p>No log entries match these filters.</p>
        </div>
    <?php else: ?>
        <div class="aud-feed">
            <?php foreach ($dayGroups as $dayLabel => $dayRows): ?>
                <div class="aud-day">
                    <div class="aud-day__label"><?= esc($dayLabel) ?></div>

                    <?php foreach ($dayRows as $row): ?>
                        <?php
                            $style    = audit_action_style($row['action']);
                            $isSystem = $row['actor_id'] === null;
                            $time     = date('g:i A', strtotime($row['created_at']));
                            $hasDiff  = $row['before_json'] !== null || $row['after_json'] !== null;
                        ?>
                        <div class="aud-item">
                            <div class="aud-item__rail">
                                <div class="aud-item__dot aud-item__dot--<?= $style['tone'] ?>">
                                    <span class="material-symbols-outlined" aria-hidden="true"><?= $style['icon'] ?></span>
                                </div>
                            </div>
                            <div class="aud-item__card">
                                <div class="aud-item__header">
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
                                            <div class="aud-actor__name"><?= esc($row['actor_name']) ?>
                                                <?php if ($row['actor_role']): ?>
                                                    <span class="aud-pill aud-pill--neutral"><?= esc($row['actor_role']) ?></span>
                                                <?php endif ?>
                                            </div>
                                            <div class="aud-item__sentence">
                                                <span class="aud-pill aud-pill--<?= $style['tone'] ?>"><code class="aud-action__code"><?= esc($row['action']) ?></code></span>
                                                <span class="aud-item__on">on</span>
                                                <span class="aud-entity__type"><?= esc($row['entity_type']) ?></span>
                                                <?php if ($row['entity_id'] !== null): ?>
                                                    <span class="aud-entity__id">#<?= esc($row['entity_id']) ?></span>
                                                <?php endif ?>
                                            </div>
                                        </div>
                                    </div>
                                    <time class="aud-item__time" datetime="<?= esc($row['created_at']) ?>"><?= esc($time) ?></time>
                                </div>

                                <?php if ($row['reason'] !== null): ?>
                                    <div class="aud-reason">
                                        <span class="material-symbols-outlined" aria-hidden="true">format_quote</span>
                                        <?= esc($row['reason']) ?>
                                    </div>
                                <?php endif ?>

                                <?php if ($hasDiff): ?>
                                    <button type="button" class="aud-details-toggle" aria-expanded="false">
                                        <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
                                        <span>Details</span>
                                    </button>
                                    <div class="aud-diff" hidden>
                                        <div class="aud-diff__inner">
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
                                    </div>
                                <?php endif ?>
                            </div>
                        </div>
                    <?php endforeach ?>
                </div>
            <?php endforeach ?>
        </div>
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

<?= $this->section('scripts') ?>
<script>
/**
 * Animates each row's before/after panel open/closed by height, instead of
 * a plain <details> (which just snaps — a table row's height can't be
 * smoothly interpolated via a CSS-only trick like the grid-rows 0fr/1fr
 * hack reliably once it's sitting inside a <table>, which is why that
 * still popped instead of animating).
 */
(function () {
    function expand(panel) {
        panel.hidden = false;
        panel.style.height = '0px';
        // Two rAFs: the first lets the browser apply hidden=false and the
        // 0px height; the second (next frame) is where the transition to
        // the real height actually starts, so there's something to
        // interpolate from instead of jumping straight to it.
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                panel.style.height = panel.scrollHeight + 'px';
            });
        });
    }

    function collapse(panel) {
        // Lock in the current rendered height first — "height: auto -> 0"
        // can't animate, there's no fixed starting value to interpolate from.
        panel.style.height = panel.scrollHeight + 'px';
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                panel.style.height = '0px';
            });
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.aud-details-toggle');

        if (! btn) return;

        var panel = btn.nextElementSibling;

        if (! panel || ! panel.classList.contains('aud-diff')) return;

        var opening = btn.getAttribute('aria-expanded') !== 'true';

        btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
        opening ? expand(panel) : collapse(panel);
    });

    document.addEventListener('transitionend', function (e) {
        if (! e.target.classList.contains('aud-diff') || e.propertyName !== 'height') return;

        var btn = e.target.previousElementSibling;

        if (btn && btn.getAttribute('aria-expanded') === 'true') {
            // Back to a natural height once open, so content that changes
            // size later (none here today, but defensive) isn't clipped.
            e.target.style.height = 'auto';
        } else {
            e.target.hidden = true;
            e.target.style.height = '';
        }
    });
})();
</script>
<?= $this->endSection() ?>
