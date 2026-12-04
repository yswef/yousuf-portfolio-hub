<?php
declare(strict_types=1);
/** Member prompt builder (v2.6.0): category cards, a wizard (requirement, idea name + name generator, description, numbered features, public/private), and published member prompts. */
start_session();

// an approved public prompt can be downloaded as a standalone interactive HTML file
if (isset($_GET['file']) && table_exists('prompt_requests')) {
    $r = row("SELECT * FROM prompt_requests WHERE id=? AND status='approved' AND visibility='public'", [(int)$_GET['file']]);
    if ($r) {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; base-uri 'none'; form-action 'none'");
        if (isset($_GET['download'])) header('Content-Disposition: attachment; filename="member-prompt-' . (int)$r['id'] . '.html"');
        echo prompt_html_file('برومت — ' . (string)($r['idea_name'] ?: 'بدون اسم'), (string)$r['prompt_text'], ['lang' => LANG, 'filename' => 'member-prompt-' . (int)$r['id'], 'self_url' => lurl('prompts') . '?file=' . (int)$r['id'] . '&download=1']);
        exit;
    }
    http_response_code(404);                     // asked for a prompt file that is not published (yet)
}

$cats = table_exists('prompt_categories') ? rows('SELECT * FROM prompt_categories WHERE hidden=0 ORDER BY sort, id') : [];
$catBySlug = array_column($cats, null, 'slug');
$msg = ''; $err = ''; $old = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && table_exists('prompt_requests')) {
    $old = array_map(static fn($v) => is_string($v) ? trim($v) : $v, $_POST);
    $cat = $catBySlug[(string)($old['category'] ?? '')] ?? null;
    $req = mb_substr((string)($old['requirement'] ?? ''), 0, 2000);
    $features = array_values(array_filter(array_map(static fn($x) => mb_substr(trim((string)$x), 0, 300), (array)($_POST['feature'] ?? [])), static fn($x) => $x !== ''));
    $names = array_values(array_filter(array_map(static fn($x) => mb_substr(trim((string)$x), 0, 80), (array)($_POST['names'] ?? [])), static fn($x) => $x !== ''));
    foreach (preg_split('/[،,\n]+/u', (string)($old['names_text'] ?? '')) ?: [] as $n) if (trim($n) !== '') $names[] = mb_substr(trim($n), 0, 80);
    $names = array_values(array_unique(array_slice($names, 0, 30)));
    if (!csrf_ok()) $err = t('f_err_csrf');
    elseif (($old['website'] ?? '') !== '') $msg = t('builder_sent');                                   // honeypot: pretend success
    elseif (!rate_hit('prompt_build:' . hmac(client_ip()), 10, 3600)) $err = t('f_err_rate');
    elseif (!$cat || mb_strlen($req) < 5) $err = t('builder_err');
    else {
        $vis = ($old['visibility'] ?? 'public') === 'private' ? 'private' : 'public';
        $d = ['category' => (string)$cat['slug'], 'requirement' => $req, 'idea_name' => mb_substr((string)($old['idea_name'] ?? ''), 0, 190),
            'names_json' => json_encode($names, JSON_UNESCAPED_UNICODE), 'description' => mb_substr((string)($old['description'] ?? ''), 0, 5000),
            'features_json' => json_encode(array_slice($features, 0, 20), JSON_UNESCAPED_UNICODE), 'visibility' => $vis, 'status' => 'pending',
            'lang' => LANG, 'ip_hash' => hmac(client_ip()), 'created' => time()];
        $d['prompt_text'] = prompt_builder_text($cat, ['requirement' => $d['requirement'], 'idea_name' => $d['idea_name'], 'names' => $names, 'description' => $d['description'], 'features' => $features, 'visibility' => $vis]);
        $id = ins('prompt_requests', $d);
        $_SESSION['built_prompt'] = ['id' => $id, 'text' => $d['prompt_text'], 'visibility' => $vis, 'name' => $d['idea_name']];
        redirect(lurl('prompts'));
    }
}
$built = $_SESSION['built_prompt'] ?? null; unset($_SESSION['built_prompt']);
$published = table_exists('prompt_requests') ? rows("SELECT * FROM prompt_requests WHERE status='approved' AND visibility='public' ORDER BY id DESC LIMIT 60") : [];
$f = static fn($k) => e((string)($old[$k] ?? ''));
$parts = prompt_builder_name_parts();
page_start(['title' => t('nav_prompts'), 'desc' => t('prompts_sub')]);
page_head(t('nav_prompts'), t('prompts_title'), t('prompts_sub'));
?>
<section><div class="container">
<?php if ($msg): ?><div class="note ok"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="note bad"><?= e($err) ?></div><?php endif; ?>

