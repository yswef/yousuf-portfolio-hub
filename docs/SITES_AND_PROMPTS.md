# المواقع المنشورة والبرومتات والأدوات (v2.7.0)

مرجع مختصر لما بُني في v2.6.0 (المواقع والبرومتات والأدوات) وفي v2.7.0 (حسابات الأعضاء الموحّدة والكورسات).
القرارات التصميمية المعتمدة من المالك (2026-12-04) محفوظة هنا، فلا حاجة لصفحة الاقتراح المؤقتة.

---

## 1. المواقع المنشورة (`/s/<slug>/...`)

### الرفع
- من **لوحة التحكم ← المواقع المنشورة**: ارفع ملف `.zip` أو صفحة `.html` (أو `.php` لحساب المالك).
- يُكتشف تلقائياً: النوع (`site` لملف مضغوط، `page` لملف مفرد)، الصفحات، الصفحة الرئيسية، وبيانات `site.json`.
- `site.json` اختياري: `title`, `category`, `description`, `icon`, `colors`, `languages`, `pages` (ترتيب وعناوين).
- كل رفع جديد يؤرشف النسخة السابقة في `data/sites/.versions/<slug>/<ts>` (آخر 3 نسخ) — لا يُحذف شيء، والاسترجاع من صفحة الموقع.
- حدود الرفع: 3000 ملف، 150MB بعد فك الضغط، 20MB للملف المفرد. الامتدادات المسموحة في `SITE_EXT` (و`SITE_EXT_PHP` للمالك).

### الفئات الـ14 (`site_categories`)
| slug | الجمهور | حساب | PHP |
|---|---|---|---|
| `app-plan` | أدمن | لا | نعم |
| `educational` | عام | مطلوب | نعم |
| `docs` | عام | اختياري | نعم |
| `landing` | عام | اختياري | نعم |
| `web-tools` | مسجّلون | مطلوب | نعم |
| `app-downloads` | مسجّلون | مطلوب | نعم |
| `prompt-builder` | مسجّلون | مطلوب | نعم |
| `portfolio` | عام | اختياري | نعم |
| `blog` | عام | اختياري | نعم |
| `forms` | عام | اختياري | نعم |
| `faq` | عام | لا | لا |
| `legal` | عام | لا | لا |
| `status` | عام | لا | لا |
| `team-tools` | أدمن | لا | نعم |

الفئات قابلة للتعديل والإضافة من تبويب «فئات المواقع» (الفئات الأساسية لا تُحذف).

### الصلاحيات
- `site_access($site, $page)` → `public` | `members` | `admin`:
  1. فئة جمهورها `admin` ← `admin` دائماً.
  2. موقع `is_public = 0` ← `admin`.
  3. صلاحية الصفحة (`site_pages.access`) إن وُجدت، وإلا `locked` ← `admin`.
  4. وإلا جمهور الفئة.
- `site_can_view($access, $admin, $member)`: `public` للجميع · `members` للأعضاء المفعّلين (v2.7.0) وللأدمن · `admin` للأدمن فقط.
- الصفحات المحمية (v2.7.0): صفحات «للمسجّلين» تحوّل الزائر إلى `/<lang>/login?next=…` ثم تعيده إلى الصفحة، والعضو الذي لم يُفعّل حسابه يرى شاشة 403 برابط إدخال الرمز؛ صفحات الأدمن شاشة قفل 403 برابط تسجيل الدخول. كل ذلك مع `X-Robots-Tag: noindex`.

### التقديم والهوية
- كل صفحة HTML تُقدَّم مع: تصحيح روابط الشعار (`data-yd-logo`)، فوتر موحّد (`<footer data-yd-footer>` يُستبدل، والصفحة بلا فوتر يُضاف لها، والصفحة ذات فوتر خاص تُترك)، وزر «العودة للوحة التحكم» **لجلسات اللوحة فقط**.
- `<meta name="yd-chrome" content="off">` يعطّل الفوتر والشعار؛ `<meta name="yd-fab" content="off">` يعطّل الزر.
- صفحة لها زرها الخاص (`#yd-home-fab`): يُصحَّح رابط الرئيسية إلى جذر الموقع ورابط اللوحة إلى `admin/`، ويُحذف للزائر غير المسجّل.
- المسارات ذات مقطع يبدأ بـ `_` (`_kit/`, `_partials/`) ليست صفحات ولا تُقدَّم أبداً.
- CSP: المواقع العامة الساكنة في `sandbox` (أصل معزول)؛ الباقي `default-src 'self'` مع `unsafe-inline` للأنماط والسكربتات.
- الذاكرة المؤقتة: الصفحات العامة `max-age=300, stale-while-revalidate=86400`، الأصول `max-age=604800`، والخاص/الأدمن `private, no-store`.
- خريطة الموقع: `/s/<slug>/sitemap.html` و`/s/<slug>/sitemap.xml` (الصفحات العامة فقط).

