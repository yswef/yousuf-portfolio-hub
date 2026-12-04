<?php
declare(strict_types=1);
/**
 * Members (v2.7.0) — the unified member accounts used by the hub and every hosted site.
 * List / search, create by hand, edit, verify without a code, disable, reset password, delete (owner only),
 * and the registration settings (open/closed, activation code on/off, course day offset).
 */

function members_err_text(string $code): string {
    return [
        'invalid_email' => 'البريد الإلكتروني غير صالح.',
        'weak_password' => 'كلمة المرور يجب ألا تقل عن 8 خانات.',
        'email_exists' => 'هذا البريد مسجّل مسبقاً.',
        'db' => 'حدث خطأ في قاعدة البيانات — راجع data/php-error.log.',
    ][$code] ?? 'حدث خطأ.';
}
function members_status_opts(): array { return ['active' => '🟢 نشط', 'pending' => '🟡 بانتظار التفعيل', 'disabled' => '🔴 موقوف']; }
function members_count_where(string $where, array $p): int { try { return (int)val("SELECT COUNT(*) FROM members $where", $p); } catch (Throwable $e) { return 0; } }

return [
    'title' => ['ar' => 'الأعضاء', 'en' => 'Members'], 'icon' => '👥', 'group' => 'content', 'order' => 38, 'version' => 1,
    'schema' => fn(array $T) => members_schema($T),
    'widgets' => fn() => [
        ['label' => 'الأعضاء', 'value' => member_count()],
        ['label' => 'بانتظار التفعيل', 'value' => members_count_where('WHERE verified=0', [])],
    ],
    'actions' => [
        'member_create' => function (): void {
            $r = member_admin_create(P('email'), (string)($_POST['password'] ?? ''), P('display_name'));
            if ($r['ok']) audit('member_create', P('email'));
            flash($r['ok'] ? 'تم إنشاء الحساب وتفعيله.' : members_err_text($r['error']), $r['ok']);
            adm_back('members');
        },
        'member_save' => function (): void {
            $id = PN('id');
            $r = member_admin_save($id, P('email'), P('display_name'), P('status'), PB('verified'));
            if ($r['ok']) audit('member_save', (string)$id);
            flash($r['ok'] ? 'تم الحفظ.' : members_err_text($r['error']), $r['ok']);
            adm_back('members', $r['ok'] ? [] : ['edit' => $id]);
        },
        'member_password' => function (): void {
            $id = PN('id');
            $r = member_admin_password($id, (string)($_POST['password'] ?? ''));
            if ($r['ok']) audit('member_password', (string)$id);
            flash($r['ok'] ? 'تم تعيين كلمة المرور الجديدة وإخراج الجلسات الأخرى.' : members_err_text($r['error']), $r['ok']);
            adm_back('members', ['edit' => $id]);
        },
        'member_verify' => function (): void {
            $id = PN('id'); $m = row('SELECT id, status FROM members WHERE id=?', [$id]);
            if (!$m) { flash('العضو غير موجود.', false); adm_back('members'); }
            upd('members', ['verified' => 1, 'status' => (string)$m['status'] === 'disabled' ? 'disabled' : 'active', 'verify_hash' => null, 'verify_expires' => null, 'updated' => time()], 'id=?', [$id]);
            audit('member_verify', (string)$id); flash('تم تفعيل الحساب يدوياً.');
            adm_back('members');
        },
        'member_toggle' => function (): void {
            $id = PN('id'); $m = row('SELECT id, status FROM members WHERE id=?', [$id]);
            if (!$m) { flash('العضو غير موجود.', false); adm_back('members'); }
            $to = (string)$m['status'] === 'disabled' ? 'active' : 'disabled';
            upd('members', ['status' => $to, 'updated' => time()], 'id=?', [$id]);
            if ($to === 'disabled') member_logout_all($id);
            audit('member_toggle', $id . ' → ' . $to); flash($to === 'disabled' ? 'تم إيقاف الحساب وإخراج جلساته.' : 'تم إعادة تفعيل الحساب.');
            adm_back('members');
        },
        'member_delete' => function (): void {                      // owner only (team_owner_only_actions)
            $id = PN('id'); $m = row('SELECT id, email FROM members WHERE id=?', [$id]);
            if (!$m) { flash('العضو غير موجود.', false); adm_back('members'); }
            member_admin_delete($id);
            audit('member_delete', (string)$m['email']); flash('تم حذف الحساب وجلساته. بيانات الكورسات في المواقع تبقى كما هي.');
            adm_back('members');
        },
        'members_settings' => function (): void {
            set_setting('members_registration', P('members_registration') === 'closed' ? 'closed' : 'open');
            set_setting('members_verify', PB('members_verify') ? '1' : '0');
            $tz = max(-12, min(14, PN('course_tz_offset')));
            set_setting('course_tz_offset', (string)$tz);
            audit('members_settings'); flash('تم حفظ إعدادات الأعضاء.');
            adm_back('members', ['tab' => 'settings']);
        },
    ],
    'view' => function (array $mod): void {
        members_ensure_schema();
        $tab = (string)($_GET['tab'] ?? 'list');
        adm_h('الأعضاء', 'حساب واحد للعضو يعمل في الموقع الأساسي وفي كل المواقع والكورسات المنشورة.');
        echo '<div class="row" style="margin-bottom:14px">';
        foreach (['list' => '👥 قائمة الأعضاء', 'new' => '➕ حساب جديد', 'settings' => '⚙ الإعدادات'] as $k => $l)
            echo '<a class="btn sm ' . ($tab === $k ? '' : 'ghost') . '" href="' . adm_url('members', ['tab' => $k]) . '">' . $l . '</a>';
        echo '</div>';
        if ($tab === 'settings') { members_settings_view(); return; }
        if ($tab === 'new') { members_new_view(); return; }
        if (isset($_GET['edit'])) { members_edit_view((int)$_GET['edit']); return; }
        members_list_view();
    },
];

