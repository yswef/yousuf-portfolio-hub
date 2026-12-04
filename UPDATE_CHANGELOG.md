# سجل الملفات المتغيّرة لكل وسم (Changed-files log)

> إلزامي بحسب `AGENTS.md`. كل إصدار (tag) له قسم هنا يذكر **كل مسار** تغيّر ونوع العملية.
> المصدر الآلي الكامل (بصمة SHA-256 لكل ملف) موجود في `data/update/manifests/<id>.json|.md`.

## v2.7.0 — 2026-12-04 — حذف الملفات الميتة، ثم حسابات الأعضاء الموحّدة والكورسات

- الملفات: 88 (إضافة 18 · استبدال 23 · حذف 47)
- المسارات:
  - `core/members.php`                            add  — حسابات الأعضاء الموحّدة: جدولا `members` و`member_sessions`، تسجيل وتحقق برمز يُعرض على الشاشة (لا SMTP) ودخول وخروج، كوكي `ysid_m`، مزامنة بيانات بين الأجهزة (200 ك.ب)، حدود محاولات، وأدوات الإدارة
  - `core/site_courses.php`                       add  — حقيبة الكورسات: جداول `site_<slug>_courses · lessons · enrollments · attendance · tests · questions · attempts` تُنشأ تلقائياً، التسجيل (مجاني `active` · مدفوع `pending`)، الحضور اليومي والسلسلة، فتح الدروس يوماً بيوم، اختبارات بمستويات، ودوال إدارة كاملة
  - `app/pages/register.php · verify.php · login.php · account.php` add  — صفحات الحساب العامة: تسجيل، رمز التفعيل، دخول، حسابي (الملف وكلمة المرور والخروج)
  - `admin/modules/members/module.php`            add  — وحدة «الأعضاء»: إنشاء وتعديل وكلمة مرور وتفعيل يدوي وإيقاف وحذف (للمالك) + إعدادات التسجيل والرمز وفرق التوقيت
  - `admin/modules/sites/courses.php`             add  — واجهات إدارة الكورسات: الكورسات · الدروس · الاختبارات والأسئلة · المسجّلون + بناء ملف قالب الكورسات المضغوط
  - `admin/modules/sites/course_template/ (10 ملفات)` add  — قالب موقع كورسات جاهز للرفع: `index.php` · `course.php` · `lesson.php` · `test.php` · `_partials/` · `assets/style.css` · `site.json` · `README.txt` · `SITE_MAP.json`
  - `core/bootstrap.php`                          replace  — تحميل `core/members.php`
  - `core/migrate.php`                            replace  — نواة v5: `members_schema()` — تُنفَّذ تلقائياً عند أول طلب (idempotent)
  - `core/site_kit.php`                           replace  — الدخول الموحّد: `site_member()` · `site_require_member()` · `site_sync_get/set()` · روابط الدخول والحساب؛ تحميل `site_courses.php`؛ علامة الحقيبة v2.7.0
  - `core/sites.php`                              replace  — صفحات «للمسجّلين» تعمل فعلياً: `site_can_view()` و`site_visible_pages()` و`site_lock_page()` و`site_serve()` واعية بحالة العضو (تحويل للدخول ثم العودة)
  - `core/site_prompts.php`                       replace  — عقد الحساب وقائمة دوال الكورسات وقواعد فئة «دروس تعليمية» (دوال الحقيبة، CSRF، التفعيل اليدوي للمدفوع)
  - `core/team.php`                               replace  — وحدة `members` ضمن وحدات المدير، و`member_delete` للمالك فقط
  - `index.php`                                   replace  — مسارات `login` · `register` · `verify` · `account`
  - `app/layout.php`                              replace  — رابط «دخول» أو «حسابي» في القائمة حسب حالة العضو
  - `app/pages/library.php`                       replace  — شارات القفل للمواقع حسب حالة الزائر (عضو مفعّل / غير مسجّل)
  - `assets/css/style.css`                        replace  — تنسيق `.nav-auth` و`.auth-card` و`.auth-code`
  - `admin/modules/guide/module.php`              replace  — قسم «15. حسابات الأعضاء والكورسات» وتصحيح ملاحظة صفحات المسجّلين
  - `admin/index.php`                             replace  — `require_once` لملفات نواة اللوحة (منع إعادة تعريف الدوال)
  - `admin/modules/sites/module.php`              replace  — تبويب 🎓 الكورسات، 9 إجراءات إدارة، وتنزيل قالب موقع الكورسات (`dl=course_template`)
  - `lang/ar.json · en.json · es.json · fr.json · ja.json` replace  — 53 مفتاحاً جديداً في كل لغة (197 → 250): صفحات الحساب ورسائل الأخطاء والحالات
  - `status.php`                                  replace  — فحص وجود `core/members.php` و`core/site_courses.php`
  - `README.md · admin/MODULES.md · docs/SITES_AND_PROMPTS.md` replace  — توثيق حسابات الأعضاء وحقيبة الكورسات وقالب الموقع
  - `UPDATE_CHANGELOG.md`                         replace  — قسم v2.7.0

  - `data/sites/plan/feedback-zip.js`             delete   — موقع منشور مهجور (خطة) لا يشير إليه كود ولا رابط
  - `data/sites/plan/feedback.html`               delete   — موقع منشور مهجور (خطة) لا يشير إليه كود ولا رابط
  - `data/sites/plan/index.html`                  delete   — موقع منشور مهجور (خطة) لا يشير إليه كود ولا رابط
  - `data/sites/plan/plan.css`                    delete   — موقع منشور مهجور (خطة) لا يشير إليه كود ولا رابط
  - `data/sites/plan/plan.html`                   delete   — موقع منشور مهجور (خطة) لا يشير إليه كود ولا رابط
  - `data/sites/plan/plan.js`                     delete   — موقع منشور مهجور (خطة) لا يشير إليه كود ولا رابط
  - `data/sites/ui-store-v5/index.html`           delete   — موقع منشور مهجور (273 ك.ب) لا يشير إليه كود ولا رابط
  - `data/state.json`                             delete   — حالة تطبيق قديم (`fav/cart/apps/tags`) لا يقرأها أي كود
  - `index.html`                                  delete   — صفحة مستقلة لمكتبة عناصر واجهات كانت محجوبة بـ `DirectoryIndex index.php` وتستدعي `api.php` غير موجود
  - `sites-proposal.html`                         delete   — صفحة أسئلة v2.6.0 بعد الإجابة عنها وتنفيذها
  - `.nomedia` (37 ملفاً)                     delete   — علامات ماسح الوسائط في أندرويد: `.nomedia`، `admin/.nomedia`، `admin/assets/.nomedia`، `admin/core/.nomedia`، `admin/modules/.nomedia`، `admin/modules/_example/.nomedia`، `admin/modules/analytics/.nomedia`، `admin/modules/appkeys/.nomedia`، `admin/modules/apps/.nomedia`، `admin/modules/backup/.nomedia`، `admin/modules/boards/.nomedia`، `admin/modules/content/.nomedia`، `admin/modules/cvgen/.nomedia`، `admin/modules/guide/.nomedia`، `admin/modules/health/.nomedia`، `admin/modules/messages/.nomedia`، `admin/modules/pages/.nomedia`، `admin/modules/posts/.nomedia`، `admin/modules/projects/.nomedia`، `admin/modules/requirements/.nomedia`، `admin/modules/security/.nomedia`، `admin/modules/settings/.nomedia`، `admin/modules/sites/.nomedia`، `admin/modules/team/.nomedia`، `admin/modules/updater/.nomedia`، `app/.nomedia`، `app/pages/.nomedia`، `assets/.nomedia`، `assets/css/.nomedia`، `assets/fonts/.nomedia`، `assets/img/.nomedia`، `assets/js/.nomedia`، `assets/uploads/.nomedia`، `core/.nomedia`، `data/.nomedia`، `docs/.nomedia`، `lang/.nomedia`
