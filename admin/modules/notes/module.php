<?php
declare(strict_types=1);
/**
 * Notes inside the control panel (v2.6.0): pick the app first, then record notes for it (text + compressed images).
 * The standalone notes-app page lives at admin/notes.php.
 */

function notes_apps(): array {
    $o = [];
    try { foreach (rows('SELECT id, name, slug FROM boards ORDER BY name') as $b) $o[(int)$b['id']] = (string)$b['name']; } catch (Throwable $e) {}
    return $o;
}
/** $_FILES['images'] (multiple) → list of single-file arrays. */
function notes_files(?array $f): array {
    if (!$f || !isset($f['name'])) return [];
    if (!is_array($f['name'])) return [$f];
    $out = [];
    foreach ($f['name'] as $i => $n) $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'size' => $f['size'][$i], 'error' => $f['error'][$i]];
    return array_values(array_filter($out, fn($x) => (int)$x['error'] !== UPLOAD_ERR_NO_FILE));
}
function notes_images(?string $json): array { $a = json_decode((string)$json, true); return is_array($a) ? array_values(array_filter(array_map('strval', $a))) : []; }
/** Stores uploaded note images (re-encoded, smaller: 1280px / quality 70). Returns stored names. */
function notes_store_images(?array $files): array {
    $out = [];
    foreach (notes_files($files) as $f) {
        if ((int)$f['error'] !== UPLOAD_ERR_OK) continue;
        $n = handle_image_upload($f, 1280, 70);
        if ($n) $out[] = $n;
    }
    return $out;
}
function notes_row(int $id): ?array { return row('SELECT * FROM app_notes WHERE id=?', [$id]); }
/** Images that were attached before but are no longer kept are removed from disk (names are random, so no other note can use them). */
function notes_drop_unkept(?array $old, array $keep): void {
    foreach (notes_images($old['images'] ?? '') as $img) if (!in_array($img, $keep, true)) delete_upload($img);
}
function notes_save_row(int $id, int $appId, string $title, string $body, array $images, int $pinned): int {
    $d = ['app_id' => $appId, 'title' => mb_substr($title, 0, 190), 'body' => mb_substr($body, 0, 60000), 'images' => json_encode(array_values($images), JSON_UNESCAPED_UNICODE), 'pinned' => $pinned ? 1 : 0, 'updated' => time()];
    if ($id && notes_row($id)) { upd('app_notes', $d, 'id=?', [$id]); return $id; }
    return ins('app_notes', $d + ['created' => time()]);
}

