<?php
declare(strict_types=1);
/**
 * Standalone notes page (v2.6.0) — a notes-app-like screen for the control panel: pick the app, write a note,
 * attach compressed images, and jump between notes with the numbering buttons at the bottom.
 * Requires the control-panel session; talks to itself through ?api=list|save|delete (JSON).
 */
define('ROOT', dirname(__DIR__));
if (session_status() !== PHP_SESSION_ACTIVE) { @session_name('ysid_admin'); @session_start(); }
require ROOT . '/core/bootstrap.php';
if (!is_file(ROOT . '/config.php')) redirect(url('install.php'));
define('LANG', 'ar');
foreach (['ui', 'crud', 'auth'] as $f) require __DIR__ . '/core/' . $f . '.php';
send_security_headers(true);
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
start_session('ysid_admin');
$_SESSION['next'] = url('admin/notes.php');
if (!admin_gate()) exit;
try { migrate_all(); } catch (Throwable $e) { adm_fatal('Migration failed: ' . $e->getMessage()); }

require_once modules_dir() . '/notes/module.php';
$apps = notes_apps();
$api = (string)($_GET['api'] ?? '');

if ($api !== '') {
    header('Content-Type: application/json; charset=utf-8');
    $out = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    try {
        if ($api === 'list') {
            $appId = (int)($_GET['app'] ?? 0);
            $rows = $appId ? rows('SELECT * FROM app_notes WHERE app_id=? ORDER BY pinned DESC, id DESC LIMIT 300', [$appId]) : rows('SELECT * FROM app_notes ORDER BY pinned DESC, id DESC LIMIT 300');
            $list = [];
            foreach ($rows as $n) $list[] = ['id' => (int)$n['id'], 'app_id' => (int)$n['app_id'], 'app' => $apps[(int)$n['app_id']] ?? '', 'title' => (string)$n['title'], 'body' => (string)$n['body'],
                'images' => array_map(fn($i) => ['name' => $i, 'url' => upload_url($i)], notes_images($n['images'])), 'pinned' => (int)$n['pinned'], 'updated' => ts_fmt($n['updated'] ?: $n['created'])];
            $out(['ok' => true, 'notes' => $list, 'csrf' => csrf_token()]);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(['ok' => false, 'error' => 'POST فقط'], 405);
        if (!csrf_ok()) $out(['ok' => false, 'error' => 'انتهت الجلسة، أعد تحميل الصفحة.'], 403);
        if ($api === 'save') {
            $id = (int)($_POST['id'] ?? 0); $old = $id ? notes_row($id) : null;
            if ($id && !$old) $out(['ok' => false, 'error' => 'الملاحظة غير موجودة.'], 404);
            $appId = (int)($_POST['app_id'] ?? 0); if ($appId !== 0 && !isset($apps[$appId])) $appId = 0;
            $title = trim((string)($_POST['title'] ?? '')); $body = trim((string)($_POST['body'] ?? ''));
            if ($title === '' && $body === '') $out(['ok' => false, 'error' => 'اكتب عنواناً أو نصاً للملاحظة.'], 422);
            $keep = [];
            foreach ((array)($_POST['keep_images'] ?? []) as $n) if (is_string($n) && in_array($n, notes_images($old['images'] ?? ''), true)) $keep[] = $n;
            notes_drop_unkept($old, $keep);
            $new = notes_store_images($_FILES['images'] ?? null);
            $newId = notes_save_row($id, $appId, $title !== '' ? $title : mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 60), $body, array_merge($keep, $new), !empty($_POST['pinned']) ? 1 : 0);
            audit('note_save', (string)$appId);
            $out(['ok' => true, 'id' => $newId, 'stored' => count($new)]);
        }
        if ($api === 'delete') {
            $n = notes_row((int)($_POST['id'] ?? 0));
            if (!$n) $out(['ok' => false, 'error' => 'الملاحظة غير موجودة.'], 404);
            foreach (notes_images($n['images']) as $img) delete_upload($img);
            q('DELETE FROM app_notes WHERE id=?', [$n['id']]); audit('note_delete', (string)$n['id']);
            $out(['ok' => true]);
        }
        $out(['ok' => false, 'error' => 'طلب غير معروف.'], 400);
    } catch (Throwable $e) {
        error_log('[notes api] ' . $e->getMessage());
        $out(['ok' => false, 'error' => 'حدث خطأ، راجع data/php-error.log'], 500);
    }
}

$appId = (int)($_GET['app'] ?? 0); if ($appId !== 0 && !isset($apps[$appId])) $appId = 0;
?><!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow"><meta name="color-scheme" content="dark"><meta name="theme-color" content="#040912"><title>الملاحظات</title>
<link rel="icon" href="<?= url('assets/img/favicon-32.png') ?>"><link rel="stylesheet" href="<?= url('assets/css/fonts.css') ?>"><link rel="stylesheet" href="<?= url('admin/assets/admin.css') ?>?v=5"><link rel="stylesheet" href="<?= url('admin/assets/notes.css') ?>?v=1"></head>
<body class="notes-app" data-api="<?= e(url('admin/notes.php')) ?>" data-app="<?= $appId ?>"><main class="main" id="main">
  <div class="notes-top">
    <a class="btn ghost sm" href="<?= e(adm_url('notes')) ?>">← لوحة التحكم</a>
    <h1>📝 الملاحظات</h1>
    <select id="appSel" aria-label="التطبيق"><option value="0">— كل التطبيقات —</option><?php foreach ($apps as $id => $name): ?><option value="<?= $id ?>"<?= $appId === $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select>
    <button class="btn" id="newBtn" type="button">+ ملاحظة</button>
  </div>
  <div id="msg" class="notes-msg" aria-live="polite"></div>
  <section class="editor" id="editor" hidden>
    <input type="hidden" id="nId" value="0">
    <label>العنوان<input id="nTitle" maxlength="190" placeholder="عنوان الملاحظة"></label>
    <label>التطبيق<select id="nApp"><option value="0">— بدون تطبيق —</option><?php foreach ($apps as $id => $name): ?><option value="<?= $id ?>"><?= e($name) ?></option><?php endforeach; ?></select></label>
    <label>النص<textarea id="nBody" placeholder="اكتب الملاحظة…"></textarea></label>
    <label>صور (تُضغط في المتصفح قبل الرفع: 1280px / جودة 70)<input id="nImages" type="file" accept="image/jpeg,image/png,image/webp" multiple></label>
    <div class="thumbs" id="nThumbs"></div>
    <label class="chk"><input type="checkbox" id="nPinned"> تثبيت في الأعلى</label>
    <div class="row" style="margin-top:10px"><button class="btn" id="saveBtn" type="button">حفظ</button><button class="btn ghost" id="cancelBtn" type="button">إلغاء</button><button class="btn danger" id="delBtn" type="button">حذف</button></div>
  </section>
  <section id="list"><p class="muted">جارٍ التحميل…</p></section>
</main>
<nav class="pager" id="pager" aria-label="ترقيم الملاحظات"></nav>
<script src="<?= url('admin/assets/notes.js') ?>?v=1" defer></script>
</body></html>
