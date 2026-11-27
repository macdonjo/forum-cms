<h1>Your Account</h1>

<section class="admin-section" style="margin-bottom:20px">
    <h2>Details</h2>
    <p><strong>Username:</strong> <?= h($account['username']) ?><?= role_badge($account['role']) ?></p>
    <p><strong>Email:</strong> <?= h($account['email']) ?></p>
    <p><strong>Joined:</strong> <time datetime="<?= date('c', strtotime($account['created_at'])) ?>" data-fmt="date"><?= date('M j, Y', strtotime($account['created_at'])) ?></time></p>
</section>

<section class="admin-section" style="margin-bottom:20px">
    <h2>Blocked users</h2>
    <?php if (empty($blocked)): ?>
    <p class="muted">You haven&rsquo;t blocked anyone. Use <em>Block</em> on any post to hide everything that person writes.</p>
    <?php else: ?>
    <p class="muted" style="margin-bottom:10px">You don&rsquo;t see posts from these users.</p>
    <table class="board-table">
        <tbody>
        <?php foreach ($blocked as $b): ?>
        <tr>
            <td><strong><?= h($b['username']) ?></strong></td>
            <td style="text-align:right">
                <form method="post" action="/block">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int)$b['id'] ?>">
                    <input type="hidden" name="action" value="unblock">
                    <button type="submit" class="btn btn-sm">Unblock</button>
                </form>
            </td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php endif ?>
</section>

<section class="admin-section danger-zone" id="delete">
    <h2>Delete account</h2>
    <p style="margin-bottom:10px">This permanently deletes your account, along with your username, email address and password. You&rsquo;ll be signed out on every device, and it can&rsquo;t be undone.</p>
    <p style="margin-bottom:16px">Your threads and replies stay up so conversations still make sense, but they&rsquo;ll be shown as posted by <strong>[deleted]</strong> and no longer linked to you.</p>
    <form method="post" action="/account/delete" class="auth-form" style="padding:0;box-shadow:none">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="del-password">Enter your password to confirm</label>
            <input id="del-password" type="password" name="password" required autocomplete="current-password">
        </div>
        <div class="form-group">
            <label style="font-weight:normal">
                <input type="checkbox" name="confirm" value="1" required>
                I understand my account will be permanently deleted.
            </label>
        </div>
        <button type="submit" class="btn btn-danger">Delete my account</button>
    </form>
</section>