- ملاحظات:
  - قاعدة البيانات: هجرة نواة v5 تضيف `members` و`member_sessions` عند أول طلب — لا حذف ولا تعديل لأي بيانات قائمة. جداول الكورسات تُنشأ داخل كل موقع عند أول استخدام.
  - لا تغيير على `data/` ولا على المسارات المحمية من التحديث؛ التحديث يستبدل الملفات واحداً واحداً.
  - بعد التحديث: افتح «الأعضاء» مرة واحدة، وراجع إعدادات التسجيل (مفتوح/مغلق، رمز التفعيل، فرق التوقيت).
  - على السيرفر الحي يُحذف يدوياً من مدير الملفات (لأن `data/` محمية من التحديث): `data/sites/plan/` و`data/sites/ui-store-v5/` و`data/state.json`، ويُحذف الموقعان من وحدة المواقع.
## v2.6.0 — 2026-12-04 — رفع المواقع والصفحات والتوثيقات، حقيبة مواقع PHP، نظام البرومتات، الأدوات، الملاحظات

- الملفات: 35 (إضافة 15 · استبدال 20 · حذف 0)
- المسارات:
  - `core/sites.php`                            replace  — محرك المواقع v2.6.0: 14 فئة، رفع zip/html/php مع أرشفة النسخ السابقة (آخر 3) والاسترجاع، فحص الصفحات ومزامنتها، صلاحية لكل صفحة، فوتر وشعار وزر عودة موحّدة، صفحات 404/قفل/خطأ، خريطة موقع، تقديم PHP، دوال الرفع المشتركة `sites_store_upload()`
  - `core/site_kit.php`                         add  — حقيبة مواقع PHP: `_kit/site.php`، جداول `site_<slug>_<name>`، استعلامات مُحضّرة بـ `{name}`، إعدادات، `SITE_MAP.json` (إنشاء + تحقق)، CSRF، صفحات وSEO وفوتر وشعار، رفع ملفات، وعقد الحساب والمزامنة (v2.7.0)
  - `core/site_prompts.php`                     add  — برومت تطوير المواقع حسب الفئة (قواعد موحّدة + تخطيط + حساب ومزامنة + SEO + عقد الحقيبة + مواصفات الخريطة + قائمة تحقق) و`prompt_html_file()` ملف HTML تفاعلي
  - `core/prompt_library.php`                   add  — البرومتات الجاهزة (17 في 8 مجموعات) وفئات المنشئ و`prompts_ready_html()` و`prompt_builder_text()`
  - `core/bootstrap.php`                        replace  — تحميل `site_kit` و`site_prompts` و`prompt_library`
  - `core/mother_verify.php`                    replace  — فحوص الزر العائم والهوية الموحّدة v2.6.0 (حقن للوحة فقط، إخفاء اختياري، تصحيح روابط زر الصفحة، الفوتر الموحّد)
  - `core/team.php`                             replace  — وحدات `prompts` و`tools` و`notes` للأدوار + إجراءات حذف للمالك فقط (`rp_delete`, `req_delete`, `pc_delete`, `cat_delete`)
  - `core/upload.php`                           replace  — `handle_image_upload()` يقبل جودة JPEG (40–95)
  - `admin/modules/sites/module.php`            replace  — إعادة كتابة: رفع مع اكتشاف النوع، تعديل الموقع وصفحاته وصلاحياتها، إعادة فحص، استرجاع نسخة، حذف، إدارة الفئات، تنزيل البرومت والخريطة
  - `admin/modules/boards/module.php`           replace  — رفع توثيق التطبيق يستخدم المحرك المشترك ويضبط الفئة `docs` ووقت التحديث
  - `admin/modules/prompts/module.php`          add  — البرومتات الجاهزة + فئات المنشئ + مراجعة طلبات الأعضاء (اعتماد/رفض/حذف) + تنزيل HTML
  - `admin/modules/tools/module.php`            add  — وحدة CRUD لأدوات الويب (مجانية/مدفوعة، سعر، إخفاء، ترتيب)
  - `admin/modules/notes/module.php`            add  — ملاحظات لكل تطبيق داخل اللوحة مع صور مضغوطة (1280px / جودة 70) وحذف الصور غير المحتفظ بها
  - `admin/notes.php`                           add  — صفحة ملاحظات مستقلة بجلسة اللوحة وواجهة JSON `?api=list|save|delete` مع CSRF
  - `admin/assets/notes.css`                    add  — تنسيق صفحة الملاحظات
  - `admin/assets/notes.js`                     add  — منطق صفحة الملاحظات: قائمة، محرر، ترقيم، ضغط الصور في المتصفح، حفظ/حذف
  - `admin/modules/guide/module.php`            replace  — قسمان جديدان: «13. رفع المواقع والصفحات والتوثيقات» و«14. البرومتات والأدوات والملاحظات»
  - `app/layout.php`                            replace  — عناصر قائمة للأدوات ومنشئ البرومتات (تظهر عند وجود بيانات) + رابط البرومتات الجاهزة في الفوتر
  - `app/pages/library.php`                     replace  — إخفاء مواقع فئات الأدمن عن الزوار + شارة الفئة وقفل الوصول
  - `app/pages/sitemap.php`                     replace  — إضافة مسارات الأدوات والمنشئ والبرومتات الجاهزة وصفحات المواقع العامة
  - `app/pages/tools.php`                       add  — صفحة أدوات الويب العامة
  - `app/pages/prompts.php`                     add  — منشئ البرومتات للزوار: فئات، معالج، مولّد أسماء، مميزات مرقّمة، عام/خاص، عرض البرومتات المنشورة وتنزيلها
  - `app/pages/ready_prompts.php`               add  — قائمة البرومتات الجاهزة
  - `app/pages/ready_prompts_one.php`           add  — برومت جاهز واحد كملف HTML تفاعلي (مع `?download=1`)
  - `assets/js/prompts.js`                      add  — منطق المعالج: بطاقات الفئات، مولّد الأسماء، المميزات المرقّمة، النسخ والتنزيل
  - `index.php`                                 replace  — مسارات `tools` و`prompts` و`ready-prompts` و`ready-prompts/<slug>`
  - `lang/ar.json · lang/en.json · lang/es.json · lang/fr.json · lang/ja.json` replace  — 43 مفتاحاً جديداً في كل لغة (154 → 197): الأدوات، المنشئ، البرومتات الجاهزة، نصوص المعالج والأخطاء
  - `README.md`                                 replace  — مزايا v2.6.0 + رابط المرجع الجديد
  - `admin/MODULES.md`                          replace  — وحدات مرجعية + توقيع `handle_image_upload()` الجديد
  - `docs/SITES_AND_PROMPTS.md`                 add  — مرجع المواقع المنشورة وحقيبة PHP ونظام البرومتات وخارطة v2.7.0
  - `UPDATE_CHANGELOG.md`                       replace  — قسم v2.6.0

