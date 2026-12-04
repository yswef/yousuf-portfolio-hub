<?php
declare(strict_types=1);
/** Ready-made prompts (v2.6.0): every item opens as a formatted, interactive HTML file. */
$list = table_exists('ready_prompts') ? rows('SELECT * FROM ready_prompts WHERE hidden=0 ORDER BY sort, id') : [];
$groups = ready_prompt_groups();
page_start(['title' => t('nav_ready'), 'desc' => t('ready_sub')]);
page_head(t('nav_ready'), t('ready_title'), t('ready_sub'));
?>
<section><div class="container">
<p class="cta"><a class="btn btn-gold" href="<?= lurl('prompts') ?>">✨ <?= e(t('builder_open')) ?></a></p>
<?php if (!$list): ?><p class="projects-empty">—</p><?php else: ?>
<?php search_box(); ?>
<div class="grid" data-filter-list>
<?php foreach ($list as $p):
    $g = $groups[(string)$p['category']] ?? ['—', '•']; $fields = (array)json_decode((string)$p['fields_json'], true);
    $href = lurl('ready-prompts/' . $p['slug']); ?>
  <article class="card tilt reveal" data-search="<?= e(mb_strtolower($p['title'] . ' ' . $p['summary'] . ' ' . $g[0])) ?>">
    <div class="icon"><?= e((string)($p['icon'] ?: '✨')) ?></div>
    <h3><a href="<?= e($href) ?>"><?= e($p['title']) ?></a></h3>
    <p><?= e(mb_substr((string)$p['summary'], 0, 180)) ?></p>
    <div class="meta"><span class="chip"><?= e($g[1] . ' ' . $g[0]) ?></span><?php if ($fields): ?><span class="chip alt">✎ <?= count($fields) ?></span><?php endif; ?><?php if ((int)$p['image']): ?><span class="chip alt">🖼</span><?php endif; ?></div>
    <div class="project-links"><a href="<?= e($href) ?>"><?= e(t('open_prompt')) ?></a><a href="<?= e($href . '?download=1') ?>" download><?= e(t('download_html')) ?></a></div>
  </article>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div></section>
<?php page_end(); ?>
