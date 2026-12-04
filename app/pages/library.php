<?php
require_once ROOT . '/core/sites.php';
$admin = is_admin_viewer();
$member = function_exists('member_signed_in') && member_signed_in();
$sites = table_exists('sites') ? rows('SELECT * FROM sites') : [];
usort($sites, fn($a, $b) => [(int)($a['sort'] ?? 0), -(int)$a['id']] <=> [(int)($b['sort'] ?? 0), -(int)$b['id']]);
$cats = site_categories();
$sites = array_values(array_filter($sites, function (array $s) use ($cats, $admin): bool {
    $c = $cats[(string)($s['category'] ?? '')] ?? null;
    return $admin || !$c || (string)$c['audience'] !== 'admin';          // app-plan / team tools never show to regular users
}));
page_start(['title' => t('nav_library')]);
page_head(t('nav_library'), t('nav_library'), t('library_sub'));
?>
<section><div class="container">
<?php if (!$sites): ?><p class="projects-empty">—</p><?php else: ?>
<?php search_box(); ?>
<div class="grid" data-filter-list>
<?php foreach ($sites as $s):
    $acc = site_access($s, null);
    $locked = !site_can_view($acc, $admin, $member);                 // members see their own sites unlocked (v2.7.0)
    $isPage = ($s['kind'] ?? 'site') === 'page';
    $desc = trim((string)($s['description'] ?? ''));
    $cat = $cats[(string)($s['category'] ?? '')] ?? null; ?>
  <a class="card tilt reveal" href="<?= e(url('s/' . $s['slug'] . '/')) ?>" data-search="<?= e(mb_strtolower($s['title'] . ' ' . $desc)) ?>">
    <div class="icon"><?= $locked ? '🔒' : ($isPage ? '📄' : '📘') ?></div>
    <h3><?= e($s['title']) ?></h3>
    <?php if ($desc !== ''): ?><p><?= e(mb_substr($desc, 0, 180)) ?></p><?php endif; ?>
    <div class="meta"><?php if ($cat): ?><span class="chip"><?= e((string)$cat['icon'] . ' ' . (string)$cat['title_ar']) ?></span><?php endif; ?><?php if ($locked): ?><span class="chip"><?= $acc === 'members' ? '👥 ' . e(t('member_lock_members')) : '🔒' ?></span><?php endif; ?></div>
  </a>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div></section>
<?php page_end(); ?>
