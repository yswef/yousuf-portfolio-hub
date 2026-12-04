<?php
declare(strict_types=1);
/**
 * Prompts hub (v2.6.0): ready-made prompts, the member prompt-builder categories, and the review queue of
 * prompts built by members (public ones are published only after the owner approves them).
 */

/** "name|label|placeholder" lines → fields array for prompt_html_file(). */
function prompts_parse_fields(string $raw): array {
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
        $line = trim($line); if ($line === '') continue;
        $p = array_map('trim', explode('|', $line));
        $name = $p[0] ?? ''; if ($name === '') continue;
        $out[] = ['name' => mb_substr($name, 0, 60), 'label' => mb_substr($p[1] ?? $name, 0, 120), 'ph' => mb_substr($p[2] ?? '', 0, 200)];
    }
    return $out;
}
function prompts_fields_text(?string $json): string {
    $f = json_decode((string)$json, true); $lines = [];
    if (is_array($f)) foreach ($f as $x) if (is_array($x) && isset($x['name'])) $lines[] = $x['name'] . '|' . ($x['label'] ?? $x['name']) . '|' . ($x['ph'] ?? '');
    return implode("\n", $lines);
}
function prompts_group_opts(): array { $o = []; foreach (ready_prompt_groups() as $k => [$l, $i]) $o[$k] = $i . ' ' . $l; return $o; }
function prompts_status_label(string $s): string { return ['pending' => '⏳ بانتظار المراجعة', 'approved' => '✅ منشور', 'rejected' => '🚫 مرفوض'][$s] ?? $s; }