## v2.5.0 — 2026-12-02 — تزامن التوكن والصلاحيات، الكشف التلقائي، إضافة اللوحة من ملف مضغوط، تحديث الواجهات

- الملفات: 40 (إضافة 2 · استبدال 37 · حذف 1)
- المسارات:
  - `core/prompts.php`                      add      — برومتات جاهزة: نشر اللوحة كملف مضغوط بجانب المستودع (المطلوب فقط `MOTHER_PANEL_HANDOFF.md` + `MOTHER_PANEL_MAP.json`؛ الميتاداتا والخطة اختيارية) + مطابقة ترتيب اللوحة الأم وسهولة العرض (نص فقط، بلا أسرار)
  - `core/mother_schema.php`                replace  — جدول `app_pairings` + `mother_ensure_pairing_table()`؛ أعمدة `boards` الجديدة (`api_token_prev_hash`, `api_token_prev_expires`, `api_token_rotated_at`, `public_app_id`, `panel_plan`, `panel_files_json`, `panel_detected_at`)؛ `board_issue_api_token($id, $grace)` بمهلة؛ دوال الربط `board_pairing_create/consume/pending`
  - `core/migrate.php`                      replace  — نواة v4 + ضمان جدول الرموز في كل تشغيل (idempotent)
  - `core/app_api.php`                      replace  — `POST /api/v1/link` و`POST /api/v1/token/refresh` و`GET /api/v1/rights`؛ قبول التوكن السابق خلال المهلة مع `X-Token-Stale`؛ `control` يتطلب جلسة أدمن لكل العمليات عدا `overview`؛ `user_admin` لا يُنزل آخر أدمن؛ إغلاق التسجيل الذاتي؛ تنبيه/تقييد `telemetry`؛ تمويه بريد حامل الترخيص (يُعرض كاملاً لحامله المسجّل فقط، بلا حساسية لحالة الأحرف أو المسافات)؛ حدّ محاولات `licenses/verify|activate` (60 لكل 5 دقائق لكل IP)؛ CORS بقائمة سماح؛ `rights` في ردود الدخول/التسجيل/الجلسة
  - `core/handoff.php`                      replace  — `handoff_extract_from_zip()` يتعرّف كل أسماء ملفات التسليم والخريطة والموديل والخطة ويعيد قائمة الملفات ومصادرها
  - `core/sites.php`                        replace  — الزر العائم يُحقن افتراضياً في كل صفحة منشورة (إخفاء بـ `content="off"`)، و`site_fix_fab_links()` تصحّح روابط زر الصفحة الخاص إلى هذا الموقع
  - `core/mother_verify.php`                replace  — مجموعة فحص جديدة `token_sync` + فحص سلوك الزر العائم + الأعمدة الجديدة + `core/prompts.php` في البصمات
  - `core/team.php`                         replace  — حجب `rotate_token` و`pair_code` و`autodetect` عن المحلل والمصمم
  - `core/helpers.php`                      replace  — `curl_hard_opts()`: حصر البروتوكولات في http(s) والتحقق من TLS
  - `core/update.php`                       replace  — استخدام `curl_hard_opts()` في تنزيل الحزمة وطلبات البيانات الوصفية؛ زر «تراجع عن التحديث» صار نموذج POST بـ CSRF
  - `update_step.php`                       replace  — التراجع يتطلب POST + CSRF + جلسة حساب يملك صلاحية التحديث (التوكن المطبوع في صفحة الصيانة العامة لا يكفي)؛ إخفاء `errors`/`current` عن غير المسجّلين؛ فشل عدّاد الحماية لا يوقف التحديث
  - `core/autotranslate.php`                replace  — `curl_hard_opts()` + حدّ 3 تحويلات في طلبات محركات الترجمة الخارجية
  - `core/bootstrap.php`                    replace  — تحميل `core/prompts.php`
  - `admin/modules/boards/module.php`       replace  — `boards_autodetect()` و`boards_apply_model_json()` و`boards_verify_report()` و`boards_detect_summary()`؛ إجراءات `autodetect` و`pair_code` و`rotate_token`؛ كشف تلقائي عند الرفع؛ تحقق عميق؛ حفظ `registration_open`؛ ربط `public_app_id`؛ رموز الترخيص المولّدة صارت 64 بت عشوائية (كانت 32). **جولة المتابعة:** `create_board` يقبل ملف zip اختيارياً فينشئ اللوحة كاملة (الاسم/النوع/slug من الميتاداتا، حفظ الملف، كشف، تحقق، الحالة `ready`)؛ `boards_model_value()` و`boards_model_type()`؛ استخراج الأيقونة من الـ zip (PNG شفافة، `.ico` عبر أكبر PNG بداخله، JPEG/WebP؛ SVG يُتجاهل عمداً)؛ منطقة إضافة سريعة ونافذة «لوحة جديدة»؛ `boards_prompt()` كُتب من جديد على العقد الفعلي للـ API مع قائمة تحقق
  - `admin/modules/boards/lib.php`          replace  — واجهة رمز الربط، تدوير التوكن بمهلة، صلاحية التسجيل الذاتي، ملخص الكشف التلقائي، الصلاحيات الحية، ونقاط الـ API الجديدة
  - `admin/modules/sites/module.php`        replace  — زر نسخ برومت مطابقة الترتيب + تلميح الزر العائم
  - `admin/modules/projects/github.php`     replace  — مزامنة اللوحة المربوطة بـ `public_app_id` أولاً ثم الرابط ثم الاسم (مع حفظ الربط) + `curl_hard_opts()`
  - `admin/modules/updater/lib.php`         replace  — `curl_hard_opts()` في تنزيل الحزمة
  - `admin/modules/guide/module.php`        replace  — قسم «11. ربط التطبيقات وتزامن التوكن والصلاحيات»
  - `app/pages/dl.php`                      replace  — عدّاد التنزيلات للوحة المربوطة بـ `public_app_id` أولاً ثم الاسم
  - `status.php`                            replace  — التفاصيل (نسخة PHP، أسماء الملفات، مرحلة التحديث، آخر خطأ، `?deep=1`) للأدمن المسجّل فقط؛ الزائر يرى «يعمل/عطل مؤقت»
  - `.gitignore`                            delete   — حُذف بأمر المالك (لم تعد بيانات التشغيل مستثناة من المتابعة)
  - `data/boards/repo-migrator/panel.zip`   replace  — أُعيدت كتابة عميل اللوحة داخله (46 ملفاً، 197,531 بايت، بترتيب الخريطة): تخزين توكن آمن، عنوان قاعدة قابل للتعديل، ربط/دخول/خروج/تحكم، تحديث تلقائي للتوكن عند `token_stale`، 40 اختباراً ناجحاً
  - `admin/assets/admin.css`                replace  — هوية Aurora 2 للوحة: أسطح طبقية، أزرار وحقول أوضح، جداول وبطاقات أنعم، حالات تركيز ظاهرة (كل الأصناف القديمة باقية)
  - `admin/assets/admin.js`                 replace  — القائمة الجانبية على الهاتف تُغلق بـ Escape أو النقر خارجها + `aria-expanded`
  - `admin/core/ui.php`                     replace  — رابط «تخطّي إلى المحتوى»، `aria-current`، `theme-color`، إصدارات الأصول (`admin.css?v=5`، `admin.js?v=6`)
  - `app/layout.php`                        replace  — `aria-current`، قائمة هاتف可达 (`aria-controls`، `aria-expanded`، `role="dialog"`، ترجمة زر الإغلاق)، `theme-color`، `viewport-fit=cover`، `color-scheme`، إصدارات الأصول (`style.css?v=6`، `app.js?v=4`)
  - `assets/css/style.css`                  replace  — هوية Aurora 2 للواجهة العامة (فاتح/داكن): نفس الأصناف + تحسين الأزرار والبطاقات والقوائم والتركيز (كتل `:root` و`html.dark` بقيت أول الملف لأن `sites_brand_css()` تقرأها)
  - `assets/js/app.js`                      replace  — قائمة الهاتف: `aria-expanded`، حبس التركيز، إغلاق بـ Escape، قفل التمرير، ومزامنة `theme-color`
  - `assets/js/theme.js`                    replace  — لون شريط المتصفح يتبع المظهر قبل أول رسم
  - `lang/ar.json` · `lang/en.json` · `lang/es.json` · `lang/fr.json` · `lang/ja.json`  replace — إكمال 49 مفتاحاً ناقصاً في es/fr/ja (104 → 153) + مفتاح `close` في اللغات الخمس (154 مفتاحاً في كل ملف)
  - `docs/MOTHER_PANEL.md`                  replace  — توثيق الربط والتدوير والمهلة و`rights` والنقاط الجديدة وCORS والكشف التلقائي والبرومتات
  - `docs/MOTHER_PANEL_HANDOFF.template.md` replace  — قالب التسليم يذكر `link` و`token/refresh` و`rights` وسلوك `token_stale`
  - `README.md`                             replace  — المزايا الجديدة (إضافة اللوحة من ملف مضغوط، البرومت، الواجهة المحدّثة)
  - `docs/AUDIT_2026-12-02.md`              add      — تقرير الفحص: ما أُصلح، ما تم التحقق منه، وما بقي قراراً للمالك
  - `UPDATE_CHANGELOG.md`                   replace  — هذا القسم