return [
    'title' => ['ar' => 'الملاحظات', 'en' => 'Notes'], 'icon' => '📝', 'group' => 'app', 'order' => 38, 'version' => 1,
    'schema' => fn(array $T) => [
        "CREATE TABLE IF NOT EXISTS app_notes (id {$T['id']}, app_id INT DEFAULT 0, title VARCHAR(190), body TEXT NULL, images TEXT NULL, pinned INT DEFAULT 0, created INT, updated INT)" . $T['tail'],
        "CREATE INDEX idx_notes_app ON app_notes (app_id, pinned DESC, id DESC)",
    ],
    'widgets' => fn() => [['label' => 'الملاحظات', 'value' => (int)val('SELECT COUNT(*) FROM app_notes')]],
    'actions' => [
        'note_save' => function (): void {
            $id = PN('id'); $old = $id ? notes_row($id) : null;
            if ($id && !$old) { flash('الملاحظة غير موجودة.', false); adm_back('notes'); }
            $apps = notes_apps(); $appId = PN('app_id');
            if ($appId !== 0 && !isset($apps[$appId])) $appId = 0;
            $title = P('title'); $body = trim((string)($_POST['body'] ?? ''));
            if ($title === '' && $body === '') { flash('اكتب عنواناً أو نصاً للملاحظة.', false); adm_back('notes', ['app' => $appId, 'edit' => $id]); }
            $keep = [];
            foreach ((array)($_POST['keep_images'] ?? []) as $n) if (is_string($n) && in_array($n, notes_images($old['images'] ?? ''), true)) $keep[] = $n;
            notes_drop_unkept($old, $keep);
            $new = notes_store_images($_FILES['images'] ?? null);
            notes_save_row($id, $appId, $title !== '' ? $title : mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 60), $body, array_merge($keep, $new), PB('pinned'));
            audit('note_save', (string)$appId); flash('تم حفظ الملاحظة.');
            adm_back('notes', ['app' => $appId]);
        },
        'note_delete' => function (): void {
            $n = notes_row(PN('id')); if (!$n) return;
            foreach (notes_images($n['images']) as $img) delete_upload($img);
            q('DELETE FROM app_notes WHERE id=?', [$n['id']]); audit('note_delete', (string)$n['id']); flash('تم حذف الملاحظة.');
            adm_back('notes', ['app' => (int)$n['app_id']]);
        },
    ],
    'view' => function (array $mod): void {
        $apps = notes_apps();
        $appId = (int)($_GET['app'] ?? 0);
        if ($appId !== 0 && !isset($apps[$appId])) $appId = 0;
        adm_h('الملاحظات', 'اختر التطبيق أولاً ثم سجّل ملاحظاتك. الصفحة المستقلة (شبيهة تطبيقات الملاحظات) تفتح من الزر أدناه.');
        echo '<div class="panel"><div class="row" style="justify-content:space-between"><form method="get" class="row" style="margin:0"><input type="hidden" name="m" value="notes">'
           . '<label class="row" style="margin:0">التطبيق: <select name="app" onchange="this.form.submit()"><option value="0">— كل التطبيقات —</option>';
        foreach ($apps as $id => $name) echo '<option value="' . $id . '"' . ($appId === $id ? ' selected' : '') . '>' . e($name) . '</option>';
        echo '</select></label><button class="btn ghost sm" type="submit">عرض</button></form>'
           . '<a class="btn" href="' . e(url('admin/notes.php') . ($appId ? '?app=' . $appId : '')) . '">📱 صفحة الملاحظات المستقلة</a></div></div>';

        $editId = (int)($_GET['edit'] ?? 0); $ed = $editId ? notes_row($editId) : null;
        if ($editId && !$ed) { echo '<div class="note bad">الملاحظة غير موجودة.</div>'; $editId = 0; }
        echo '<div class="panel"><h2>' . ($ed ? 'تعديل ملاحظة' : 'ملاحظة جديدة') . '</h2>'; f_open('notes', 'note_save', ['id' => $editId], true, 'form');
        f_sel('app_id', 'التطبيق', [0 => '— بدون تطبيق —'] + $apps, $ed ? (int)$ed['app_id'] : $appId);
        f_in('title', 'العنوان', (string)($ed['title'] ?? ''), 'text', 'maxlength="190"');
        f_ta('body', 'النص', (string)($ed['body'] ?? ''), 8, 'maxlength="60000"');
        f_in('images[]', 'صور (تُضغط تلقائياً: 1280px / جودة 70)', '', 'file', 'multiple accept="image/jpeg,image/png,image/webp"');
        f_chk('pinned', 'تثبيت في الأعلى', !empty($ed['pinned']));
        $imgs = notes_images($ed['images'] ?? '');
        if ($imgs) {
            echo '<div class="row" style="margin:8px 0">';
            foreach ($imgs as $img) echo '<label class="chk" style="display:grid;gap:4px"><img src="' . e(upload_url($img)) . '" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:10px"><span><input type="checkbox" name="keep_images[]" value="' . e($img) . '" checked> إبقاء</span></label>';
            echo '</div>';
        }
        echo '<div class="row"><button class="btn" type="submit">حفظ الملاحظة</button>' . ($ed ? '<a class="btn ghost" href="' . adm_url('notes', ['app' => $appId]) . '">إلغاء</a>' : '') . '</div></form></div>';

        $rows = $appId ? rows('SELECT * FROM app_notes WHERE app_id=? ORDER BY pinned DESC, id DESC LIMIT 300', [$appId]) : rows('SELECT * FROM app_notes ORDER BY pinned DESC, id DESC LIMIT 300');
        echo '<div class="panel"><h2>الملاحظات' . ($appId && isset($apps[$appId]) ? ' — ' . e($apps[$appId]) : '') . ' <span class="chip">' . count($rows) . '</span></h2>';
        if (!$rows) echo '<p class="muted">لا توجد ملاحظات بعد.</p>';
        else {
            echo '<div class="tw"><table><thead><tr><th>الملاحظة</th><th>التطبيق</th><th>التاريخ</th><th></th></tr></thead><tbody>';
            foreach ($rows as $n) {
                echo '<tr><td>' . ((int)$n['pinned'] ? '📌 ' : '') . '<b>' . e((string)$n['title']) . '</b><br><span class="muted">' . e(mb_substr(preg_replace('/\s+/u', ' ', (string)$n['body']), 0, 140)) . '</span>'
                   . (notes_images($n['images']) ? ' <span class="chip">🖼 ' . count(notes_images($n['images'])) . '</span>' : '') . '</td><td>' . e($apps[(int)$n['app_id']] ?? '—') . '</td><td dir="ltr">' . e(ts_fmt($n['updated'] ?: $n['created'])) . '</td><td class="acts">'
                   . '<a class="btn ghost sm" href="' . adm_url('notes', ['app' => $appId, 'edit' => $n['id']]) . '">تعديل</a>';
                btn_post('notes', 'note_delete', ['id' => $n['id']], 'حذف', 'btn danger sm', 'حذف هذه الملاحظة وصورها؟');
                echo '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</div>';
    },
];
