<?php
declare(strict_types=1);
/**
 * Development prompts for hosted sites, pages and documentation (v2.6.0).
 *
 * site_prompt($category, $options) returns the ready-to-copy prompt for a site type: the eight unified rules,
 * the unified layout (sidebar navigation, footer, logo, floating button, sitemap), Arabic + English, account +
 * data sync, long-lived cache, zip delivery, and — for PHP — the site-kit contract and the install map.
 * prompt_html_file() wraps any prompt in a standalone, interactive HTML file (copy / download / print).
 */

if (!function_exists('site_prompt_rules')) {
    /** The eight rules the owner confirmed for every prompt type. */
    function site_prompt_rules(): array {
        return [
            'حسّن الصفحات واتبع تنسيقاً محدّداً، والألوان تناسب موضوع الموقع نفسه — لا ألوان الموقع الأساسي ولا أي قيد على الألوان (اختر لوحة ألوان مريحة وعالية التباين، مع وضع داكن وفاتح).',
            'الموقع متعدّد الصفحات: كل موضوع في صفحة مستقلة، وليس صفحة واحدة فيها كل البيانات.',
            'واجهات عصرية وحديثة بخط واضح، والتنقّل قائمة جانبية جميلة وتفاعلية تعمل على جميع الأجهزة (هاتف، جهاز لوحي، حاسوب) — ليست قائمة علوية.',
            'فوتر موحّد في كل الصفحات باسم المالك وحقوقه، وشعار يرجع إلى رئيسية الموقع نفسه، وزر عائم للعودة إلى لوحة التحكم يظهر فقط لمن هو مسجّل في لوحة التحكم (يحقنه النظام تلقائياً — لا تبنِه)، وخريطة موقع كاملة تظهر فيها كل صفحة تُضاف لاحقاً.',
            'مواقع وصفحات PHP مقبولة: مع خريطة تثبيت مثل لوحات التحكم، وقاعدة البيانات هي الموجودة، والمستخدمون هم الموجودون، والصور والملفات تُحفظ في مجلد الرفع الموجود، وجداول جديدة مسموحة وتُنشأ تلقائياً، وملف البيانات موحّد.',
            'الدخول: الموقع كله متاح بلا حساب، ما عدا الصفحات التي يحددها المالك من لوحة التحكم (مواقع تعليمية، أدوات ويب، تنزيل تطبيقات، منشئ برومتات…). لا تبنِ نظام حسابات خاصاً بك؛ الحساب موحّد من اللوحة الأم.',
            'في كل برومت: تسجيل دخول الحساب ومزامنة بياناته بين الأجهزة، وكاش يُخزَّن لفترات طويلة، والمخرجات تُعاد كملف مضغوط إذا كانت ملفّين فأكثر.',
            'أضف ما يناسب: تهيئة محركات البحث SEO على أساس الملف الشخصي للمالك، ولغتا الموقع العربية والإنجليزية.',
        ];
    }
}