### حقيبة مواقع PHP (`core/site_kit.php`)
```php
require_once __DIR__ . '/_kit/site.php';        // يكتبه النظام ويحدّثه
site_ensure_table('lessons', 'title VARCHAR(190) NOT NULL, body TEXT NULL, sort INT DEFAULT 0');
$rows = site_rows('SELECT * FROM {lessons} ORDER BY sort');   // {name} → site_<slug>_<name>
site_ins('lessons', ['title' => 'درس', 'sort' => 1]);
site_set_setting('welcome_text', 'أهلاً');  site_setting('welcome_text');
site_seo(['title' => 'الرئيسية', 'path' => 'index.php']);     // title/description/canonical/OG/JSON-LD
site_logo('اسم الموقع');  site_footer();  site_pages();  site_fab();
$u = site_member();                       // ['id','email','name','status','since'] أو null — الدخول الموحّد v2.7.0
site_require_member();                     // يحوّل الزائر إلى صفحة الدخول ثم يعيده
site_member_login_url();  site_member_register_url();  site_member_account_url();
site_sync_get('progress');  site_sync_set('progress', $value);      // مزامنة بين الأجهزة (حتى 200 ك.ب)
// الكورسات (v2.7.0) — جداولها تُنشأ تلقائياً ولا تُعرَّف في SITE_MAP.json
site_courses(true);  site_course($slug);  site_course_lessons($id);  site_course_enroll($id);  site_course_attend($id);
site_course_progress($id);  site_course_lesson_open($lesson);  site_course_tests($id);
site_test_questions($id);  site_test_submit($id, $answers);  site_test_best($id);  site_test_unlocked($test);
site_upload($_FILES['file'], true);  site_upload_url($name);
```
- الجداول: `site_<slug مع - → _>_<name>`؛ الرابط المختصر الأطول من 28 حرفاً يُختصر (أول 20 حرفاً + 6 خانات hash).
- `SITE_MAP.json`: `schema`, `site`, `files[{path, sha256, order}]`, `tables[{name, columns}]`, `settings`, `verify` — تُنشأ الجداول والإعدادات عند الرفع وعند أول طلب، وتُفحص البصمات في «إعادة الفحص».
- الدخول الموحّد (v2.7.0): `site_member()` يعيد الحساب الحالي أو `null`، و`site_require_member()` يحمي الصفحة، و`site_sync_*` تحفظ بيانات الحساب بين الأجهزة.
- جداول الكورسات `site_<slug>_courses · lessons · enrollments · attendance · tests · questions · attempts` تنشئها الحقيبة نفسها (`site_courses_ensure()`) عند أول استخدام.
- الرفع إلى `assets/uploads/sites/<slug>/` (صور 5MB، ملفات 20MB، الصور تُعاد كتابتها JPEG)، وتُقدَّم عبر `/s/<slug>/uploads/<name>` بلا تنفيذ.

---

## 2. نظام البرومتات

### برومتات جاهزة (`ready_prompts`)
17 برومت في 8 مجموعات: نقد الكود، نقد التطبيقات، مساعد الأفكار، المساعد القانوني، صور (شخصيات، بروفايل، تحسين، مناسبات إسلامية، الجمعة، الأعياد، أيام الأسبوع، صديقان)، تغذية ولياقة، شاعر وخبير علاقات، أستاذ (متطلبات ومسار)، تنظيف مستودعات GitHub، خبير أمن سيبراني.
- كل برومت: `slug, title, category, icon, summary, image, fields_json, body, hidden, sort`.
- صيغة الحقول في اللوحة: سطر لكل حقل `name|label|placeholder`، وفي النص `{{name}}`.
- العرض: `/ready-prompts` للقائمة، و`/ready-prompts/<slug>` ملف HTML تفاعلي مستقل (CSP خاص به)، و`?download=1` لتنزيله.

### منشئ البرومتات للزوار (`/prompts`)
- الفئات: 4 افتراضية (برمجة، تعديل صور، فيديو، تعليمي) + ما يضيفه المالك.
- المعالج: الفئة، المطلوب، اسم الفكرة + مولّد أسماء، وصف، مميزات مرقّمة قابلة للتوسيع، عام/خاص.
- كل برومت يُنشأ فوراً ويُحفظ في `prompt_requests` بحالة `pending`؛ **العام لا يُنشر إلا بعد اعتماد المالك**.
- الحماية: CSRF، honeypot، حدّ 10 طلبات/ساعة لكل IP.
- الملف المنشور: `/prompts?file=<id>` (و`&download=1`).

### مولّد برومت المواقع
`site_prompt($cat, $o)` = 8 قواعد موحّدة + تخطيط موحّد (قائمة جانبية، فوتر، شعار، زر عائم، خريطة) + الحساب والمزامنة والذاكرة المؤقتة + SEO + عقد الفئة + عقد حقيبة PHP + مواصفات `SITE_MAP.json` + قواعد التسليم + قائمة تحقق.
`prompt_html_file($title, $text, $o)` ملف HTML مستقل: نسخ، تنزيل `.txt`/`.html`، طباعة، فاتح/داكن، حقول حيّة، صورة مثال اختيارية.

---