return [
    'title' => ['ar' => 'البرومتات', 'en' => 'Prompts'], 'icon' => '✨', 'group' => 'content', 'order' => 36, 'version' => 1,
    'schema' => fn(array $T) => [
        "CREATE TABLE IF NOT EXISTS ready_prompts (id {$T['id']}, slug VARCHAR(80) UNIQUE, title VARCHAR(190), category VARCHAR(40) DEFAULT 'code', icon VARCHAR(20) NULL, summary TEXT NULL, image INT DEFAULT 0, fields_json TEXT NULL, body {$T['big']} NULL, hidden INT DEFAULT 0, sort INT DEFAULT 0, created INT, updated INT)" . $T['tail'],
        "CREATE TABLE IF NOT EXISTS prompt_categories (id {$T['id']}, slug VARCHAR(60) UNIQUE, title VARCHAR(120), icon VARCHAR(20) NULL, role_text TEXT NULL, outputs_text TEXT NULL, hidden INT DEFAULT 0, sort INT DEFAULT 0, created INT)" . $T['tail'],
        "CREATE TABLE IF NOT EXISTS prompt_requests (id {$T['id']}, category VARCHAR(60), requirement TEXT, idea_name VARCHAR(190) NULL, names_json TEXT NULL, description TEXT NULL, features_json TEXT NULL, visibility VARCHAR(10) DEFAULT 'public', prompt_text {$T['big']} NULL, status VARCHAR(12) DEFAULT 'pending', lang VARCHAR(5) DEFAULT 'ar', ip_hash VARCHAR(40) NULL, created INT, reviewed INT NULL)" . $T['tail'],
        "CREATE INDEX idx_pr_status ON prompt_requests (status, id DESC)",
    ],
    'seed' => function (): void {
        $i = 10;
        foreach (ready_prompts_defaults() as $slug => $d) if (!row('SELECT id FROM ready_prompts WHERE slug=?', [$slug])) ins('ready_prompts', ready_prompt_seed_row($slug, $d, $i += 10));
        foreach (prompt_builder_categories_defaults() as $c) if (!row('SELECT id FROM prompt_categories WHERE slug=?', [$c['slug']])) ins('prompt_categories', $c + ['hidden' => 0, 'created' => time()]);
    },
    'widgets' => fn() => [
        ['label' => 'برومتات جاهزة', 'value' => (int)val('SELECT COUNT(*) FROM ready_prompts')],
        ['label' => 'طلبات بانتظار المراجعة', 'value' => (int)val("SELECT COUNT(*) FROM prompt_requests WHERE status='pending'"), 'link' => adm_url('prompts', ['tab' => 'requests'])],
    ],
    'badge' => fn() => (int)val("SELECT COUNT(*) FROM prompt_requests WHERE status='pending'"),
    'download' => function (string $what): void {
        if ($what === 'ready') {
            $p = row('SELECT * FROM ready_prompts WHERE id=?', [(int)($_GET['id'] ?? 0)]);
            if (!$p) { flash('البرومت غير موجود.', false); adm_back('prompts'); }
            header('Content-Type: text/html; charset=utf-8'); header('Content-Disposition: attachment; filename="prompt-' . $p['slug'] . '.html"');
            echo prompts_ready_html($p); exit;
        }
        if ($what === 'request') {
            $r = row('SELECT * FROM prompt_requests WHERE id=?', [(int)($_GET['id'] ?? 0)]);
            if (!$r) { flash('الطلب غير موجود.', false); adm_back('prompts', ['tab' => 'requests']); }
            header('Content-Type: text/html; charset=utf-8'); header('Content-Disposition: attachment; filename="member-prompt-' . (int)$r['id'] . '.html"');
            echo prompt_html_file('برومت عضو — ' . (string)($r['idea_name'] ?: 'بدون اسم'), (string)$r['prompt_text'], ['filename' => 'member-prompt-' . (int)$r['id'], 'subtitle' => 'الفئة: ' . (string)$r['category'] . ' · ' . ((string)$r['visibility'] === 'private' ? 'خاص' : 'عام')]); exit;
        }
        adm_back('prompts');
    },
    'actions' => [
        'rp_save' => function (): void {
            $id = PN('id'); $old = $id ? row('SELECT * FROM ready_prompts WHERE id=?', [$id]) : null;
            if ($id && !$old) { flash('البرومت غير موجود.', false); adm_back('prompts'); }
            $title = mb_substr(P('title'), 0, 190); $body = trim((string)($_POST['body'] ?? ''));
            if ($title === '' || $body === '') { flash('العنوان ونص البرومت مطلوبان.', false); adm_back('prompts', ['edit' => $id]); }
            $slug = $old ? (string)$old['slug'] : trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(P('slug') !== '' ? P('slug') : $title)), '-');
            $slug = substr($slug, 0, 80); if ($slug === '') $slug = 'prompt-' . bin2hex(random_bytes(3));
            if (!$old && row('SELECT id FROM ready_prompts WHERE slug=?', [$slug])) { flash('يوجد برومت بهذا الرابط المختصر.', false); adm_back('prompts'); }
            $d = ['slug' => $slug, 'title' => $title, 'category' => array_key_exists(P('category'), ready_prompt_groups()) ? P('category') : 'code', 'icon' => mb_substr(P('icon'), 0, 20) ?: '✨',
                'summary' => mb_substr(P('summary'), 0, 500), 'image' => PB('image'), 'fields_json' => json_encode(prompts_parse_fields((string)($_POST['fields'] ?? '')), JSON_UNESCAPED_UNICODE),
                'body' => mb_substr($body, 0, 60000), 'hidden' => PB('hidden'), 'sort' => PN('sort'), 'updated' => time()];
            if ($old) upd('ready_prompts', $d, 'id=?', [$id]); else ins('ready_prompts', $d + ['created' => time()]);
            audit('ready_prompt_save', $slug); flash('تم حفظ البرومت.');
            adm_back('prompts');
        },
        'rp_delete' => function (): void {
            $p = row('SELECT * FROM ready_prompts WHERE id=?', [PN('id')]); if (!$p) return;
            q('DELETE FROM ready_prompts WHERE id=?', [$p['id']]); audit('ready_prompt_delete', (string)$p['slug']); flash('تم حذف البرومت.');
            adm_back('prompts');
        },
        'req_status' => function (): void {
            $r = row('SELECT * FROM prompt_requests WHERE id=?', [PN('id')]); if (!$r) return;
            $st = in_array(P('status'), ['approved', 'rejected', 'pending'], true) ? P('status') : 'pending';
            upd('prompt_requests', ['status' => $st, 'reviewed' => time()], 'id=?', [$r['id']]);
            audit('prompt_request_' . $st, (string)$r['id']);
            flash($st === 'approved' ? 'تم اعتماد البرومت ونشره.' : ($st === 'rejected' ? 'تم رفض الطلب (لن يُنشر).' : 'أُعيد الطلب إلى المراجعة.'));
            adm_back('prompts', ['tab' => 'requests']);
        },
        'req_delete' => function (): void {
            $r = row('SELECT id FROM prompt_requests WHERE id=?', [PN('id')]); if (!$r) return;
            q('DELETE FROM prompt_requests WHERE id=?', [$r['id']]); audit('prompt_request_delete', (string)$r['id']); flash('تم حذف الطلب.');
            adm_back('prompts', ['tab' => 'requests']);
        },
        'pc_save' => function (): void {
            $id = PN('id'); $old = $id ? row('SELECT * FROM prompt_categories WHERE id=?', [$id]) : null;
            if ($id && !$old) { flash('الفئة غير موجودة.', false); adm_back('prompts', ['tab' => 'cats']); }
            $title = mb_substr(P('title'), 0, 120);
            if ($title === '') { flash('اسم الفئة مطلوب.', false); adm_back('prompts', ['tab' => 'cats', 'edit' => $id]); }
            $slug = $old ? (string)$old['slug'] : substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(P('slug') !== '' ? P('slug') : $title)), '-'), 0, 60);
            if ($slug === '') $slug = 'cat-' . bin2hex(random_bytes(3));
            if (!$old && row('SELECT id FROM prompt_categories WHERE slug=?', [$slug])) { flash('يوجد فئة بهذا الرابط المختصر.', false); adm_back('prompts', ['tab' => 'cats']); }
            $d = ['slug' => $slug, 'title' => $title, 'icon' => mb_substr(P('icon'), 0, 20) ?: '📁', 'role_text' => mb_substr(P('role_text'), 0, 1000), 'outputs_text' => mb_substr(P('outputs_text'), 0, 3000), 'hidden' => PB('hidden'), 'sort' => PN('sort')];
            if ($old) upd('prompt_categories', $d, 'id=?', [$id]); else ins('prompt_categories', $d + ['created' => time()]);
            audit('prompt_category_save', $slug); flash('تم حفظ الفئة.');
            adm_back('prompts', ['tab' => 'cats']);
        },
        'pc_delete' => function (): void {
            $c = row('SELECT * FROM prompt_categories WHERE id=?', [PN('id')]); if (!$c) return;
            q('DELETE FROM prompt_categories WHERE id=?', [$c['id']]); audit('prompt_category_delete', (string)$c['slug']); flash('تم حذف الفئة.');
            adm_back('prompts', ['tab' => 'cats']);
        },
    ],
    'view' => function (array $mod): void {
        $tab = (string)($_GET['tab'] ?? 'ready');
        adm_h('البرومتات', 'برومتات جاهزة (كل واحد يفتح كملف HTML تفاعلي) · فئات منشئ البرومتات · طلبات الأعضاء.');
        echo '<div class="row" style="margin-bottom:14px">';
        foreach (['ready' => '✨ البرومتات الجاهزة', 'requests' => '📥 طلبات الأعضاء', 'cats' => '🗂 فئات المنشئ'] as $k => $l)
            echo '<a class="btn sm ' . ($tab === $k ? '' : 'ghost') . '" href="' . adm_url('prompts', ['tab' => $k]) . '">' . $l . '</a>';
        echo '</div>';
        if ($tab === 'requests') { prompts_requests_view(); return; }
        if ($tab === 'cats') { prompts_cats_view(); return; }
        prompts_ready_view();
    },
];