if (!function_exists('site_prompt_layout')) {
    function site_prompt_layout(bool $php): array {
        $kit = $php ? 'site_footer()' : 'عنصر <footer data-yd-footer></footer> فارغ';
        return [
            '■ الهيكل الموحّد لكل صفحة (إلزامي):',
            '1) القائمة الجانبية: ثابتة على الحاسوب، وقابلة للفتح والإغلاق على الهاتف بزر واضح، مع تمييز الصفحة الحالية، وقابلة للطي، وتعمل باللمس ولوحة المفاتيح. هي التنقّل الوحيد في الموقع — لا قائمة علوية.',
            '2) منطقة المحتوى: عنوان الصفحة ثم سطر وصف قصير، ثم المحتوى داخل بطاقات مرتّبة من الأهم إلى الأقل.',
            '3) الشعار: في أعلى القائمة الجانبية، ويُكتب هكذا: <a class="yd-logo" data-yd-logo href="./">…</a> — النظام يصحّح الرابط إلى رئيسية الموقع.',
            '4) الفوتر: ' . $kit . ' — النظام يملؤه باسم المالك وحقوقه ورابط الموقع الأساسي ورابط خريطة الموقع. لا تكتب فوتراً آخر.',
            '5) الزر العائم: لا تبنِه ولا تضع زر عودة ثابتاً؛ النظام يحقنه للمسجّل في لوحة التحكم فقط.',
            '6) خريطة الموقع: صفحة sitemap.html يولّدها النظام تلقائياً من صفحات الموقع — لا تنشئها، وضع رابطها في القائمة الجانبية.',
            '7) صفحة 404 موحّدة يولّدها النظام — لا تنشئها.',
            '',
            '■ العرض (إلزامي):',
            '• تصميم mobile-first من عرض 360px: لا شيء يخرج عن عرض الشاشة، والجداول العريضة تُمرَّر أفقياً داخل بطاقتها.',
            '• أهداف لمس لا تقل عن 44px، ومسافات مريحة، وزوايا دائرية ناعمة، وحركات خفيفة تحترم تفضيل تقليل الحركة.',
            '• خط عربي واضح (Cairo أو Tajawal أو ما شابه) بملفات خط محلية داخل الموقع (woff2 في assets/fonts/) — لا CDN ولا خطوط خارجية.',
            '• كل الأصول (خطوط، أيقونات، سكربتات، صور) داخل مجلد الموقع نفسه؛ لا روابط إلى مواقع خارجية في CSS أو JS.',
            '• ألوان الموقع من اختيارك حسب الموضوع، مع تباين واضح ودعم الوضع الداكن والفاتح.',
        ];
    }
}

if (!function_exists('site_prompt_account')) {
    function site_prompt_account(bool $php): array {
        $l = [
            '■ الحساب والمزامنة (إلزامي في كل صفحة):',
            '• الحساب موحّد من اللوحة الأم: لا نموذج تسجيل أو دخول خاص بالموقع.',
        ];
        if ($php) {
            $l[] = '• في أول كل صفحة محمية: site_require_member(); — يحوّل الزائر إلى صفحة الدخول الموحّدة ثم يعيده إلى الصفحة نفسها.';
            $l[] = '• الحساب الحالي: $u = site_member(); (مصفوفة فيها id و email و name و status و since، أو null للزائر أو لحساب غير مفعّل).';
            $l[] = '• روابط جاهزة لصفحات الحساب: site_member_login_url() · site_member_register_url() · site_member_account_url().';
            $l[] = '• مزامنة بيانات الحساب بين الأجهزة: site_sync_get(\'مفتاح\') و site_sync_set(\'مفتاح\', $value) — احفظ بها التقدّم والإعدادات والمفضلة، ولا تعتمد على المتصفح وحده.';
            $l[] = '• الزائر (site_member() = null) يجب أن يرى الصفحة بلا أخطاء: أخفِ المحتوى الخاص بدل أن تعرضه، ولا تنشئ نموذج تسجيل أو دخولاً خاصاً بالموقع.';
        } else {
            $l[] = '• في المواقع الثابتة لا يوجد حساب: اجعل الصفحة تعمل كاملة للزائر، واحفظ تفضيلاته محلياً داخل try/catch (الموقع العام يعمل في أصل معزول قد يمنع التخزين المحلي).';
        }
        $l[] = '• الكاش: الأصول بإصدار في الرابط (app.css?v=1 و app.js?v=1) لأن النظام يخزّنها طويلاً، وغيّر الإصدار عند تعديل الملف.';
        return $l;
    }
}