- قاعدة البيانات: **لا حذف ولا تعديل على بيانات موجودة.** إضافات idempotent فقط: جدول `app_pairings` جديد، وأعمدة `boards` جديدة (NULL/افتراضيات)، وصفوف `app_settings_kv` اختيارية (`registration_open`). النواة v3 → v4.
- ملاحظات:
  - ثغرة حرجة مُغلقة: كان أي حامل لتوكن التطبيق يستطيع `auth/register` ثم `control?op=user_admin` ثم `control?op=github_token` — الآن `control` يتطلب جلسة أدمن، والتسجيل الذاتي قابل للإغلاق، ولا يمكن تنزيل آخر أدمن.
  - ثغرة مُغلقة في المحدّث: توكن التحديث مطبوع في صفحة الصيانة العامة، فكان أي زائر يستطيع `update_step.php?token=…&rollback=1` لإرجاع التحديث — الآن التراجع يحتاج POST + CSRF + جلسة حساب يملك صلاحية التحديث، والزائر لا يرى تفاصيل الأخطاء ولا اسم الملف الجاري.
  - `CORS` كان `*` — صار قائمة سماح. بريد حامل الترخيص صار مموّهاً لغير صاحبه. `telemetry` لم يعد يقبل تقييمات بلا جلسة ولا يضخّم عدّاد التنزيلات بلا حد.
  - لا شيء يُحذف من البيانات: كل التعديلات إضافية، والملفات المحمية (`config.php`, `data/`, `assets/uploads/`, `AGENTS.md`, `.htaccess`) لم تُمسّ. الاستثناء الوحيد بأمر المالك: حذف `.gitignore` واستبدال محتوى `data/boards/repo-migrator/panel.zip`.
  - `php -l` غير متاح في بيئة الفحص؛ استُخدم فاحص مكافئ (PHP 8.3 عبر WebAssembly: `token_get_all(..., TOKEN_PARSE)`) على كل ملفات PHP (83): 0 أخطاء. واختبار وظيفي آلي على SQLite: migrate + كشف تلقائي + تحقق عميق + ربط + تدوير + صلاحيات + تراخيص + صفحات اللوحة (11 واجهة) + الصفحة العامة + `mother_verify_run()` — كلها ناجحة؛ ومحدّث 9/9؛ وإنشاء اللوحة من zip 5/5؛ وتحليل CSS بـ `css-tree` بلا صنف ساقط.
  - **لم يُختبر شيء في متصفح حقيقي** (لا يوجد متصفح في بيئة الفحص): تحقق الواجهات = تحليل CSS + فحص HTML مولَّد + اختبارات وظيفية.
  - ملفات `data/` المتتبَّعة حالياً (لوحات `panel.zip` والمواقع المنشورة و`state.json`) لم تُحذف ولم تُلغَ متابعتها — قرار صاحب اللوحة.
  - `.htaccess` لم يُمسّ (مسار محمي). ملاحظة فقط: `cron_update.php` يردّ 404 لغير CLI أصلاً، وإن رغب صاحب اللوحة يُضاف إلى سطر المنع بجانب `cron_sync.php` يدوياً على السيرفر.
  - العنوان الافتراضي للوحة الأم في عميل `repo-migrator` (`https://yousef.romoozbasmah.com`) غير مؤكَّد مقابل اللوحة الحية — يؤكَّد قبل التثبيت.