function prompts_ready_view(): void {
    $groups = ready_prompt_groups();
    $editId = (int)($_GET['edit'] ?? 0); $ed = $editId ? row('SELECT * FROM ready_prompts WHERE id=?', [$editId]) : null;
    if ($editId && !$ed) { echo '<div class="note bad">البرومت غير موجود.</div>'; return; }
    if ($ed) {
        echo '<div class="panel"><h2>تعديل: ' . e($ed['title']) . '</h2>'; f_open('prompts', 'rp_save', ['id' => $editId], false, 'form');
        f_in('title', 'العنوان *', $ed['title'], 'text', 'required maxlength="190"');
        echo '<div class="two">'; f_sel('category', 'المجموعة', prompts_group_opts(), (string)$ed['category']); f_in('icon', 'الأيقونة', (string)$ed['icon'], 'text', 'maxlength="20" style="max-width:120px"'); echo '</div>';
        f_ta('summary', 'وصف قصير', (string)$ed['summary'], 2, 'maxlength="500"');
        f_ta('fields', 'حقول تفاعلية (سطر لكل حقل: name|العنوان|النص التوضيحي) — اكتب {{name}} داخل البرومت ليُملأ تلقائياً', prompts_fields_text($ed['fields_json']), 5, 'class="mono" dir="ltr"');
        f_ta('body', 'نص البرومت *', (string)$ed['body'], 16, 'class="mono" required');
        echo '<div class="two">'; f_chk('image', 'يقبل إرفاق صورة مثال', (int)$ed['image'] === 1); f_chk('hidden', 'مخفي عن الزوار', (int)$ed['hidden'] === 1); echo '</div>';
        f_in('sort', 'الترتيب', (string)(int)$ed['sort'], 'number', 'style="max-width:120px"');
        echo '<div class="row"><button class="btn" type="submit">حفظ</button><a class="btn ghost" href="' . adm_url('prompts') . '">رجوع</a>'
           . '<a class="btn ghost" href="' . adm_url('prompts', ['dl' => 'ready', 'id' => $editId]) . '">⬇ تنزيل كملف HTML</a></div></form></div>';
        return;
    }
    echo '<div class="panel"><h2>✨ البرومتات الجاهزة</h2><p class="muted">تظهر للزوار في صفحة «برومتات جاهزة»، وكل برومت يفتح كملف HTML تفاعلي (نسخ، تنزيل، طباعة، حقول تُملأ، وإرفاق صورة مثال).</p><div class="tw"><table><thead><tr><th>البرومت</th><th>المجموعة</th><th>الحقول</th><th>الحالة</th><th></th></tr></thead><tbody>';
    foreach (rows('SELECT * FROM ready_prompts ORDER BY sort, id') as $p) {
        $g = $groups[(string)$p['category']] ?? ['—', '•'];
        echo '<tr><td>' . e((string)$p['icon'] . ' ' . $p['title']) . '<br><span class="muted" dir="ltr">' . e((string)$p['slug']) . '</span></td><td>' . e($g[1] . ' ' . $g[0]) . '</td><td>' . count((array)json_decode((string)$p['fields_json'], true)) . ((int)$p['image'] ? ' · 🖼' : '') . '</td><td>' . ((int)$p['hidden'] ? '🚫 مخفي' : '✓ ظاهر') . '</td><td class="acts">'
           . '<a class="btn ghost sm" href="' . adm_url('prompts', ['edit' => $p['id']]) . '">تعديل</a><a class="btn ghost sm" href="' . adm_url('prompts', ['dl' => 'ready', 'id' => $p['id']]) . '">⬇ HTML</a>';
        btn_post('prompts', 'rp_delete', ['id' => $p['id']], 'حذف', 'btn danger sm', 'حذف هذا البرومت؟');
        echo '</td></tr>';
    }
    echo '</tbody></table></div><div class="row"><a class="btn" href="' . adm_url('prompts', ['edit' => 0]) . '">+ برومت جديد</a></div></div>';
    echo '<div class="panel"><h2>إضافة برومت جاهز</h2>'; f_open('prompts', 'rp_save', ['id' => 0], false, 'form');
    f_in('title', 'العنوان *', '', 'text', 'required maxlength="190"');
    echo '<div class="two">'; f_sel('category', 'المجموعة', prompts_group_opts(), 'code'); f_in('icon', 'الأيقونة', '✨', 'text', 'maxlength="20" style="max-width:120px"'); echo '</div>';
    f_in('slug', 'الرابط المختصر (اختياري)', '', 'text', 'dir="ltr" maxlength="80"');
    f_ta('summary', 'وصف قصير', '', 2, 'maxlength="500"');
    f_ta('fields', 'حقول تفاعلية (سطر لكل حقل: name|العنوان|النص التوضيحي)', '', 4, 'class="mono" dir="ltr" placeholder="الفكرة|فكرة المشروع|اشرحها بعفوية"');
    f_ta('body', 'نص البرومت *', '', 12, 'class="mono" required placeholder="أنت خبير… {{الفكرة}} …"');
    echo '<div class="two">'; f_chk('image', 'يقبل إرفاق صورة مثال', false); f_chk('hidden', 'مخفي عن الزوار', false); echo '</div>';
    f_in('sort', 'الترتيب', '100', 'number', 'style="max-width:120px"');
    echo '<div class="row"><button class="btn" type="submit">حفظ البرومت</button></div></form></div>';
}

