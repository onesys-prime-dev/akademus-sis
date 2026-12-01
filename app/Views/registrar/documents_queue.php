<?= $this->extend('layouts/admin_console') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pages/documents.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/pages/documents.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<div class="doc-page">

    <div class="ac-page-header">
        <div><h2 class="ac-page-header__title">Document Requests</h2><p class="ac-page-header__sub">Transcript of Records, certificates of enrollment/graduation/good-moral/candidacy.</p></div>
    </div>

    <div class="ac-stat-grid" style="margin-bottom:24px;">
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px; color:<?= count($requests) > 0 ? 'var(--color-warning)' : 'var(--color-text-tertiary)' ?>;" aria-hidden="true">pending_actions</span><span>Pending Requests</span></div>
            <div class="ac-metric-card__value" style="color:<?= count($requests) > 0 ? 'var(--color-warning)' : 'inherit' ?>;"><?= count($requests) ?></div>
        </div>
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">today</span><span>Generated Today</span></div>
            <div class="ac-metric-card__value"><?= (int) $generatedToday ?></div>
        </div>
        <div class="ac-metric-card">
            <div class="ac-metric-card__top"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">calendar_month</span><span>Generated This Month</span></div>
            <div class="ac-metric-card__value"><?= (int) $generatedThisMonth ?></div>
        </div>
    </div>

    <div class="doc-grid">
        <div class="doc-card">
            <div class="doc-card__head">
                <span class="material-symbols-outlined" aria-hidden="true">bolt</span>
                <span class="doc-card__label">Generate Ad Hoc</span>
            </div>
            <p class="doc-card__sub">Search by student username or student number to generate a document on the spot.</p>
            <div class="doc-search">
                <span class="material-symbols-outlined doc-search__icon" aria-hidden="true">search</span>
                <input type="text" id="docSearchInput" placeholder="e.g. jdoe or 2026-00001" autocomplete="off">
                <div class="doc-results" id="docResults" hidden></div>
            </div>
        </div>

        <div class="doc-card">
            <div class="doc-card__head">
                <span class="material-symbols-outlined" aria-hidden="true">history</span>
                <span class="doc-card__label">Recently Generated</span>
                <span class="doc-card__count"><?= count($recent) ?></span>
            </div>
            <?php if (empty($recent)): ?>
                <div class="doc-empty">
                    <span class="material-symbols-outlined" aria-hidden="true">description</span>
                    <p>Nothing generated yet.</p>
                </div>
            <?php else: ?>
                <div class="doc-recent-list">
                    <?php foreach ($recent as $r): ?>
                        <?php $rPhotoUrl = avatar_photo_url((int) $r['user_id'], $r['photo_mime'] ?? null); ?>
                        <div class="doc-recent-row">
                            <span class="doc-recent-row__avatar" style="<?= $rPhotoUrl === null ? 'background:' . esc(avatar_color($r['username']), 'attr') . ';color:#fff;' : '' ?>">
                                <?php if ($rPhotoUrl !== null): ?>
                                    <img src="<?= esc($rPhotoUrl) ?>" alt="">
                                <?php else: ?>
                                    <?= esc(strtoupper(substr($r['username'], 0, 2))) ?>
                                <?php endif ?>
                            </span>
                            <span class="doc-recent-row__text">
                                <span class="doc-recent-row__name"><?= esc($r['username']) ?></span>
                                <span class="doc-recent-row__meta"><?= esc($r['student_number']) ?> &middot; <?= esc(time_ago($r['generated_at'])) ?></span>
                            </span>
                            <span class="doc-type-pill doc-type-pill--<?= esc($r['document_type']) ?>"><?= esc(\App\Models\DocumentRequestModel::TYPE_LABELS[$r['document_type']] ?? $r['document_type']) ?></span>
                        </div>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
        </div>
    </div>

    <div class="ac-panel">
        <div class="ac-panel__head">
            <h3><span class="material-symbols-outlined" style="vertical-align:-5px; color:var(--color-primary); margin-right:6px;">inbox</span>Pending Requests <span class="mc-code-pill"><?= count($requests) ?></span></h3>
        </div>
        <?php if ($requests === []): ?>
            <div class="doc-empty">
                <span class="material-symbols-outlined" aria-hidden="true">task_alt</span>
                <p>No document requests pending.</p>
            </div>
        <?php else: ?>
            <div class="ac-table-card" style="border:none; box-shadow:none; margin:0;">
                <table class="ac-table">
                    <thead><tr><th>Student</th><th>Student #</th><th>Document</th><th>Purpose</th><th>Requested</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($requests as $r): ?>
                            <?php $qPhotoUrl = avatar_photo_url((int) ($r['user_id'] ?? 0), $r['photo_mime'] ?? null); ?>
                            <tr>
                                <td>
                                    <div class="doc-student">
                                        <span class="doc-student__avatar" style="<?= $qPhotoUrl === null ? 'background:' . esc(avatar_color($r['username']), 'attr') . ';color:#fff;' : '' ?>">
                                            <?php if ($qPhotoUrl !== null): ?>
                                                <img src="<?= esc($qPhotoUrl) ?>" alt="">
                                            <?php else: ?>
                                                <?= esc(strtoupper(substr($r['username'], 0, 2))) ?>
                                            <?php endif ?>
                                        </span>
                                        <?= esc($r['username']) ?>
                                    </div>
                                </td>
                                <td><?= esc($r['student_number']) ?></td>
                                <td><span class="doc-type-pill doc-type-pill--<?= esc($r['document_type']) ?>"><?= esc(\App\Models\DocumentRequestModel::TYPE_LABELS[$r['document_type']] ?? $r['document_type']) ?></span></td>
                                <td><?= esc($r['purpose'] ?? '—') ?></td>
                                <td><?= esc(date('M j, Y', strtotime($r['created_at']))) ?></td>
                                <td>
                                    <form method="post" action="<?= site_url('registrar/documents/generate') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="student_id" value="<?= (int) $r['student_id'] ?>">
                                        <input type="hidden" name="document_type" value="<?= esc($r['document_type']) ?>">
                                        <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" class="ac-btn-outline">Generate &amp; Release</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </div>

