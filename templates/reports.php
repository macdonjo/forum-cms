<h1>Reports</h1>

<section class="admin-section" style="margin-bottom:20px">
    <h2>Open (<?= count($reports) ?>)</h2>
    <?php if (empty($reports)): ?>
    <p class="empty-state">Nothing to review.</p>
    <?php endif ?>
    <?php foreach ($reports as $rp): $p = $rp['post']; ?>
    <div class="report-item">
        <div class="post-meta">
            <strong><?= h(REPORT_REASONS[$rp['reason']] ?? $rp['reason']) ?></strong>
            &middot; <?= $rp['post_type'] === 'thread' ? 'Thread' : 'Reply' ?>
            &middot; reported by <?= h($rp['reporter'] ?? '[deleted]') ?>
            &middot; <time datetime="<?= date('c', strtotime($rp['created_at'])) ?>" data-fmt="datetime"><?= date('M j, Y g:i a', strtotime($rp['created_at'])) ?></time>
        </div>
        <?php if ($rp['details']): ?>
        <p class="report-details">&ldquo;<?= h($rp['details']) ?>&rdquo;</p>
        <?php endif ?>
        <?php if ($p): ?>
        <blockquote class="report-quote">
            <div class="post-meta">
                <a href="<?= h($p['url']) ?>"><?= h($p['title']) ?></a>
                &middot; by <strong><?= h($p['author']) ?></strong><?= role_badge($p['author_role']) ?>
                <?php if ($p['banned_at']): ?><span class="badge badge-banned">Banned</span><?php endif ?>
            </div>
            <?= h(excerpt($p['body'], 400)) ?>
        </blockquote>
        <?php else: ?>
        <p class="muted">This post has already been deleted.</p>
        <?php endif ?>
        <div class="report-actions">
            <?php foreach ($p ? ['delete' => 'Delete post', 'delete_ban' => 'Delete post &amp; ban author', 'dismiss' => 'Dismiss'] : ['dismiss' => 'Close'] as $action => $label): ?>
            <form method="post" action="/cp/reports/action" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$rp['id'] ?>">
                <input type="hidden" name="action" value="<?= $action ?>">
                <button type="submit" class="btn btn-sm<?= $action === 'dismiss' ? '' : ' btn-danger' ?>"><?= $label ?></button>
            </form>
            <?php endforeach ?>
        </div>
    </div>
    <?php endforeach ?>
</section>

<?php if (!empty($recent)): ?>
<section class="admin-section">
    <h2>Recently handled</h2>
    <table class="board-table">
        <thead><tr><th>Post</th><th>Reason</th><th>Outcome</th><th>By</th><th>When</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
        <tr>
            <td><?= h($r['post_type']) ?> #<?= (int)$r['post_id'] ?></td>
            <td><?= h(REPORT_REASONS[$r['reason']] ?? $r['reason']) ?></td>
            <td><?= h($r['resolution'] ?? '') ?></td>
            <td><?= h($r['moderator'] ?? '—') ?></td>
            <td><time datetime="<?= date('c', strtotime($r['resolved_at'])) ?>" data-fmt="datetime"><?= date('M j, Y g:i a', strtotime($r['resolved_at'])) ?></time></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</section>
<?php endif ?>
