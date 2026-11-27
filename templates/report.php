<nav class="breadcrumb">
    <a href="/">Home</a> &rsaquo; <a href="<?= h($post['url_full']) ?>"><?= h($post['title']) ?></a> &rsaquo; Report
</nav>

<h1>Report <?= $type === 'thread' ? 'thread' : 'reply' ?></h1>

<blockquote class="report-quote">
    <div class="post-meta">by <strong><?= h($post['author']) ?></strong></div>
    <?= h(excerpt($post['body'], 300)) ?>
</blockquote>

<form method="post" action="/report" class="auth-form" style="max-width:560px">
    <?= csrf_field() ?>
    <input type="hidden" name="type" value="<?= h($type) ?>">
    <input type="hidden" name="id" value="<?= (int)$post['id'] ?>">
    <div class="form-group">
        <label>What&rsquo;s wrong with it?</label>
        <?php foreach (REPORT_REASONS as $key => $label): ?>
        <label style="font-weight:normal;margin:6px 0">
            <input type="radio" name="reason" value="<?= h($key) ?>" required> <?= h($label) ?>
        </label>
        <?php endforeach ?>
    </div>
    <div class="form-group">
        <label for="details">Anything else? <small>(optional)</small></label>
        <textarea id="details" name="details" rows="3" maxlength="2000" style="min-height:80px"></textarea>
    </div>
    <div class="form-group">
        <label style="font-weight:normal">
            <input type="checkbox" name="block" value="1"> Also block <?= h($post['author']) ?> so I don&rsquo;t see their posts
        </label>
    </div>
    <button type="submit" class="btn btn-danger">Submit report</button>
    <a href="<?= h($post['url_full']) ?>" style="margin-left:12px">Cancel</a>
    <p>Moderators review reports within 24 hours and remove content that breaks the rules.</p>
</form>