</div>

<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/avatar-helper.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/avatar-helper.js') ?>"></script>
<script>
    const searchInput = document.getElementById('docSearchInput');
    const resultsBox = document.getElementById('docResults');
    const avatarBaseUrl = <?= json_encode(site_url('avatar')) ?>;
    let searchTimer = null;

    const TYPE_LABELS = <?= json_encode(\App\Models\DocumentRequestModel::TYPE_LABELS) ?>;

    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const query = searchInput.value.trim();
        if (query.length < 2) { resultsBox.hidden = true; resultsBox.replaceChildren(); return; }
        searchTimer = setTimeout(async () => {
            const res = await fetch('<?= site_url('registrar/documents/search') ?>?q=' + encodeURIComponent(query), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json().catch(() => null);
            resultsBox.replaceChildren();
            if (!data?.ok || !data.results.length) {
                const empty = document.createElement('div');
                empty.className = 'doc-results__empty';
                empty.textContent = 'No matching students found.';
                resultsBox.append(empty);
                resultsBox.hidden = false;
                return;
            }
            data.results.forEach(row => {
                const item = document.createElement('div');
                item.className = 'doc-result';

                const avatar = document.createElement('span');
                avatar.className = 'doc-result__avatar';
                const photoUrl = AvatarHelper.photoUrl(avatarBaseUrl, row.user_id, row.photo_mime);
                if (photoUrl) {
                    const img = document.createElement('img');
                    img.src = photoUrl;
                    img.alt = '';
                    avatar.append(img);
                } else {
                    avatar.style.background = AvatarHelper.color(row.username);
                    avatar.style.color = '#fff';
                    avatar.textContent = AvatarHelper.initials(row.username);
                }

                const text = document.createElement('span');
                text.className = 'doc-result__text';
                const name = document.createElement('span');
                name.className = 'doc-result__name';
                name.textContent = row.username;
                const meta = document.createElement('span');
                meta.className = 'doc-result__meta';
                meta.textContent = row.student_number;
                text.append(name, meta);

                const select = document.createElement('select');
                Object.entries(TYPE_LABELS).forEach(([value, label]) => {
                    const option = document.createElement('option');
                    option.value = value; option.textContent = label;
                    select.append(option);
                });

                const button = document.createElement('button');
                button.type = 'button'; button.className = 'ac-btn ac-btn-primary'; button.textContent = 'Generate';
                button.addEventListener('click', () => generate(row.student_id, select.value, button));

                item.append(avatar, text, select, button);
                resultsBox.append(item);
            });
            resultsBox.hidden = false;
        }, 300);
    });

    document.addEventListener('click', (e) => {
        if (!resultsBox.hidden && !e.target.closest('.doc-search')) resultsBox.hidden = true;
    });

    function generate(studentId, documentType, button) {
        button.disabled = true;
        const form = document.createElement('form');
        form.method = 'post'; form.action = '<?= site_url('registrar/documents/generate') ?>';
        form.innerHTML = `<?= csrf_field() ?>`;
        const sid = document.createElement('input'); sid.type = 'hidden'; sid.name = 'student_id'; sid.value = studentId;
        const dtype = document.createElement('input'); dtype.type = 'hidden'; dtype.name = 'document_type'; dtype.value = documentType;
        form.append(sid, dtype);
        document.body.append(form);
        form.submit();
    }
</script>
<?= $this->endSection() ?>