function members_list_view(): void {
    $q = trim((string)($_GET['q'] ?? '')); $st = (string)($_GET['st'] ?? '');
    $where = 'WHERE 1=1'; $p = [];
    if ($q !== '') { $where .= ' AND (email LIKE ? OR display_name LIKE ?)'; $p[] = '%' . $q . '%'; $p[] = '%' . $q . '%'; }
    if (in_array($st, ['active', 'pending', 'disabled'], true)) { $where .= ' AND status=?'; $p[] = $st; }
    $rows = rows("SELECT * FROM members $where ORDER BY id DESC", $p);
    echo '<div class="panel"><form method="get" class="filter-bar"><input type="hidden" name="m" value="members">'
       . '<input type="search" name="q" value="' . e($q) . '" placeholder="بحث بالبريد أو الاسم…" dir="auto">'
       . '<select name="st"><option value="">كل الحالات</option>';
    foreach (members_status_opts() as $k => $l) echo '<option value="' . $k . '"' . ($st === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    echo '</select><button class="btn sm" type="submit">تصفية</button>'
       . '<a class="btn ghost sm" href="' . adm_url('members') . '">الكل (' . member_count() . ')</a></form>';
    if (!$rows) { echo '<p class="muted">لا يوجد أعضاء بعد. يُسجّل الأعضاء من صفحة «إنشاء حساب» في الموقع، أو أضفهم يدوياً من تبويب «حساب جديد».</p></div>'; return; }
    echo '<div class="tw"><table><thead><tr><th>#</th><th>الاسم</th><th>البريد</th><th>الحالة</th><th>التفعيل</th><th>آخر دخول</th><th>التسجيل</th><th></th></tr></thead><tbody>';
    $labels = members_status_opts();
    foreach ($rows as $m) {
        $id = (int)$m['id'];
        echo '<tr><td>' . $id . '</td><td>' . e((string)$m['display_name']) . '</td><td dir="ltr">' . e((string)$m['email']) . '</td>'
           . '<td>' . e($labels[(string)$m['status']] ?? (string)$m['status']) . '</td><td>' . ((int)$m['verified'] === 1 ? '✓' : '—') . '</td>'
           . '<td dir="ltr">' . e(ts_fmt($m['last_login'])) . '</td><td dir="ltr">' . e(ts_fmt($m['created'])) . '</td><td class="acts">'
           . '<a class="btn ghost sm" href="' . adm_url('members', ['edit' => $id]) . '">تعديل</a>';
        if ((int)$m['verified'] !== 1) btn_post('members', 'member_verify', ['id' => $id], 'تفعيل', 'btn ghost sm');
        btn_post('members', 'member_toggle', ['id' => $id], (string)$m['status'] === 'disabled' ? 'إعادة تفعيل' : 'إيقاف', 'btn ghost sm');
        btn_post('members', 'member_delete', ['id' => $id], 'حذف', 'btn danger sm', 'حذف هذا الحساب وجلساته نهائياً؟');
        echo '</td></tr>';
    }
    echo '</tbody></table></div></div>';
    echo '<div class="panel"><h2>ℹ كيف يعمل</h2><p class="muted">التسجيل متاح من <code dir="ltr">' . e(url(DEFAULT_LANG . '/register')) . '</code> ما لم تغلقه من الإعدادات. '
       . 'لا يوجد SMTP: رمز التفعيل يظهر للعضو على الشاشة بعد التسجيل، ويمكنك تفعيل أي حساب يدوياً بزر «تفعيل». '
       . 'الصفحات المعلّمة «للمسجّلين» في المواقع المنشورة تفتح للحسابات المفعّلة فقط، وتُرسل الزائر إلى صفحة الدخول ثم تعيده.</p></div>';
}

function members_new_view(): void {
    echo '<div class="panel"><h2>➕ حساب عضو جديد</h2><p class="muted">يُنشأ الحساب مفعّلاً وجاهزاً للدخول — سلّم البريد وكلمة المرور للعضو.</p>';
    f_open('members', 'member_create', [], false, 'form');
    echo '<div class="two">';
    f_in('display_name', 'الاسم', '', 'text', 'maxlength="150"');
    f_in('email', 'البريد الإلكتروني *', '', 'email', 'required dir="ltr" maxlength="190"');
    echo '</div>';
    f_in('password', 'كلمة المرور * (8 خانات على الأقل)', '', 'password', 'required minlength="8" autocomplete="new-password"');
    echo '<div class="row"><button class="btn" type="submit">إنشاء وتفعيل</button><a class="btn ghost" href="' . adm_url('members') . '">رجوع</a></div></form></div>';
}

function members_edit_view(int $id): void {
    $m = row('SELECT * FROM members WHERE id=?', [$id]);
    if (!$m) { echo '<div class="note bad">العضو غير موجود.</div><div class="row"><a class="btn" href="' . adm_url('members') . '">رجوع</a></div>'; return; }
    echo '<div class="panel"><h2>تعديل العضو #' . $id . '</h2>';
    f_open('members', 'member_save', ['id' => $id], false, 'form');
    echo '<div class="two">';
    f_in('display_name', 'الاسم', (string)$m['display_name'], 'text', 'maxlength="150"');
    f_in('email', 'البريد الإلكتروني *', (string)$m['email'], 'email', 'required dir="ltr" maxlength="190"');
    echo '</div><div class="two">';
    f_sel('status', 'الحالة', members_status_opts(), (string)$m['status']);
    f_in('created', 'تاريخ التسجيل', ts_fmt($m['created']), 'text', 'readonly dir="ltr"');
    echo '</div>';
    f_chk('verified', 'الحساب مفعّل (أدخل رمز التفعيل)', (int)$m['verified'] === 1);
    echo '<div class="row"><button class="btn" type="submit">حفظ</button><a class="btn ghost" href="' . adm_url('members') . '">رجوع</a></div></form></div>';

    echo '<div class="panel"><h2>🔑 كلمة مرور جديدة</h2><p class="muted">تُخرج كل جلسات العضو على الأجهزة الأخرى.</p>';
    f_open('members', 'member_password', ['id' => $id], false, 'form');
    f_in('password', 'كلمة المرور الجديدة *', '', 'password', 'required minlength="8" autocomplete="new-password"');
    echo '<div class="row"><button class="btn ghost" type="submit">تعيين كلمة المرور</button></div></form></div>';

    echo '<div class="panel"><h2>إجراءات</h2><div class="row">';
    if ((int)$m['verified'] !== 1) btn_post('members', 'member_verify', ['id' => $id], '✓ تفعيل يدوي', 'btn ghost sm');
    btn_post('members', 'member_toggle', ['id' => $id], (string)$m['status'] === 'disabled' ? 'إعادة تفعيل' : 'إيقاف الحساب', 'btn ghost sm');
    btn_post('members', 'member_delete', ['id' => $id], '🗑 حذف الحساب', 'btn danger sm', 'حذف هذا الحساب وجلساته نهائياً؟');
    echo '</div></div>';
}

function members_settings_view(): void {
    echo '<div class="panel"><h2>⚙ إعدادات الأعضاء</h2>';
    f_open('members', 'members_settings', [], false, 'form');
    f_sel('members_registration', 'التسجيل الذاتي', ['open' => 'مفتوح — أي زائر ينشئ حساباً', 'closed' => 'مغلق — الحسابات تُنشأ من اللوحة فقط'], setting('members_registration', 'open'));
    f_chk('members_verify', 'طلب رمز التفعيل بعد التسجيل (يظهر على الشاشة — لا يوجد SMTP)', setting('members_verify', '1') !== '0');
    f_in('course_tz_offset', 'فرق التوقيت عن UTC ليوم الكورس (اليمن = 3)', setting('course_tz_offset', '3'), 'number', 'min="-12" max="14" style="max-width:140px"');
    echo '<p class="muted hint">يوم الحضور في الكورسات يُحسب بهذا التوقيت، فيبدأ اليوم الجديد عند منتصف الليل بتوقيت العضو لا بتوقيت السيرفر.</p>'
       . '<div class="row"><button class="btn" type="submit">حفظ الإعدادات</button></div></form></div>';
    echo '<div class="panel"><h2>روابط الأعضاء</h2><p class="muted">'
       . 'الدخول: <code dir="ltr">' . e(member_login_url()) . '</code><br>إنشاء حساب: <code dir="ltr">' . e(member_register_url()) . '</code><br>الحساب: <code dir="ltr">' . e(member_account_url()) . '</code></p></div>';
}
