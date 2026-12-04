<?php
declare(strict_types=1);
/** Web tools page (v2.6.0): starts empty; every tool is free or paid, set from the control panel. */
return crud_module([
    'title' => ['ar' => 'أدوات الويب', 'en' => 'Web tools'], 'icon' => '🧰', 'group' => 'content', 'order' => 37, 'version' => 1,
    'table' => 'tools', 'one' => 'أداة', 'new_label' => 'أداة جديدة',
    'schema' => fn(array $T) => [
        "CREATE TABLE IF NOT EXISTS tools (id {$T['id']}, slug VARCHAR(190) UNIQUE, title_i18n TEXT NULL, desc_i18n TEXT NULL, url VARCHAR(500) NULL, icon VARCHAR(20) NULL, is_paid INT DEFAULT 0, price VARCHAR(60) NULL, hidden INT DEFAULT 0, sort_order INT DEFAULT 0, created INT, updated INT)" . $T['tail'],
    ],
    'widgets' => fn() => [['label' => 'أدوات الويب', 'value' => (int)val('SELECT COUNT(*) FROM tools')]],
    'before_save' => function (array &$d, ?array $old): void {             // the slug is only a fallback name: never change it silently on edit
        if ($old && P('slug') === '') $d['slug'] = (string)$old['slug'];
    },
    'fields' => [
        'title_i18n' => ['t' => 'i18n', 'label' => 'اسم الأداة'],
        'slug' => ['t' => 'slug', 'label' => 'الرابط المختصر', 'from' => 'title_i18n'],
        'desc_i18n' => ['t' => 'i18n_area', 'label' => 'وصف قصير', 'rows' => 3, 'max' => 2000],
        'url' => ['t' => 'url', 'label' => 'رابط الأداة', 'help' => 'رابط خارجي (https://) أو رابط داخل الموقع مثل s/my-tool/'],
        'icon' => ['t' => 'text', 'label' => 'أيقونة (إيموجي)', 'max' => 20],
        'is_paid' => ['t' => 'check', 'label' => 'مدفوعة (غير مفعّل = مجانية)'],
        'price' => ['t' => 'text', 'label' => 'السعر (نص حر — يظهر للمدفوعة)', 'max' => 60, 'ph' => '5$ / شهرياً'],
        'hidden' => ['t' => 'check', 'label' => 'مخفية عن الزوار'],
        'sort_order' => ['t' => 'num', 'label' => 'الترتيب'],
        'created' => ['t' => 'ts_created'], 'updated' => ['t' => 'ts_updated'],
    ],
    'list' => ['order' => 'sort_order, id DESC', 'columns' => [
        ['label' => 'الأداة', 'fmt' => fn($r) => e((string)($r['icon'] ?: '🧰') . ' ') . '<b>' . e(L($r['title_i18n'], $r['slug'])) . '</b>'],
        ['label' => 'النوع', 'fmt' => fn($r) => (int)$r['is_paid'] ? '<span class="chip">💳 مدفوعة' . ($r['price'] ? ' · ' . e((string)$r['price']) : '') . '</span>' : '<span class="chip">🆓 مجانية</span>'],
        ['label' => 'الرابط', 'dir' => 'ltr', 'fmt' => fn($r) => e((string)$r['url'])],
        ['label' => 'مخفية', 'fmt' => fn($r) => $r['hidden'] ? '🚫' : ''],
    ]],
]);