## 3. الأدوات والملاحظات
- **أدوات الويب** (`/tools` + وحدة `tools`): `slug, title_i18n, desc_i18n, url, icon, is_paid, price, hidden, sort_order`. الصفحة تبدأ فارغة.
- **الملاحظات** (وحدة `notes` + `admin/notes.php`): `app_notes(app_id, title, body, images, pinned, created, updated)`؛ الصور تُضغط في المتصفح (1280px / JPEG 0.7) ويُعاد ترميزها في الخادم (1280 / جودة 70). واجهة JSON: `admin/notes.php?api=list|save|delete` مع CSRF.

---

## 4. حسابات الأعضاء الموحّدة (v2.7.0)
- صفحات عامة: `/<lang>/register` (تسجيل) · `/<lang>/verify` (رمز التفعيل) · `/<lang>/login` · `/<lang>/account` (الملف، كلمة المرور، تسجيل الخروج). كل رابط يقبل `?next=` لمسار داخلي فقط.
- الجداول: `members` (البريد، كلمة المرور المشفّرة، الاسم، `status: pending|active|disabled`، `verified`، رمز التحقق كـ SHA-256 بمهلة 30 دقيقة، `sync_data`، التواريخ) و`member_sessions` (توكن الجلسة كـ SHA-256، IP كـ hash، الانتهاء، الإلغاء).
- الجلسة: كوكي `ysid_m` (HttpOnly · SameSite=Lax · 30 يوماً) منفصل عن كوكي الأدمن `ysid_admin` وعن جلسات المواقع `ysid_site_<slug>`.
- رمز التفعيل: 6 أرقام يُعرض على الشاشة مباشرة بعد التسجيل لأن الاستضافة بلا SMTP؛ يُعرض مرة واحدة، وزر «رمز جديد» يعيد توليده.
- الحدود: تسجيل 8/ساعة لكل IP · تحقق 8/15 دقيقة · إعادة إرسال الرمز 5/30 دقيقة · دخول 12/15 دقيقة.
- لوحة التحكم: وحدة «الأعضاء» (إنشاء، تعديل، كلمة مرور، تفعيل يدوي، إيقاف، حذف للمالك) + إعدادات: فتح/إغلاق التسجيل، تفعيل الرمز، فرق التوقيت ليوم الكورس (اليمن = 3).
- صفحات المواقع «للمسجّلين» تعمل فعلياً: الزائر يُحوَّل إلى الدخول ثم يعود إلى الصفحة نفسها.

---

## 5. الكورسات داخل المواقع المنشورة (v2.7.0)
- كل موقع PHP يعرض كورساته بدوال الحقيبة (`site_courses()` …)؛ الجداول `site_<slug>_courses · lessons · enrollments · attendance · tests · questions · attempts` تُنشأ تلقائياً.
- التسجيل: الكورس المجاني `active` فوراً، والمدفوع `pending` حتى يفعّله المالك (لا دفع إلكتروني).
- الحضور اليومي: زر «تسجيل حضور اليوم» مرة واحدة في اليوم (يوم الكورس = UTC + `course_tz_offset`). السلسلة تزيد مع كل يوم متتالٍ، والانقطاع يعيدها إلى 1 دون إغلاق ما فُتح.
- فتح الدروس: لكل درس رقم `day`؛ يُفتح ما كان `day ≤ max(1, best_streak)`.
- الاختبارات: مستوى 1–9، درجة نجاح افتراضية 70%، محاولات غير محدودة وأفضل نتيجة محفوظة؛ المستوى N يُفتح بعد اجتياز المستوى N−1.
- الإدارة: **لوحة التحكم ← المواقع ← 🎓 الكورسات**: الكورسات · الدروس · الاختبارات والأسئلة · المسجّلون (تفعيل طلبات المدفوع).
- القالب الجاهز: «⬇ تنزيل قالب موقع كورسات (ZIP)» ثم ارفعه كفئة «دروس تعليمية» مع تفعيل PHP — 4 صفحات + رأس/فوتر + تنسيق، و`SITE_MAP.json` بلا جداول.
- قواعد برومت فئة «دروس تعليمية» في `core/site_prompts.php` تلزم باستخدام دوال الحقيبة و`site_csrf_field()` وروابط الدخول الموحّد.

---

## 6. ما لم يُنفَّذ بعد
- خطوات DNS مرتّبة للنطاق `https://yousef.romoozbasmah.com` (المالك لا يستطيع تعديل DNS بنفسه) — تُسلَّم مع الإصدار.
- دفع إلكتروني للكورسات المدفوعة (التفعيل يدوي من اللوحة الآن).
- تحقق بالبريد الإلكتروني (لا SMTP على الاستضافة) — الرمز يُعرض على الشاشة الآن.
- **حُسم في بداية v2.7.0 (2026-12-04):** حُذفت الملفات الميتة من المستودع — `index.html` في الجذر، `data/sites/plan/`، `data/sites/ui-store-v5/`، `data/state.json`، `sites-proposal.html`، وملفات `.nomedia` (37 ملفاً). على السيرفر الحي تُحذف يدوياً من مدير الملفات لأن `data/` محمية من التحديث.