function prompts_requests_view(): void {
    $st = (string)($_GET['st'] ?? '');
    $where = in_array($st, ['pending', 'approved', 'rejected'], true) ? 'status=?' : '1=1'; $p = $where === '1=1' ? [] : [$st];
    echo '<div class="row" style="margin-bottom:10px">';
    foreach (['' => 'الكل', 'pending' => '⏳ بانتظار المراجعة', 'approved' => '✅ منشورة', 'rejected' => '🚫 مرفوضة'] as $k => $l)
        echo '<a class="btn sm ' . ($st === $k ? '' : 'ghost') . '" href="' . adm_url('prompts', ['tab' => 'requests'] + ($k !== '' ? ['st' => $k] : [])) . '">' . $l . '</a>';
    echo '</div>';
    $rows = rows("SELECT * FROM prompt_requests WHERE $where ORDER BY id DESC LIMIT 200", $p);
    if (!$rows) { echo '<div class="panel"><p class="muted">لا توجد طلبات.</p></div>'; return; }
    $cats = []; foreach (rows('SELECT slug, title, icon FROM prompt_categories') as $c) $cats[(string)$c['slug']] = (string)$c['icon'] . ' ' . (string)$c['title'];
    foreach ($rows as $r) {
        $names = json_decode((string)$r['names_json'], true); $feat = json_decode((string)$r['features_json'], true);
        echo '<div class="panel"><div class="row" style="justify-content:space-between"><h2 style="margin:0">' . e((string)($r['idea_name'] ?: 'بدون اسم')) . ' <span class="chip">' . e($cats[(string)$r['category']] ?? (string)$r['category']) . '</span> '
           . '<span class="chip">' . ((string)$r['visibility'] === 'private' ? '🔒 خاص' : '🌐 عام') . '</span> <span class="chip">' . e(prompts_status_label((string)$r['status'])) . '</span></h2><span class="muted" dir="ltr">' . e(ts_fmt($r['created'])) . '</span></div>'
           . '<p class="muted" style="margin:8px 0"><b>المطلوب:</b> ' . e((string)$r['requirement']) . '</p>'
           . (trim((string)$r['description']) !== '' ? '<p class="muted"><b>الوصف:</b> ' . e((string)$r['description']) . '</p>' : '')
           . (is_array($names) && $names ? '<p class="muted"><b>أسماء مقترحة:</b> ' . e(implode(' · ', array_map('strval', $names))) . '</p>' : '')
           . (is_array($feat) && $feat ? '<p class="muted"><b>المميزات:</b> ' . e(implode(' · ', array_map('strval', $feat))) . '</p>' : '')
           . '<textarea class="prompt-box" readonly style="min-height:200px;margin-top:8px">' . e((string)$r['prompt_text']) . '</textarea><div class="row" style="margin-top:10px">'
           . '<button type="button" class="btn ghost sm" data-copy="' . e((string)$r['prompt_text']) . '">📋 نسخ</button><a class="btn ghost sm" href="' . adm_url('prompts', ['dl' => 'request', 'id' => $r['id']]) . '">⬇ HTML</a>';
        if ((string)$r['status'] !== 'approved') btn_post('prompts', 'req_status', ['id' => $r['id'], 'status' => 'approved'], '✅ اعتماد ونشر', 'btn sm', 'نشر هذا البرومت للزوار؟');
        if ((string)$r['status'] !== 'rejected') btn_post('prompts', 'req_status', ['id' => $r['id'], 'status' => 'rejected'], '🚫 رفض', 'btn ghost sm');
        btn_post('prompts', 'req_delete', ['id' => $r['id']], 'حذف', 'btn danger sm', 'حذف هذا الطلب؟');
        echo '</div></div>';
    }
}