if (!function_exists('site_prompt_kit')) {
    /** The PHP site-kit contract (what the panel provides to a hosted PHP site). */
    function site_prompt_kit(): array {
        return [
            '■ حقيبة الموقع (PHP) — يوفّرها النظام، لا تكتبها:',
            '• في أول كل ملف PHP: require_once __DIR__ . \'/_kit/site.php\'; (النظام ينشئ هذا الملف ويحدّثه).',
            '• قاعدة البيانات الموحّدة (استعلامات محمية فقط): site_rows($sql, $params) · site_row() · site_val() · site_q() · site_ins($table, $data) · site_upd($table, $data, $where, $params) · site_del($table, $where, $params).',
            '• الكورسات (v2.7.0): دوال جاهزة تنشئ جداولها بنفسها — site_courses() · site_course($slug) · site_course_lessons($id) · site_course_enroll($id) · site_course_attend($id) · site_course_progress($id) · site_course_lesson_open($lesson) · site_course_tests($id) · site_test_questions($id) · site_test_submit($id, $answers) · site_test_best($id) · site_test_unlocked($test) · site_course_level($id). لا تُعرّف جداول courses/lessons/enrollments/tests/questions في SITE_MAP.json.',
            '• الجداول: اكتب {اسم_الجدول} داخل الاستعلام (مثلاً: site_rows("SELECT * FROM {lessons} WHERE course_id=? ORDER BY sort", [$id])) والنظام يحوّله إلى site_<slug>_<اسم_الجدول>. أنشئ الجدول مرة واحدة بـ site_ensure_table(\'lessons\', \'title VARCHAR(190) NOT NULL, body TEXT NULL, sort INT DEFAULT 0\') — والنظام ينشئه تلقائياً من خريطة التثبيت.',
            '• الإعدادات: site_setting(\'key\', \'قيمة افتراضية\') و site_set_setting(\'key\', $value).',
            '• الاستجابات: site_json([\'data\' => …]) للـ AJAX (تطبع JSON وتخرج).',
            '• الحماية: site_csrf_field() داخل كل نموذج، و if (!site_csrf_ok()) { … } قبل الحفظ.',
            '• الرفع: $name = site_upload($_FILES[\'file\'], true); ثم site_upload_url($name) — الصور حتى 5MB (يُعاد ترميزها)، والملفات حتى 20MB، ولا تُقبل ملفات PHP.',
            '• الروابط: site_url(\'page.php\') و site_asset(\'assets/app.css\') و site_sitemap_url().',
            '• صفحات الموقع: site_pages() تُرجع كل الصفحات (الملف، العنوان، الرابط) — ابنِ منها القائمة الجانبية وخريطة الموقع، فتظهر أي صفحة جديدة تلقائياً.',
            '• SEO: ضع site_seo([\'title\' => …, \'description\' => …, \'path\' => \'page.php\']) داخل <head> (عنوان، وصف، canonical، Open Graph، JSON-LD على أساس ملف المالك).',
            '• الفوتر والشعار: site_footer() و site_logo(\'اسم الموقع\').',
            '• ممنوع منعاً باتاً: كتابة اسم مستخدم أو كلمة مرور أو مسار قاعدة البيانات، أو include/require لملفات خارج مجلد الموقع، أو eval / shell_exec / system، أو تعديل ملفات اللوحة الأم.',
        ];
    }
}

if (!function_exists('site_prompt_map_spec')) {
    function site_prompt_map_spec(string $slug): array {
        return [
            '■ خريطة التثبيت SITE_MAP.json (إلزامية لمواقع PHP — في جذر الموقع):',
            '{',
            '  "schema": "mother-panel.site-map/1.0",',
            '  "site": {"slug": "' . $slug . '", "title": "…", "category": "…", "languages": ["ar", "en"]},',
            '  "files": [{"path": "index.php", "sha256": "بصمة SHA-256 للملف", "order": 1}, …],',
            '  "tables": [{"name": "lessons", "columns": "title VARCHAR(190) NOT NULL, body TEXT NULL, sort INT DEFAULT 0"}, …],',
            '  "settings": {"welcome_text": "…"},',
            '  "verify": ["افتح /s/' . $slug . '/ وتأكد من ظهور الصفحة الرئيسية", "جرّب نموذج الحفظ وتأكد من حفظ السجل"]',
            '}',
            '• اكتب أعمدة الجدول بصيغة محمولة (VARCHAR و TEXT و INT فقط، بلا AUTO_INCREMENT — النظام يضيف المفتاح الأساسي id).',
            '• احسب sha256 لكل ملف بعد كتابته نهائياً (في بيئة لينكس: sha256sum file).',
        ];
    }
}