<details class="card builder" id="wizard" data-parts="<?= e(json_encode($parts, JSON_UNESCAPED_UNICODE)) ?>"<?= $err ? ' open' : '' ?>>
  <summary class="btn btn-gold">✨ <?= e(t('builder_open')) ?></summary>
  <form method="post" class="contact-form" id="builderForm" novalidate><?= csrf_field() ?>
    <input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off" aria-hidden="true">
    <label><?= e(t('builder_cat')) ?> *<select name="category" required><?php foreach ($cats as $c): ?><option value="<?= e($c['slug']) ?>"<?= ($old['category'] ?? '') === $c['slug'] ? ' selected' : '' ?>><?= e($c['icon'] . ' ' . $c['title']) ?></option><?php endforeach; ?></select></label>
    <label><?= e(t('builder_req')) ?> *<textarea name="requirement" rows="3" required maxlength="2000" placeholder="<?= e(t('builder_req_ph')) ?>"><?= $f('requirement') ?></textarea></label>
    <div class="two">
      <label><?= e(t('builder_name')) ?><input name="idea_name" id="ideaName" maxlength="190" value="<?= $f('idea_name') ?>" placeholder="<?= e(t('builder_name_ph')) ?>"></label>
      <label><?= e(t('builder_keywords')) ?><span class="row" style="margin:0"><input id="nameKeys" maxlength="80" placeholder="<?= e(t('builder_keywords_ph')) ?>"><button type="button" class="btn btn-ghost" id="genNames">🎲 <?= e(t('builder_names_btn')) ?></button></span></label>
    </div>
    <div class="chips" id="nameChips" aria-live="polite"></div>
    <div id="nameHidden"></div>
    <label><?= e(t('builder_names')) ?><input name="names_text" maxlength="600" value="<?= $f('names_text') ?>" placeholder="<?= e(t('builder_names_ph')) ?>"></label>
    <label><?= e(t('builder_desc')) ?><textarea name="description" rows="4" maxlength="5000" placeholder="<?= e(t('builder_desc_ph')) ?>"><?= $f('description') ?></textarea></label>
    <fieldset class="features" id="features" data-label="<?= e(t('builder_feature')) ?>" data-ph="<?= e(t('builder_feature_ph')) ?>" data-remove="<?= e(t('builder_remove')) ?>" style="border:0;padding:0;margin:0 0 14px">
      <legend style="font-weight:700;margin-bottom:8px"><?= e(t('builder_features')) ?></legend>
      <?php $oldF = (array)($_POST['feature'] ?? []); $n = max(3, count($oldF)); for ($i = 0; $i < $n; $i++): ?>
      <details class="feature"<?= $i === 0 ? ' open' : '' ?> style="margin-bottom:8px;border:1px solid var(--border);border-radius:12px;padding:10px 14px">
        <summary style="cursor:pointer;font-weight:700"><?= e(t('builder_feature')) ?> <span class="fnum"><?= $i + 1 ?></span></summary>
        <textarea name="feature[]" rows="2" maxlength="300" placeholder="<?= e(t('builder_feature_ph')) ?>" style="margin-top:8px"><?= e((string)($oldF[$i] ?? '')) ?></textarea>
        <button type="button" class="btn btn-ghost remove-feature" style="margin-top:6px"><?= e(t('builder_remove')) ?></button>
      </details>
      <?php endfor; ?>
    </fieldset>
    <button type="button" class="btn btn-ghost" id="addFeature">＋ <?= e(t('builder_add_feature')) ?></button>
    <fieldset style="border:0;padding:0;margin:14px 0">
      <legend style="font-weight:700;margin-bottom:8px"><?= e(t('builder_visibility')) ?></legend>
      <label class="chk" style="display:inline-flex;gap:8px;align-items:center;margin-inline-end:18px"><input type="radio" name="visibility" value="public"<?= ($old['visibility'] ?? 'public') !== 'private' ? ' checked' : '' ?>> 🌐 <?= e(t('builder_public')) ?></label>
      <label class="chk" style="display:inline-flex;gap:8px;align-items:center"><input type="radio" name="visibility" value="private"<?= ($old['visibility'] ?? '') === 'private' ? ' checked' : '' ?>> 🔒 <?= e(t('builder_private')) ?></label>
    </fieldset>
    <p class="muted"><?= e(t('builder_note')) ?></p>
    <button class="btn btn-gold" type="submit"><?= e(t('builder_submit')) ?></button>
  </form>