## v2.4.2 — 2026-11-26 — status.php يفحص صياغة كل الملفات (?deep=1)

- الملفات: 1 (إضافة 0 · استبدال 1 · حذف 0)
- المسارات:
  - `status.php`                              replace  — إضافة `?deep=1`: فحص صياغة كل ملفات PHP وكشف الملفات المقطوعة أثناء الرفع (اسم الملف + السطر فقط)
- قاعدة البيانات: **لا تغييرات · لا هجرات**
- ملاحظات: مفيد عند «الرفع الناقص»: يحدد الملف التالف/الناقص بدقة بدون الدخول إلى اللوحة.

## v2.4.1 — 2026-11-26 — وضع الإنقاذ: اللوحة لا تسقط بسبب ملف ناقص + صفحة حالة

- الملفات: 6 (إضافة 1 · استبدال 5 · حذف 0)
- المسارات:
  - `status.php`                              add      — فحص سريع بلا نواة: نسخة PHP · الملفات الناقصة · قاعدة البيانات · آخر خطأ (بلا أسرار)
  - `core/bootstrap.php`                      replace  — تحميل اختياري للملفات الأساسية (ملف ناقص لا يُسقط الموقع) + صفحة الخطأ تُظهر السبب للأدمن المسجّل فقط
  - `admin/index.php`                         replace  — فتح الجلسة قبل تحميل النواة + غلاف إنقاذ يعرض الخطأ ويُبقي اللوحة قابلة للاستخدام
  - `admin/core/ui.php`                       replace  — استدعاء الشارة العائمة محمي بـ function_exists
  - `admin/modules/updater/module.php`        replace  — وضع احتياطي واضح إذا كان `core/update.php` مفقوداً (بدل خطأ قاتل)
  - `index.php`                               replace  — بوابة الصيانة محمية بـ function_exists
