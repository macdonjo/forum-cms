<?php
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    header("Location: {$url}");
    exit;
}

function slug(string $text): string {
    $text = mb_strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', $text);
    return trim($text, '-') ?: 'post';
}

function unique_slug(string $table, string $base, string $extra_col = '', int $extra_val = 0): string {
    $s     = slug($base);
    $where = $extra_col ? "AND {$extra_col} = ?" : '';

    $exists = DB::one("SELECT id FROM {$table} WHERE slug = ? {$where}",
        $extra_col ? [$s, $extra_val] : [$s]);
    if (!$exists) return $s;

    for ($i = 2; ; $i++) {
        $c = "{$s}-{$i}";
        if (!DB::one("SELECT id FROM {$table} WHERE slug = ? {$where}",
            $extra_col ? [$c, $extra_val] : [$c])) return $c;
    }
}

function excerpt(string $text, int $len = 155): string {
    $text = strip_tags($text);
    return mb_strlen($text) > $len ? mb_substr($text, 0, $len) . '…' : $text;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    // A page that renders a session-bound CSRF form must never be shared-cached:
    // Cloudflare would serve one user's token to everyone and strip Set-Cookie,
    // breaking login/register/CSRF for fresh visitors. Anonymous content pages
    // (home/section/thread) don't call this, so they stay cacheable for SEO.
    if (!headers_sent()) header('Cache-Control: no-store');
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_verify(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
}

function flash(string $type, string $msg): void {
    $_SESSION['flash'] = compact('type', 'msg');
}

function get_flash(): ?array {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function paginate(int $total, int $per_page, int $current): array {
    $last    = max(1, (int)ceil($total / $per_page));
    $current = max(1, min($current, $last));
    return [
        'total'    => $total,
        'per_page' => $per_page,
        'current'  => $current,
        'last'     => $last,
        'offset'   => ($current - 1) * $per_page,
        'has_prev' => $current > 1,
        'has_next' => $current < $last,
    ];
}

function upload_image(array $file): ?string {
    if ($file['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) return null;

    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $mime    = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, $allowed, true)) return null;
    if ($file['size'] > 8 * 1024 * 1024) return null;

    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    };
    $dir  = ROOT . '/uploads/' . date('Y/m');
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (!move_uploaded_file($file['tmp_name'], "{$dir}/{$name}")) return null;

    return date('Y/m') . '/' . $name;
}

function bbcode(string $text): string {
    $s = h($text);
    $s = nl2br($s);
    $s = preg_replace('/\[b\](.*?)\[\/b\]/si',  '<strong>$1</strong>', $s);
    $s = preg_replace('/\[i\](.*?)\[\/i\]/si',  '<em>$1</em>',         $s);
    $s = preg_replace_callback(
        '/\[img\]((?:https?:\/\/|\/uploads\/)[^\]]+)\[\/img\]/i',
        fn($m) => '<img src="' . $m[1] . '" alt="" loading="lazy" class="bb-img">',
        $s
    );
    return $s;
}

function role_badge(string $role): string {
    return match($role) {
        'admin'     => ' <span class="badge badge-admin">Admin</span>',
        'moderator' => ' <span class="badge badge-mod">Moderator</span>',
        default     => '',
    };
}

/**
 * Id of the shared "[deleted]" placeholder account. When a user deletes their
 * account, their threads and replies are reassigned to it and their own row is
 * removed. It can't log in ('!' is not a valid password hash).
 */
function deleted_user_id(): int {
    static $id = null;
    if ($id === null) {
        $id = (int)(DB::one("SELECT value FROM settings WHERE `key` = 'deleted_user_id'")['value'] ?? 0);
    }
    return $id;
}

/** Permanently delete a user's account; their posts stay, credited to [deleted]. */
function delete_account(int $user_id): void {
    $ghost = deleted_user_id();
    if (!$ghost || $user_id === $ghost) throw new RuntimeException('Cannot delete this account.');
    $pdo = DB::connect();
    $pdo->beginTransaction();
    try {
        DB::execute("UPDATE threads SET user_id = ?, updated_at = updated_at WHERE user_id = ?", [$ghost, $user_id]);
        DB::execute("UPDATE replies SET user_id = ? WHERE user_id = ?", [$ghost, $user_id]);
        // Cascades to blocks; reports they filed keep reporter_id = NULL.
        DB::execute("DELETE FROM users WHERE id = ?", [$user_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Delete a thread (cascading its replies) or a reply, keeping the thread's
 * reply_count right. Moderators can't delete an admin's posts. Returns the post
 * (with section_slug / thread_slug for redirects), or null if it wasn't deleted.
 */
function delete_post(string $type, int $id): ?array {
    if ($type === 'thread') {
        $post = DB::one("
            SELECT t.*, s.slug AS section_slug, u.role AS author_role
            FROM threads t JOIN sections s ON s.id = t.section_id JOIN users u ON u.id = t.user_id
            WHERE t.id = ?
        ", [$id]);
    } elseif ($type === 'reply') {
        $post = DB::one("
            SELECT r.*, t.slug AS thread_slug, s.slug AS section_slug, u.role AS author_role
            FROM replies r JOIN threads t ON t.id = r.thread_id
            JOIN sections s ON s.id = t.section_id JOIN users u ON u.id = r.user_id
            WHERE r.id = ?
        ", [$id]);
    } else {
        return null;
    }
    if (!$post) return null;
    if (!Auth::isAdmin() && $post['author_role'] === 'admin') return null;

    if ($type === 'thread') {
        DB::execute("DELETE FROM threads WHERE id = ?", [$id]);
    } else {
        DB::execute("DELETE FROM replies WHERE id = ?", [$id]);
        DB::execute("
            UPDATE threads SET updated_at = updated_at,
                   reply_count = (SELECT COUNT(*) FROM replies r WHERE r.thread_id = threads.id AND r.created_at <= NOW())
            WHERE id = ?
        ", [$post['thread_id']]);
    }
    // Any open reports on it are now handled.
    DB::execute("
        UPDATE reports SET status = 'resolved', resolution = 'deleted', resolved_by = ?, resolved_at = NOW()
        WHERE post_type = ? AND post_id = ? AND status = 'open'
    ", [Auth::user()['id'] ?? null, $type, $id]);
    return $post;
}

/** Can the current user ban this account? Mods ban users; admins ban users and mods; nobody bans admins. */
function can_ban(array $target): bool {
    if ((int)$target['id'] === deleted_user_id()) return false;
    if ((int)$target['id'] === (int)(Auth::user()['id'] ?? 0)) return false;
    if ($target['role'] === 'admin') return false;
    if ($target['role'] === 'moderator') return Auth::isAdmin();
    return Auth::isMod();
}

/** Ids of the users the current viewer has blocked. */
function blocked_ids(): array {
    static $ids = null;
    if ($ids === null) {
        $ids = Auth::check()
            ? array_map('intval', array_column(DB::all("SELECT blocked_id FROM blocks WHERE blocker_id = ?", [Auth::user()['id']]), 'blocked_id'))
            : [];
    }
    return $ids;
}

/** Can the current viewer report / block the author of a post? */
function can_act_on(int $author_id): bool {
    return Auth::check() && $author_id !== (int)Auth::user()['id'] && $author_id !== deleted_user_id();
}

/**
 * "Report · Block" links shown on other people's posts. No confirm() dialog:
 * blocking is undone in one tap, and an embedded WKWebView only shows JS
 * dialogs if the app implements them.
 */
function post_actions(string $type, int $post_id, int $author_id, string $author): string {
    return ' <span class="post-actions">&middot; '
        . '<a href="/report?type=' . $type . '&amp;id=' . $post_id . '" rel="nofollow">Report</a>'
        . ' &middot; <form method="post" action="/block" class="inline-form">' . csrf_field()
        . '<input type="hidden" name="user_id" value="' . $author_id . '">'
        . '<button type="submit" class="link-btn" title="Hide all posts by ' . h($author) . '">Block</button>'
        . '</form></span>';
}

/** Public URL of a reply, on the right page of its thread. */
function reply_url(int $reply_id): ?string {
    $r = DB::one("
        SELECT r.thread_id, r.created_at, r.id, t.slug AS thread_slug, s.slug AS section_slug
        FROM replies r JOIN threads t ON t.id = r.thread_id JOIN sections s ON s.id = t.section_id
        WHERE r.id = ?
    ", [$reply_id]);
    if (!$r) return null;
    $pos  = (int)DB::one("
        SELECT COUNT(*) AS c FROM replies
        WHERE thread_id = ? AND created_at <= NOW() AND (created_at < ? OR (created_at = ? AND id <= ?))
    ", [$r['thread_id'], $r['created_at'], $r['created_at'], $r['id']])['c'];
    $page = max(1, (int)ceil($pos / 30));
    return '/' . $r['section_slug'] . '/' . $r['thread_slug'] . ($page > 1 ? '?page=' . $page : '') . '#r' . $reply_id;
}

/** Number of open reports, for the moderator header link. */
function open_report_count(): int {
    return (int)DB::one("SELECT COUNT(*) AS c FROM reports WHERE status = 'open'")['c'];
}

const REPORT_REASONS = [
    'spam'       => 'Spam or advertising',
    'harassment' => 'Harassment or bullying',
    'hate'       => 'Hate speech',
    'sexual'     => 'Sexual or explicit content',
    'violence'   => 'Violence or threats',
    'illegal'    => 'Illegal activity',
    'other'      => 'Something else',
];

function render(string $tpl, array $vars = []): void {
    global $config;
    $vars += ['config' => $config, 'flash' => get_flash()];
    extract($vars, EXTR_SKIP);
    ob_start();
    require ROOT . "/templates/{$tpl}.php";
    $content = ob_get_clean();
    require ROOT . '/templates/layout.php';
}

/**
 * Catch up thread stats for scheduled replies that have gone live.
 *
 * Replies with a future created_at are hidden by the public queries and don't
 * count toward threads.reply_count / updated_at when inserted. At most once a
 * minute, recompute both for every thread that gained a visible reply since the
 * last run (with a 5-minute overlap; the recompute is idempotent).
 */
function publish_due(): void {
    $now  = DB::one("SELECT NOW() AS n")['n'];
    $last = DB::one("SELECT value FROM settings WHERE `key` = 'publish_last_run'")['value'] ?? null;
    if ($last && strtotime($now) - strtotime($last) < 60) return;

    DB::execute(
        "INSERT INTO settings (`key`, `value`) VALUES ('publish_last_run', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
        [$now]
    );
    $since = $last ? date('Y-m-d H:i:s', strtotime($last) - 300) : '1970-01-01 00:00:00';

    // updated_at is assigned explicitly, so ON UPDATE CURRENT_TIMESTAMP won't fire,
    // and GREATEST() means it never moves backwards.
    DB::execute("
        UPDATE threads t
        JOIN (
            SELECT r.thread_id, COUNT(*) AS c, MAX(r.created_at) AS m
            FROM replies r
            JOIN (SELECT DISTINCT thread_id FROM replies WHERE created_at > ? AND created_at <= ?) d
              ON d.thread_id = r.thread_id
            WHERE r.created_at <= ?
            GROUP BY r.thread_id
        ) v ON v.thread_id = t.id
        SET t.reply_count = v.c,
            t.updated_at  = GREATEST(t.updated_at, v.m)
    ", [$since, $now, $now]);
}
