<?php
declare(strict_types=1);

/** Forum of the managed apps (served by the Mother Panel API: /api/v1/forum/*). This module moderates it. */
return [
    'title' => ['ar' => 'المنتدى', 'en' => 'Forum'], 'icon' => '💬', 'group' => 'app', 'order' => 45, 'version' => 1,
    'schema' => fn(array $T) => [
        "CREATE TABLE IF NOT EXISTS forum_threads (id {$T['id']}, app_id INT NOT NULL, user_id INT NOT NULL, title VARCHAR(200) NOT NULL, body TEXT, hidden INT DEFAULT 0, pinned INT DEFAULT 0, created INT)" . $T['tail'],
        "CREATE INDEX idx_ft_app ON forum_threads (app_id, hidden, pinned, id)",
        "CREATE TABLE IF NOT EXISTS forum_posts (id {$T['id']}, app_id INT NOT NULL, thread_id INT NOT NULL, user_id INT NOT NULL, body TEXT, hidden INT DEFAULT 0, created INT)" . $T['tail'],
        "CREATE INDEX idx_fp_thread ON forum_posts (app_id, thread_id, hidden)",
    ],
    'badge' => fn() => table_exists('forum_threads') ? (int)val('SELECT COUNT(*) FROM forum_threads WHERE hidden=0 AND created>?', [time() - 86400]) : 0,
    'actions' => [
        'thread_hide' => function (): void {
            upd('forum_threads', ['hidden' => PN('hide') ? 1 : 0], 'id=?', [PN('id')]);
            audit('forum_thread_hide', (string)PN('id'));
            adm_back('forum');
        },
        'thread_pin' => function (): void {
            upd('forum_threads', ['pinned' => PN('pin') ? 1 : 0], 'id=?', [PN('id')]);
            adm_back('forum');
        },
        'thread_delete' => function (): void {
            q('DELETE FROM forum_posts WHERE thread_id=?', [PN('id')]);
            q('DELETE FROM forum_threads WHERE id=?', [PN('id')]);
            audit('forum_thread_delete', (string)PN('id'));
            adm_back('forum');
        },
        'post_hide' => function (): void {
            upd('forum_posts', ['hidden' => PN('hide') ? 1 : 0], 'id=?', [PN('id')]);
            adm_back('forum', ['t' => PN('thread')]);
        },
        'post_delete' => function (): void {
            q('DELETE FROM forum_posts WHERE id=?', [PN('id')]);
            audit('forum_post_delete', (string)PN('id'));
            adm_back('forum', ['t' => PN('thread')]);
        },
    ],
    'view' => function (array $mod): void {
        adm_h('المنتدى');
        $tid = (int)($_GET['t'] ?? 0);
        $name = 'COALESCE(NULLIF(u.display_name,\'\'), u.email)';
        if ($tid > 0) {
            $t = row("SELECT t.*, b.name AS app_name, $name AS author FROM forum_threads t LEFT JOIN app_users u ON u.id=t.user_id LEFT JOIN boards b ON b.id=t.app_id WHERE t.id=?", [$tid]);
            if (!$t) { echo '<div class="panel"><p class="muted">الموضوع غير موجود.</p></div>'; return; }
            echo '<p><a class="btn ghost sm" href="' . e(adm_url('forum')) . '">← كل المواضيع</a></p>';
            echo '<div class="panel"><h3>' . e($t['title']) . '</h3><p class="muted">' . e((string)$t['app_name']) . ' · ' . e((string)$t['author']) . ' · ' . e(ts_fmt($t['created'])) . '</p></div>';
            foreach (rows("SELECT p.*, $name AS author FROM forum_posts p LEFT JOIN app_users u ON u.id=p.user_id WHERE p.thread_id=? ORDER BY p.id ASC LIMIT 500", [$tid]) as $p) {
                echo '<div class="panel"' . ($p['hidden'] ? ' style="opacity:.55"' : '') . '><p class="muted">' . e((string)$p['author']) . ' · ' . e(ts_fmt($p['created'])) . ($p['hidden'] ? ' · مخفي' : '') . '</p>';
                echo '<div class="prose" dir="auto" style="white-space:pre-wrap">' . e((string)$p['body']) . '</div><div class="row">';
                btn_post('forum', 'post_hide', ['id' => $p['id'], 'thread' => $tid, 'hide' => $p['hidden'] ? 0 : 1], $p['hidden'] ? 'إظهار' : 'إخفاء', 'btn ghost sm');
                btn_post('forum', 'post_delete', ['id' => $p['id'], 'thread' => $tid], 'حذف', 'btn danger sm', 'حذف الرد نهائياً؟');
                echo '</div></div>';
            }
            return;
        }
        $list = rows("SELECT t.*, b.name AS app_name, $name AS author, (SELECT COUNT(*) FROM forum_posts p WHERE p.thread_id=t.id) AS posts
                        FROM forum_threads t LEFT JOIN app_users u ON u.id=t.user_id LEFT JOIN boards b ON b.id=t.app_id
                       ORDER BY t.pinned DESC, t.id DESC LIMIT 300");
        if (!$list) { echo '<div class="panel"><p class="muted">لا توجد مواضيع بعد. تظهر هنا مواضيع المستخدمين القادمة من التطبيق.</p></div>'; return; }
        foreach ($list as $t) {
            echo '<div class="panel"' . ($t['hidden'] ? ' style="opacity:.55"' : '') . '><b>' . ($t['pinned'] ? '📌 ' : '') . e($t['title']) . '</b>'
               . '<p class="muted">' . e((string)$t['app_name']) . ' · ' . e((string)$t['author']) . ' · ' . e(ts_fmt($t['created'])) . ' · ' . (int)$t['posts'] . ' ردود' . ($t['hidden'] ? ' · مخفي' : '') . '</p><div class="row">'
               . '<a class="btn sm" href="' . e(adm_url('forum', ['t' => $t['id']])) . '">فتح</a>';
            btn_post('forum', 'thread_pin', ['id' => $t['id'], 'pin' => $t['pinned'] ? 0 : 1], $t['pinned'] ? 'إلغاء التثبيت' : 'تثبيت', 'btn ghost sm');
            btn_post('forum', 'thread_hide', ['id' => $t['id'], 'hide' => $t['hidden'] ? 0 : 1], $t['hidden'] ? 'إظهار' : 'إخفاء', 'btn ghost sm');
            btn_post('forum', 'thread_delete', ['id' => $t['id']], 'حذف', 'btn danger sm', 'حذف الموضوع وكل ردوده نهائياً؟');
            echo '</div></div>';
        }
    },
];