- قاعدة البيانات: **لا تغييرات · لا هجرات**
- ملاحظات: سبب تعطّل اللوحة بعد «استبدال كل الملفات» غالباً رفع ناقص (ملف مفقود). هذه النسخة تُظهر اسم الملف الناقص بدل صفحة ميتة، و`status.php` يسردها كلها.

## v2.4.0 — 2026-11-25 — تحديث آمن (ملف بملف) + قواعد الذكاء الاصطناعي + إصلاح الهاتف

- الملفات: 15 (إضافة 7 · استبدال 8 · حذف 0)
- المسارات:
  - `core/update.php`                        add      — محرّك التحديث الآمن (stage → log → replace one by one → verify → rollback)
  - `update_start.php`                       add      — بدء التحديث عبر AJAX (جلسة أدمن + CSRF)
  - `update_step.php`                        add      — تنفيذ/متابعة خطوة + بثّ التقدّم (توكن لكل تحديث)
  - `admin/core/update_wait.php`             add      — شاشة «جاري التحديث» للوحة (تعمل قبل تحميل النواة)
  - `cron_update.php`                        add      — استئناف التحديث من السيرفر بدون متصفح
  - `data/update/.htaccess`                  add      — منع الوصول إلى مساحة التحديث عبر الويب
  - `AGENTS.md`                              add      — قواعد إلزامية لوكيل الذكاء الاصطناعي
  - `UPDATE_CHANGELOG.md`                    add      — هذا الملف
  - `core/bootstrap.php`                     replace  — تحميل `update.php`، منع عرض الأخطاء للزوار، صفحة خطأ قاتلة أنيقة
  - `index.php`                              replace  — بوابة صيانة (503) أثناء التحديث + صفحة خطأ مؤقتة مُنسّقة بدل النص المجرّد
  - `admin/index.php`                        replace  — تحويل إلى شاشة التقدّم أثناء التحديث قبل تحميل النواة
  - `admin/modules/updater/module.php`       replace  — واجهة التحديث الجديدة: شارة عائمة + شريط تقدّم + سجل الملفات
  - `admin/core/ui.php`                      replace  — حقن الشارة العائمة + إصلاح صفحة الخطأ + إصدار CSS
  - `admin/assets/admin.css`                 replace  — تصلّب الهاتف (منع التمرير الأفقي) + أنماط الشارة العائمة
  - `assets/css/style.css`                   replace  — تصلّب الهاتف للواجهة العامة
  - `app/layout.php`                         replace  — رفع إصدار `style.css` إلى `v=5`
  - `.gitignore`                             replace  — السماح بتتبّع `data/update/.htaccess`
- قاعدة البيانات: **لا تغييرات · لا هجرات جديدة**
- ملاحظات: المسار القديم `updater_apply_from_zip()` لم يبقَ مستخدماً في أي عملية تحديث — سبب خطأ 500 السابق.