if (!function_exists('site_prompt_delivery')) {
    function site_prompt_delivery(string $slug, bool $php): array {
        return [
            '■ التسليم (إلزامي):',
            '• ملف واحد فقط إذا كان الموقع صفحة واحدة (index.html أو index.php).',
            '• ملف مضغوط ZIP واحد إذا كان الموقع ملفّين فأكثر — جذر الـ zip هو جذر الموقع مباشرة (بلا مجلد خارجي)، وبلا .git وبلا node_modules وبلا أي توكن أو كلمة مرور.',
            '• أسماء الملفات: index.html أو index.php للرئيسية، ثم أسماء قصيرة واضحة بالإنجليزية (about.html، courses.php، assets/app.css، assets/app.js، assets/fonts/…).',
            '• ملف site.json في الجذر (بيانات يقرؤها النظام): {"title": "…", "category": "…", "description": "…", "icon": "assets/icon.png", "colors": {"primary": "#…", "background": "#…"}, "languages": ["ar","en"]}.',
            '• المجلدات والملفات التي تبدأ بشرطة سفلية (_) لا تُسجَّل كصفحات (استخدمها للملفات المشتركة مثل _partials/header.php).',
            '• بعد التسليم أعطِ قائمة تحقق قصيرة: ما الذي بُني، وكيف جرّبته، وما الذي بقي اختيارياً.',
        ];
    }
}

if (!function_exists('site_prompt_category_rules')) {
    /** Extra rules per site type (the category contract). */
    function site_prompt_category_rules(string $slug): array {
        return match ($slug) {
            'app-plan' => [
                '• أقسام الخطة: الفكرة والهدف، المستخدمون، المميزات (مرقّمة)، الشاشات، الجداول والبيانات، واجهة الـ API، خارطة الطريق على مراحل، المخاطر والبدائل.',
                '• الموقع للمالك فقط ولا يظهر للمستخدمين العاديين — لا تضع روابط مشاركة عامة ولا تطلب حساباً.',
            ],
            'educational' => [
                '• الصفحة الرئيسية عامة وتعرض الكورسات (مجانية ومدفوعة) من site_courses().',
                '• صفحة لكل كورس (المحتوى، المستوى، السعر، عدد الدروس) وصفحة لكل درس — الدروس والاختبارات site_require_member() في أولها.',
                '• استخدم دوال الحقيبة الجاهزة (لا تنشئ جداولك للكورسات): site_course_enroll($id) للتسجيل، site_course_attend($id) لتسجيل الحضور اليومي، site_course_lesson_open($lesson) لمعرفة ما إذا كان الدرس مفتوحاً، site_course_progress($id) لشريط التقدّم.',
                '• الاختبارات بمستويات: site_course_tests($id) · site_test_questions($id) · site_test_submit($id, $answers) · site_test_best($id) · site_test_unlocked($test).',
                '• كل نموذج POST فيه site_csrf_field() ويُفحص بـ site_csrf_ok() قبل الحفظ.',
                '• لا تنفّذ الدفع الإلكتروني: الكورس المدفوع يُسجَّل فيه العضو ويبقى pending، والمالك يفعّله من لوحة التحكم ← المواقع ← 🎓 الكورسات ← المسجّلون. المحتوى كله يُدار من اللوحة نفسها، فلا تبني صفحة إدارة داخل الموقع.',
                '• أزرار الدخول والحساب من site_member_login_url() و site_member_account_url() — لا نموذج دخول داخل الموقع.',
            ],
            'docs' => [
                '• صفحة لكل موضوع، وفهرس جانبي من site_pages()، وبحث فوري في العناوين والمحتوى.',
                '• اكتب أمثلة قابلة للنسخ (زر نسخ لكل مثال).',
            ],
            'landing' => [
                '• صفحة واحدة أو صفحتان: رئيسية + شكر أو تواصل.',
                '• عنوان واضح، فائدة واحدة، زر إجراء واحد، وإثبات اجتماعي اختياري.',
            ],
            'web-tools' => [
                '• صفحة لكل أداة، والأداة تعمل في المتصفح فوراً.',
                '• إعدادات المستخدم تُحفظ في حسابه (site_sync_set) لا في المتصفح فقط.',
            ],
            'app-downloads' => [
                '• بطاقة لكل تطبيق: الاسم، الإصدار، الحجم، النظام، رابط التنزيل، وملاحظات التثبيت.',
                '• الروابط إلى ملفاتك في مجلد التنزيل (/dl/) أو روابط HTTPS عامة.',
            ],
            'prompt-builder' => [
                '• خطوات متسلسلة: الفكرة ← التفاصيل ← المميزات المرقّمة ← المراجعة، مع معاينة فورية للنص الناتج ونسخه.',
            ],
            'portfolio' => [
                '• شبكة أعمال مع تصفية، وصفحة تفاصيل لكل عمل، وتحميل كسول للصور.',
            ],
            'blog' => [
                '• قائمة مقالات مع تصفية بالوسوم، وصفحة قراءة لكل مقال، ووقت قراءة تقديري.',
            ],
            'forms' => [
                '• النماذج تُحفظ في جدول submissions في القاعدة الموحّدة، مع حماية CSRF والتحقق من المدخلات.',
                '• أظهر رسالة نجاح واضحة ولا تعرض بيانات المشاركين للزوار.',
            ],
            'faq', 'legal', 'status' => [
                '• صفحات ثابتة فقط (HTML/CSS/JS) بلا PHP.',
                '• كل سؤال أو بند في بطاقة قابلة للطي.',
            ],
            'team-tools' => [
                '• أدوات داخلية للمالك والفريق — لا تظهر للمستخدمين العاديين.',
            ],
            default => [],
        };
    }
}