function prompts_cats_view(): void {
    $editId = (int)($_GET['edit'] ?? 0); $ed = $editId ? row('SELECT * FROM prompt_categories WHERE id=?', [$editId]) : null;
    echo '<div class="panel"><h2>🗂 فئات منشئ البرومتات</h2><p class="muted">تظهر كبطاقات في صفحة «منشئ البرومتات» للزوار. كل فئة لها دور ومخرجات تُدمج في البرومت الناتج.</p><div class="tw"><table><thead><tr><th>الفئة</th><th>الطلبات</th><th>الحالة</th><th></th></tr></thead><tbody>';
    foreach (rows('SELECT * FROM prompt_categories ORDER BY sort, id') as $c) {
        echo '<tr><td>' . e((string)$c['icon'] . ' ' . $c['title']) . ' <span class="muted" dir="ltr">' . e((string)$c['slug']) . '</span></td><td>' . (int)val('SELECT COUNT(*) FROM prompt_requests WHERE category=?', [$c['slug']]) . '</td><td>' . ((int)$c['hidden'] ? '🚫 مخفية' : '✓ ظاهرة') . '</td><td class="acts">'
           . '<a class="btn ghost sm" href="' . adm_url('prompts', ['tab' => 'cats', 'edit' => $c['id']]) . '">تعديل</a>';
        btn_post('prompts', 'pc_delete', ['id' => $c['id']], 'حذف', 'btn danger sm', 'حذف هذه الفئة؟');
        echo '</td></tr>';
    }
    echo '</tbody></table></div></div>';
    echo '<div class="panel"><h2>' . ($ed ? 'تعديل: ' . e((string)$ed['title']) : 'إضافة فئة') . '</h2>'; f_open('prompts', 'pc_save', ['id' => $ed ? (int)$ed['id'] : 0], false, 'form');
    echo '<div class="two">'; f_in('title', 'اسم الفئة *', (string)($ed['title'] ?? ''), 'text', 'required maxlength="120"'); f_in('icon', 'الأيقونة', (string)($ed['icon'] ?? '📁'), 'text', 'maxlength="20" style="max-width:120px"'); echo '</div>';
    if (!$ed) f_in('slug', 'الرابط المختصر (اختياري)', '', 'text', 'dir="ltr" maxlength="60"');
    f_ta('role_text', 'دور الخبير (يُكتب في أول البرومت)', (string)($ed['role_text'] ?? ''), 2, 'maxlength="1000" placeholder="أنت مهندس برمجيات خبير تبني مشاريع كاملة قابلة للتشغيل."');
    f_ta('outputs_text', 'المخرجات المطلوبة (سطر لكل مخرج)', (string)($ed['outputs_text'] ?? ''), 5, 'maxlength="3000" placeholder="1) بنية المشروع&#10;2) الكود الكامل"');
    echo '<div class="two">'; f_chk('hidden', 'مخفية عن الزوار', !empty($ed['hidden'])); f_in('sort', 'الترتيب', (string)(int)($ed['sort'] ?? 100), 'number', 'style="max-width:120px"'); echo '</div>';
    echo '<div class="row"><button class="btn" type="submit">حفظ الفئة</button>' . ($ed ? '<a class="btn ghost" href="' . adm_url('prompts', ['tab' => 'cats']) . '">إلغاء</a>' : '') . '</div></form></div>';
}