</details>

<?php if ($built): ?>
<div class="card" id="built">
  <h2><?= e(t('builder_result')) ?> <?= $built['visibility'] === 'private' ? '🔒' : '🌐' ?></h2>
  <p class="muted"><?= e($built['visibility'] === 'private' ? t('builder_sent_private') : t('builder_sent')) ?></p>
  <pre class="prompt-out" id="builtText" tabindex="0" style="white-space:pre-wrap;overflow-wrap:anywhere;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:14px;font-size:.86rem;line-height:1.9"><?= e($built['text']) ?></pre>
  <div class="cta"><button type="button" class="btn btn-gold" data-copy="#builtText">📋 <?= e(t('copy')) ?></button><button type="button" class="btn btn-ghost" id="dlBuilt">⬇ <?= e(t('download_txt')) ?></button></div>
</div>
<?php endif; ?>

<h2 class="section-title" style="margin-top:28px"><?= e(t('builder_cats')) ?></h2>
<div class="grid">
<?php foreach ($cats as $c): ?>
  <a class="card tilt reveal" href="#wizard" data-pick-cat="<?= e($c['slug']) ?>">
    <div class="icon"><?= e((string)$c['icon']) ?></div><h3><?= e($c['title']) ?></h3><p><?= e(mb_substr((string)$c['role_text'], 0, 160)) ?></p>
  </a>
<?php endforeach; ?>
  <a class="card tilt reveal" href="<?= lurl('ready-prompts') ?>"><div class="icon">📚</div><h3><?= e(t('nav_ready')) ?></h3><p><?= e(t('ready_sub')) ?></p></a>
</div>

<?php if ($published): ?>
<h2 class="section-title" style="margin-top:28px"><?= e(t('builder_published')) ?></h2>
<div class="grid">
<?php foreach ($published as $r): $cat = $catBySlug[(string)$r['category']] ?? null; ?>
  <article class="card reveal">
    <div class="icon"><?= e((string)($cat['icon'] ?? '✨')) ?></div>
    <h3><?= e((string)($r['idea_name'] ?: t('builder_untitled'))) ?></h3>
    <p><?= e(mb_substr((string)$r['requirement'], 0, 160)) ?></p>
    <details style="margin-top:8px"><summary style="cursor:pointer;font-weight:700"><?= e(t('open_prompt')) ?></summary>
      <pre style="white-space:pre-wrap;overflow-wrap:anywhere;font-size:.8rem;line-height:1.8;margin-top:8px"><?= e((string)$r['prompt_text']) ?></pre>
      <div class="cta"><button type="button" class="btn btn-ghost" data-copy-prev>📋 <?= e(t('copy')) ?></button><a class="btn btn-ghost" href="<?= e(lurl('prompts') . '?file=' . (int)$r['id'] . '&download=1') ?>" download><?= e(t('download_html')) ?></a></div>
    </details>
  </article>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div></section>
<script src="<?= url('assets/js/prompts.js') ?>?v=1" defer></script>
<?php page_end(); ?>