if (!function_exists('site_prompt')) {
    /**
     * The full development prompt for a site type.
     * $o: title, slug, description, pages (array of page names), php (bool), langs (array), extra (owner notes)
     */
    function site_prompt(array $cat, array $o = []): string {
        $slug = trim((string)($o['slug'] ?? '')) !== '' ? (string)$o['slug'] : '<slug>';
        $title = trim((string)($o['title'] ?? '')) !== '' ? (string)$o['title'] : 'اسم الموقع';
        $php = array_key_exists('php', $o) ? (bool)$o['php'] : ((int)($cat['php'] ?? 0) === 1);
        $langs = $o['langs'] ?? ['ar', 'en'];
        $owner = function_exists('site_profile') ? site_profile() : ['name' => setting_l('name'), 'title' => setting_l('title'), 'url' => site_origin(), 'github' => gh_user() !== '' ? 'https://github.com/' . gh_user() : ''];
        $L = [];
        $L[] = 'أنت مطوّر واجهات ومواقع خبير. ابنِ موقعاً كاملاً جاهزاً للنشر باسم «' . $title . '» — فئة الموقع: ' . (string)($cat['title_ar'] ?? '') . '.';
        $L[] = '';
        $L[] = '■ بيانات الموقع:';
        $L[] = '• الاسم: ' . $title;
        $L[] = '• الرابط بعد النشر: ' . site_origin() . '/s/' . $slug . '/';
        $L[] = '• الفئة: ' . (string)($cat['title_ar'] ?? '') . ' (' . (string)$cat['slug'] . ') — من يراه: ' . site_audience_label((string)($cat['audience'] ?? 'public')) . ' · الدخول: ' . ['no' => 'بلا حساب', 'optional' => 'اختياري', 'required' => 'إلزامي'][(string)($cat['login'] ?? 'no')] . ' · PHP: ' . ($php ? 'مسموح' : 'غير مسموح');
        if (trim((string)($o['description'] ?? '')) !== '') $L[] = '• الوصف: ' . trim((string)$o['description']);
        if (!empty($o['pages'])) $L[] = '• الصفحات المطلوبة: ' . implode(' · ', array_map('strval', (array)$o['pages']));
        $L[] = '• اللغات: ' . implode(' + ', array_map(static fn($l) => ['ar' => 'العربية', 'en' => 'الإنجليزية'][$l] ?? (string)$l, $langs)) . ' (مبدّل لغة داخل القائمة الجانبية، مع lang و dir صحيحين، والنص الإنجليزي مقابل العربي لا ترجمة آلية ركيكة).';
        $L[] = '• المالك (للـ SEO والفوتر): ' . $owner['name'] . ($owner['title'] !== '' ? ' — ' . $owner['title'] : '') . ' · ' . $owner['url'] . ($owner['github'] !== '' ? ' · ' . $owner['github'] : '');
        $L[] = '';
        $L[] = '■ القواعد الموحّدة (إلزامية):';
        foreach (site_prompt_rules() as $i => $r) $L[] = ($i + 1) . ') ' . $r;
        $L[] = '';
        $L = array_merge($L, site_prompt_layout($php));
        $L[] = '';
        $L = array_merge($L, site_prompt_account($php));
        $L[] = '';
        $L[] = '■ SEO (إلزامي):';
        $L[] = '• لكل صفحة: عنوان فريد، وصف 120–160 حرفاً، عنوان URL قانوني (canonical)، ووسوم Open Graph.';
        $L[] = '• بيانات منظّمة JSON-LD: Person باسم المالك ورابطه، و WebSite باسم الموقع.';
        if ($php) $L[] = '• site_seo([…]) يولّد هذا كله تلقائياً — استخدمه.';
        $L[] = '';
        $L[] = '■ عقد الفئة:';
        $L[] = '• ' . (string)($cat['prompt_extra'] ?? '');
        foreach (site_prompt_category_rules((string)($cat['slug'] ?? '')) as $r) $L[] = $r;
        $L[] = '';
        if ($php) { $L = array_merge($L, site_prompt_kit()); $L[] = ''; $L = array_merge($L, site_prompt_map_spec($slug)); $L[] = ''; }
        else {
            $L[] = '■ مواقع ثابتة (HTML/CSS/JS فقط):';
            $L[] = '• لا PHP ولا قاعدة بيانات ولا نماذج حفظ على الخادم.';
            $L[] = '• أي تخزين في المتصفح (localStorage / IndexedDB) داخل try/catch.';
            $L[] = '';
        }
        $L = array_merge($L, site_prompt_delivery($slug, $php));
        if (trim((string)($o['extra'] ?? '')) !== '') { $L[] = ''; $L[] = '■ ملاحظات المالك:'; $L[] = trim((string)$o['extra']); }
        $L[] = '';
        $L[] = '■ قائمة تحقق نهائية قبل التسليم:';
        $L[] = '☐ القائمة الجانبية تعمل على الهاتف والحاسوب، ولا توجد قائمة علوية.';
        $L[] = '☐ كل صفحة لها عنوان ووصف و canonical، والموقع بالعربية والإنجليزية.';
        $L[] = '☐ الفوتر <footer data-yd-footer> والشعار data-yd-logo في كل صفحة، ولا يوجد زر عودة ثابت.';
        $L[] = '☐ لا روابط CDN ولا خطوط خارجية، وكل الأصول داخل الموقع.';
        $L[] = '☐ الصفحات المحمية تستدعي ' . ($php ? 'site_require_member()' : 'لا توجد صفحات محمية') . '، والمحتوى الخاص لا يظهر للزائر.';
        $L[] = '☐ ' . ($php ? 'SITE_MAP.json و site.json موجودان، والبصمات صحيحة، والاستعلامات كلها بمعاملات.' : 'site.json موجود، والموقع يعمل بلا JavaScript خارجي.');
        $L[] = '☐ ' . (count((array)($o['pages'] ?? [])) > 1 || $php ? 'التسليم ملف مضغوط واحد.' : 'التسليم ملف واحد.');
        return implode("\n", $L);
    }
}

