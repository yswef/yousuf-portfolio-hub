<?php
declare(strict_types=1);
/** Web tools page (v2.6.0): starts empty; every tool is free or paid, set from the control panel. */
$tools = table_exists('tools') ? rows('SELECT * FROM tools WHERE hidden=0 ORDER BY sort_order, id DESC') : [];
page_start(['title' => t('nav_tools'), 'desc' => t('tools_sub')]);
page_head(t('nav_tools'), t('tools_title'), t('tools_sub'));
?>
<section><div class="container">
<?php if (!$tools): ?><p class="projects-empty">—</p><?php else: ?>
<?php search_box(); ?>
<div class="grid" data-filter-list>
<?php foreach ($tools as $tl):
    $u = trim((string)$tl['url']);
    $external = (bool)preg_match('#^https?://#i', $u);
    $href = $external ? $u : (($rel = preg_replace('#^/?(ar|en|es|fr|ja)/#', '', ltrim($u, '/'))) !== '' ? url($rel) : url(''));
    $title = L($tl['title_i18n'], $tl['slug']); $desc = L($tl['desc_i18n']); $paid = (int)$tl['is_paid'] === 1; ?>
  <a class="card tilt reveal" href="<?= e($href) ?>"<?= $external ? ' target="_blank" rel="noopener noreferrer"' : '' ?> data-search="<?= e(mb_strtolower($title . ' ' . $desc . ' ' . ($paid ? t('paid') : t('free')))) ?>">
    <div class="icon"><?= e((string)($tl['icon'] ?: '🧰')) ?></div>
    <h3><?= e($title) ?></h3>
    <?php if (trim($desc) !== ''): ?><p><?= e(mb_substr($desc, 0, 180)) ?></p><?php endif; ?>
    <div class="meta"><span class="chip <?= $paid ? 'gold' : 'alt' ?>"><?= $paid ? '💳 ' . e(t('paid')) : '🆓 ' . e(t('free')) ?></span><?php if ($paid && trim((string)$tl['price']) !== ''): ?><span dir="auto"><?= e((string)$tl['price']) ?></span><?php endif; ?></div>
  </a>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div></section>
<?php page_end(); ?>