if (!function_exists('prompt_html_file')) {
    /**
     * Standalone interactive HTML file for a prompt: copy, download (.txt / .html), print, optional fill-in fields
     * ({{name}} placeholders replaced live) and an optional attachable example image.
     * $o: lang, subtitle, filename, fields => [['name'=>..,'label'=>..,'ph'=>..]], image => bool, self_url
     */
    function prompt_html_file(string $title, string $text, array $o = []): string {
        $lang = in_array((string)($o['lang'] ?? 'ar'), ['ar', 'en'], true) ? (string)$o['lang'] : 'ar';
        $ar = $lang === 'ar';
        $dir = $ar ? 'rtl' : 'ltr';
        $fn = (string)($o['filename'] ?? 'prompt');
        $fields = array_values(array_filter((array)($o['fields'] ?? []), static fn($f) => is_array($f) && trim((string)($f['name'] ?? '')) !== ''));
        $withImage = !empty($o['image']);
        $t = $ar
            ? ['copy' => '📋 نسخ البرومت', 'copied' => '✓ تم النسخ', 'txt' => '⬇ تنزيل نص (.txt)', 'html' => '⬇ تنزيل ملف HTML', 'print' => '🖨 طباعة', 'fields' => 'املأ الحقول (تنعكس فوراً داخل البرومت)', 'image' => '🖼 أرفق صورة مثال (اختياري)', 'image_hint' => 'الصورة تُعرض للمعاينة فقط؛ أرفقها مع البرومت في محادثتك.', 'theme' => 'تبديل الوضع الفاتح/الداكن']
            : ['copy' => '📋 Copy prompt', 'copied' => '✓ Copied', 'txt' => '⬇ Download text (.txt)', 'html' => '⬇ Download HTML file', 'print' => '🖨 Print', 'fields' => 'Fill in the fields (they update the prompt live)', 'image' => '🖼 Attach an example image (optional)', 'image_hint' => 'The image is previewed only; attach it with the prompt in your chat.', 'theme' => 'Toggle light/dark mode'];
        $imgLine = $ar ? "\n\nالصورة المرفقة: {name} — أرفقها مع البرومت." : "\n\nAttached image: {name} — attach it with the prompt.";
        $cfg = json_encode(['fields' => array_map(static fn($f) => (string)$f['name'], $fields), 'fn' => $fn, 'imgLine' => $imgLine, 'copied' => $t['copied']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        $fieldsHtml = '';
        foreach ($fields as $i => $f) {
            $ph = (string)($f['ph'] ?? '');
            $fieldsHtml .= '<label><span>' . e((string)($f['label'] ?? $f['name'])) . '</span>'
                . (mb_strlen($ph) > 40 ? '<textarea data-f="' . $i . '" rows="3" placeholder="' . e($ph) . '"></textarea>' : '<input data-f="' . $i . '" placeholder="' . e($ph) . '">')
                . '</label>';
        }
        $self = trim((string)($o['self_url'] ?? ''));
        $css = <<<'CSS'
:root{--bg:#0b1220;--panel:#111b2e;--line:#22314b;--text:#e6eefb;--muted:#93a4bf;--accent:#2dd4bf;--ink:#04202a}
html.light{--bg:#f4f7fb;--panel:#ffffff;--line:#d7e0ec;--text:#0b1628;--muted:#5b6b82;--accent:#0d9488;--ink:#ffffff}
*{box-sizing:border-box}
html,body{margin:0;max-width:100%;overflow-x:hidden}
body{font-family:system-ui,"Segoe UI",Tahoma,Arial,sans-serif;background:var(--bg);color:var(--text);line-height:1.85;padding:20px}
.wrap{max-width:900px;margin:0 auto}
h1{font-size:1.25rem;margin:0 0 4px}
p.sub{color:var(--muted);margin:0 0 16px;font-size:.9rem}
.bar{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px;position:sticky;top:0;background:var(--bg);padding:8px 0;z-index:5}
button,a.btn{font:700 .85rem/1 inherit;font-family:inherit;padding:11px 16px;border-radius:12px;border:1px solid var(--line);background:var(--panel);color:var(--text);cursor:pointer;text-decoration:none;min-height:44px;display:inline-flex;align-items:center;gap:6px}
button.primary{background:var(--accent);color:var(--ink);border-color:transparent}
button:focus-visible,a.btn:focus-visible,input:focus-visible,textarea:focus-visible,pre:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.fields{display:grid;gap:10px;margin:0 0 14px;padding:14px;border:1px solid var(--line);border-radius:14px;background:var(--panel)}
.fields h2{font-size:.95rem;margin:0 0 4px}
.fields label{display:grid;gap:4px;font-size:.85rem;color:var(--muted)}
input,textarea{font:inherit;font-family:inherit;width:100%;padding:10px 12px;border-radius:10px;border:1px solid var(--line);background:var(--bg);color:var(--text)}
pre{white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word;background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:16px;margin:0;font:500 .88rem/1.9 ui-monospace,Menlo,Consolas,monospace}
.thumb{display:none;max-width:220px;border-radius:12px;border:1px solid var(--line);margin-top:8px}
.hint{color:var(--muted);font-size:.8rem;margin:6px 0 0}
@media print{.bar,.fields,.hint{display:none}body{background:#fff;color:#000}pre{background:#fff;color:#000;border-color:#999}}
CSS;
        $js = <<<'JS'
(function () {
  var C = __CFG__, out = document.getElementById('out'), base = out.textContent, imgName = '';
  function cur() {
    var t = base;
    C.fields.forEach(function (n, i) {
      var el = document.querySelector('[data-f="' + i + '"]');
      if (el && el.value.trim() !== '') t = t.split('{{' + n + '}}').join(el.value.trim());
    });
    if (imgName !== '') t += C.imgLine.replace('{name}', imgName);
    return t;
  }
  function render() { out.textContent = cur(); }
  Array.prototype.forEach.call(document.querySelectorAll('[data-f]'), function (el) { el.addEventListener('input', render); });
  function copy(txt, btn) {
    var done = function () { var o = btn.textContent; btn.textContent = C.copied; setTimeout(function () { btn.textContent = o; }, 1500); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(txt).then(done); return; }
    var a = document.createElement('textarea'); a.value = txt; document.body.appendChild(a); a.select();
    try { document.execCommand('copy'); done(); } catch (e) {}
    a.remove();
  }
  function dl(name, data, type) {
    var b = new Blob([data], { type: type }), u = URL.createObjectURL(b), a = document.createElement('a');
    a.href = u; a.download = name; document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(u); }, 2000);
  }
  document.getElementById('copy').addEventListener('click', function () { copy(cur(), this); });
  document.getElementById('dlTxt').addEventListener('click', function () { dl(C.fn + '.txt', cur(), 'text/plain;charset=utf-8'); });
  var dh = document.getElementById('dlHtml');
  if (dh) dh.addEventListener('click', function () { dl(C.fn + '.html', '<!doctype html>\n' + document.documentElement.outerHTML, 'text/html;charset=utf-8'); });
  document.getElementById('prt').addEventListener('click', function () { window.print(); });
  document.getElementById('thm').addEventListener('click', function () { document.documentElement.classList.toggle('light'); });
  var im = document.getElementById('img');
  if (im) im.addEventListener('change', function () {
    var f = this.files && this.files[0], th = document.getElementById('thumb');
    if (!f) { imgName = ''; th.style.display = 'none'; render(); return; }
    imgName = f.name; th.src = URL.createObjectURL(f); th.style.display = 'block'; render();
  });
})();
JS;
        $js = str_replace('__CFG__', $cfg, $js);
        $html = '<!doctype html>' . "\n" . '<html lang="' . $lang . '" dir="' . $dir . '">' . "\n<head>\n"
            . '<meta charset="utf-8">' . "\n" . '<meta name="viewport" content="width=device-width,initial-scale=1">' . "\n"
            . '<title>' . e($title) . '</title>' . "\n" . '<meta name="robots" content="noindex">' . "\n"
            . '<style>' . "\n" . $css . "\n" . '</style>' . "\n</head>\n<body>\n" . '<div class="wrap">' . "\n"
            . '<h1>' . e($title) . '</h1>' . "\n"
            . (trim((string)($o['subtitle'] ?? '')) !== '' ? '<p class="sub">' . e((string)$o['subtitle']) . '</p>' . "\n" : '')
            . '<div class="bar"><button class="primary" id="copy">' . $t['copy'] . '</button><button id="dlTxt">' . $t['txt'] . '</button>'
            . ($self !== '' ? '<a class="btn" id="dlHtml" href="' . e($self) . '" download="' . e($fn . '.html') . '">' . $t['html'] . '</a>' : '<button id="dlHtml">' . $t['html'] . '</button>')
            . '<button id="prt">' . $t['print'] . '</button><button id="thm" aria-label="' . e($t['theme']) . '">◐</button></div>' . "\n";
        if ($fieldsHtml !== '' || $withImage) {
            $html .= '<div class="fields">' . ($fieldsHtml !== '' ? '<h2>' . $t['fields'] . '</h2>' . $fieldsHtml : '');
            if ($withImage) $html .= '<label><span>' . $t['image'] . '</span><input type="file" id="img" accept="image/*"></label><img class="thumb" id="thumb" alt=""><p class="hint">' . $t['image_hint'] . '</p>';
            $html .= '</div>' . "\n";
        }
        return $html . '<pre id="out" tabindex="0">' . e($text) . '</pre>' . "\n</div>\n" . '<script>' . "\n" . $js . "\n" . '</script>' . "\n</body>\n</html>\n";
    }
}
