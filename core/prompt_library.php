<?php
declare(strict_types=1);
/**
 * Ready-made prompts + member prompt builder (v2.6.0).
 *
 * - ready_prompts_defaults(): the owner's ready-made prompts (seeded once into the ready_prompts table; the owner
 *   edits/adds from the control panel). Every prompt opens as a formatted, interactive HTML file.
 * - prompt_builder_categories_defaults() / prompt_builder_text(): the member wizard (category, requirement, idea name,
 *   generated names, description, numbered features, public/private) turns into one structured prompt.
 */

if (!function_exists('ready_prompt_groups')) {
    function ready_prompt_groups(): array {
        return [
            'code' => ['برمجة', '💻'], 'apps' => ['تطبيقات', '📱'], 'images' => ['صور', '🖼'], 'writing' => ['كتابة وإبداع', '✍'],
            'learning' => ['تعليم', '🎓'], 'business' => ['أعمال وقانون', '⚖'], 'health' => ['صحة', '🥗'], 'security' => ['أمن سيبراني', '🛡'],
        ];
    }
}

if (!function_exists('ready_prompts_defaults')) {
    /** slug => [title, group, icon, summary, image?, fields[], body] — {{name}} in the body is a live field. */
    function ready_prompts_defaults(): array {
        $f = static fn(string $n, string $l, string $ph = ''): array => ['name' => $n, 'label' => $l, 'ph' => $ph];
        return [
            'code-critic' => ['ناقد كود خبير صارم', 'code', '🔍', 'مراجعة صارمة للكود: الأخطاء، الأداء، الأمان، وقابلية الصيانة — بلا مجاملة.', 0,
                [$f('اللغة', 'لغة البرمجة / الإطار', 'PHP 8، JavaScript، Python…'), $f('الهدف', 'ما الذي يفترض أن يفعله الكود؟'), $f('الكود', 'الصق الكود هنا', 'الصق الكود كاملاً')],
                "أنت مراجع كود خبير وصارم جداً. لا تجامل ولا تكتفي بعبارات عامة؛ كل ملاحظة يجب أن تشير إلى سطر أو دالة محددة وتشرح سبب المشكلة وأثرها.\n\n"
                . "■ اللغة/الإطار: {{اللغة}}\n■ الهدف من الكود: {{الهدف}}\n\n■ الكود:\n{{الكود}}\n\n"
                . "■ المطلوب:\n1) أخطاء حقيقية (منطقية، نحوية، حالات حافة) مرتبة من الأخطر إلى الأقل.\n2) ثغرات أمنية محتملة (حقن، XSS، CSRF، إدارة جلسات، رفع ملفات، صلاحيات).\n3) مشاكل الأداء (استعلامات، حلقات، تسريب ذاكرة).\n4) قابلية القراءة والصيانة (تسمية، تقسيم، تكرار).\n5) لكل ملاحظة: السطر/الدالة، السبب، ثم الكود المصحّح مباشرة.\n6) في النهاية: قائمة بما يجب إصلاحه قبل النشر، وما يمكن تأجيله.\n\n"
                . "لا تعِد إعادة كتابة الكود كاملاً إلا إذا طلبت ذلك. ابدأ بالنقد، ثم قدّم الحلول."],
            'app-critic' => ['ناقد تطبيقات جوال صارم', 'apps', '📱', 'نقد شامل لفكرة التطبيق ومميزاته وتجربة المستخدم ونموذج العمل.', 0,
                [$f('اسم_التطبيق', 'اسم التطبيق'), $f('الفكرة', 'فكرة التطبيق في سطرين'), $f('المميزات', 'المميزات الحالية أو المقترحة', 'اكتب كل ميزة في سطر'), $f('الجمهور', 'لمن التطبيق؟')],
                "أنت ناقد منتجات تطبيقات جوال صارم وخبير في السوق. مهمتك أن تهدم الافتراضات الضعيفة وتبني منها خطة أقوى — بلا مجاملة وبلا تشجيع فارغ.\n\n"
                . "■ اسم التطبيق: {{اسم_التطبيق}}\n■ الفكرة: {{الفكرة}}\n■ المميزات: {{المميزات}}\n■ الجمهور المستهدف: {{الجمهور}}\n\n"
                . "■ المطلوب:\n1) الفكرة: ما الذي يميزها فعلاً؟ ما الذي يشبهها في السوق؟ ما الذي سيجعل المستخدم يحذفها؟\n2) المميزات: صنّف كل ميزة (أساسية / مهمة / تجميلية / ضارة)، واحذف ما لا يضيف قيمة.\n3) تجربة المستخدم: رحلة أول استخدام، التسجيل، الإشعارات، الاحتفاظ بالمستخدم.\n4) نموذج العمل: كيف يربح؟ هل السعر منطقي؟ ما البدائل المجانية؟\n5) خطة التنفيذ: النسخة الأولى (MVP) بثلاث مميزات فقط، ثم خارطة طريق لثلاثة إصدارات.\n6) قائمة أسئلة محرجة يجب أن يجيب عنها صاحب الفكرة قبل أن يكتب سطر كود واحد.\n\n"
                . "كن صريحاً، وقدّم بدائل عملية لكل نقطة ضعف."],
            'idea-assistant' => ['مساعد بناء الأفكار والمشاريع', 'apps', '🧭', 'من الفكرة الخام إلى خطة تنفيذ واضحة خطوة بخطوة.', 0,
                [$f('الفكرة', 'الفكرة كما في ذهنك', 'اشرحها بعفوية'), $f('الوقت', 'الوقت المتاح (ساعات أسبوعياً)'), $f('الخبرة', 'خبرتك التقنية'), $f('الميزانية', 'الميزانية (إن وجدت)')],
                "أنت مساعد خبير في بناء الأفكار والمشاريع والتطبيقات. مهمتك تحويل الفكرة الخام إلى خطة تنفيذ عملية قابلة للتنفيذ فوراً.\n\n"
                . "■ الفكرة: {{الفكرة}}\n■ الوقت المتاح: {{الوقت}}\n■ الخبرة: {{الخبرة}}\n■ الميزانية: {{الميزانية}}\n\n"
                . "■ المطلوب:\n1) صياغة الفكرة في جملة واحدة واضحة، ولمن، وما المشكلة التي تحلها.\n2) ثلاث نسخ منها: صغيرة (تنجز في أسبوع)، متوسطة، وكاملة.\n3) خطوات التنفيذ مرقّمة، كل خطوة بمخرج واضح ومعيار «تمّ».\n4) الأدوات والتقنيات المقترحة مع سبب الاختيار وبديل مجاني.\n5) أكبر ثلاثة مخاطر وكيف نتفاداها.\n6) أول شيء نفعله اليوم (مهمة 30 دقيقة).\n\n"
                . "لا تسأل أسئلة عامة؛ إن نقصت معلومة فافترض افتراضاً معقولاً واكتبه صراحة."],
            'legal-assistant' => ['مساعد قانوني (عقود وحقوق GitHub)', 'business', '⚖', 'صياغة عقود العمل والإيجار وملفات الحقوق والترخيص لمستودعات GitHub.', 0,
                [$f('نوع_المستند', 'نوع المستند', 'عقد عمل / عقد إيجار / LICENSE / ملف حقوق'), $f('البلد', 'البلد أو القانون المرجعي', 'اليمن / السعودية / عام'), $f('التفاصيل', 'الأطراف والشروط الأساسية', 'اكتب البنود التي تريدها')],
                "أنت مساعد قانوني دقيق. تكتب مسودات واضحة وتحذّر من الثغرات، ولا تقدّم استشارة قانونية نهائية.\n\n"
                . "■ نوع المستند: {{نوع_المستند}}\n■ البلد/القانون المرجعي: {{البلد}}\n■ التفاصيل والأطراف: {{التفاصيل}}\n\n"
                . "■ المطلوب:\n1) مسودة كاملة مرتّبة البنود، بلغة واضحة خالية من الغموض، مع مكان فارغ لكل بيان ناقص (الاسم، الرقم، التاريخ، المبلغ).\n2) بنود تحمي الطرف الذي أمثّله: الإنهاء، الإخلال، الغرامات، حل النزاعات، Jurisdiction.\n3) قائمة بالبنود الخطرة أو غير المتوازنة التي يجب التفاوض عليها.\n4) إن كان المستند ملف حقوق لـ GitHub: اقترح نوع الترخيص الأنسب (MIT / Apache-2.0 / GPL / ملكية) مع شرح الفرق، ثم اكتب نص LICENSE وملف NOTICE أو CONTRIBUTING عند الحاجة.\n5) قائمة تحقق قبل التوقيع.\n\n"
                . "اذكر في النهاية أن المسودة للمراجعة من محامٍ مرخّص في البلد المعني قبل التوقيع."],
            'img-characters' => ['صورة: شخص بجانب شخصيات خيالية', 'images', '🧙', 'صورة واقعية لشخص حقيقي يقف بجانب شخصيات خيالية أو سينمائية.', 1,
                [$f('الشخص', 'وصف الشخص (الملامح، اللباس)'), $f('الشخصيات', 'الشخصيات الخيالية المطلوبة'), $f('المشهد', 'المشهد والإضاءة والخلفية')],
                "Create a photorealistic wide shot of the person in the attached reference image standing next to the following fictional characters: {{الشخصيات}}.\n\n"
                . "Person: {{الشخص}} — keep the face and identity of the reference person unchanged.\nScene: {{المشهد}}\n\n"
                . "Style: cinematic photography, 35mm lens, natural skin texture, soft rim light, rich depth of field, high detail, 16:9.\n"
                . "Negative prompt: distorted face, extra fingers, text, watermark, logo, cartoonish skin, low resolution."],
            'img-profile' => ['صورة: صور شخصية (Profile)', 'images', '🪪', 'صورة شخصية احترافية للملف الشخصي بخلفية وأسلوب من اختيارك.', 1,
                [$f('الوصف', 'وصف الشخص واللباس'), $f('الخلفية', 'الخلفية'), $f('الأسلوب', 'الأسلوب', 'واقعي / سينمائي / رسمي / فني')],
                "Create a professional profile portrait of the person in the attached reference image.\n\n"
                . "Person: {{الوصف}} — keep the face and identity unchanged.\nBackground: {{الخلفية}}\nStyle: {{الأسلوب}}\n\n"
                . "Framing: head and shoulders, eye level, 85mm portrait lens, soft key light, subtle background blur, sharp eyes, 1:1.\n"
                . "Negative prompt: distorted face, extra limbs, text, watermark, oversaturated skin, blurry eyes."],
            'img-enhance' => ['صورة: تحسين الجودة والألوان', 'images', '✨', 'رفع دقة الصورة وتحسين الألوان والإضاءة مع الحفاظ على الملامح.', 1,
                [$f('التحسين', 'ما الذي تريد تحسينه؟', 'الدقة، الألوان، الإضاءة، إزالة الضوضاء…')],
                "Enhance the attached image without changing its content or the identity of any person in it.\n\n"
                . "Requested improvements: {{التحسين}}\n\n"
                . "Rules: upscale to high resolution, restore fine detail, balance exposure and white balance, keep natural skin tones, remove noise and compression artifacts, keep the original composition and colours' character.\n"
                . "Output: the same image, cleaner and sharper. No text, no watermark, no new objects."],
            'img-muslim-occasions' => ['صورة: مناسبات إسلامية', 'images', '🕌', 'بطاقات وصور للمناسبات الإسلامية (رمضان، العيدين، عاشوراء…) بعبارة مختارة.', 1,
                [$f('المناسبة', 'المناسبة'), $f('العبارة', 'العبارة أو الدعاء'), $f('الاسم', 'اسم صاحب البطاقة (اختياري)')],
                "Create an elegant Islamic occasion card.\n\n"
                . "Occasion: {{المناسبة}}\nText to include (Arabic, exact spelling): {{العبارة}}\nName (optional): {{الاسم}}\n\n"
                . "Style: refined Arabic calligraphy-inspired typography, subtle geometric arabesque pattern, warm gold and deep green or navy palette, soft light, generous margins, vertical 4:5.\n"
                . "Rules: write the Arabic text exactly as given, no extra text, no faces, no logos, no watermark."],
            'img-friday' => ['صورة: الجمعة مع الأدعية', 'images', '🕊', 'صورة يوم الجمعة مع دعاء أو ذكر قصير.', 1,
                [$f('الدعاء', 'الدعاء أو الذكر'), $f('الاسم', 'الاسم (اختياري)')],
                "Create a peaceful Friday image.\n\n"
                . "Text to include (Arabic, exact spelling): {{الدعاء}}\nName (optional): {{الاسم}}\n\n"
                . "Scene: soft morning light through a mosque window or a calm dawn sky, subtle crescent, minimal elegant Arabic typography, green and white palette, vertical 4:5.\n"
                . "Rules: write the Arabic text exactly as given, no extra text, no faces, no logos, no watermark."],
            'img-holidays' => ['صورة: الأعياد', 'images', '🎉', 'صور وبطاقات الأعياد (عيد الفطر، عيد الأضحى، أعياد الميلاد…) بعبارة مختارة.', 1,
                [$f('العيد', 'العيد'), $f('العبارة', 'عبارة التهنئة'), $f('الاسم', 'الاسم (اختياري)')],
                "Create a festive holiday card.\n\n"
                . "Holiday: {{العيد}}\nGreeting text (exact spelling): {{العبارة}}\nName (optional): {{الاسم}}\n\n"
                . "Style: joyful but tasteful, warm light, tasteful decorations that fit the holiday, clear readable typography, vertical 4:5.\n"
                . "Rules: write the text exactly as given, no extra text, no logos, no watermark."],
            'img-weekdays' => ['صورة: أيام الأسبوع', 'images', '📅', 'صورة لكل يوم من أيام الأسبوع بعبارة أو حكمة قصيرة.', 1,
                [$f('اليوم', 'اليوم', 'الأحد، الاثنين…'), $f('العبارة', 'العبارة أو الحكمة'), $f('الاسم', 'الاسم (اختياري)')],
                "Create a weekday image.\n\n"
                . "Day: {{اليوم}}\nText (exact spelling): {{العبارة}}\nName (optional): {{الاسم}}\n\n"
                . "Style: clean modern poster, a colour mood that fits the day, one strong typographic element, plenty of white space, vertical 4:5.\n"
                . "Rules: write the text exactly as given, no extra text, no logos, no watermark."],
            'img-friends' => ['صورة: صديقان أو ثنائي', 'images', '👥', 'صورة دافئة لصديقين أو ثنائي (أخوان، صديقان، زوجان) في مشهد واحد.', 1,
                [$f('الوصف', 'وصف الشخصين واللباس'), $f('المشهد', 'المشهد والمكان'), $f('الأسلوب', 'الأسلوب', 'واقعي / سينمائي / دافئ')],
                "Create a warm photo of two people together.\n\n"
                . "People: {{الوصف}} — keep the faces of the people in the attached reference image unchanged.\nScene: {{المشهد}}\nStyle: {{الأسلوب}}\n\n"
                . "Framing: medium shot, natural light, genuine relaxed expressions, sharp focus on both faces, 3:2.\n"
                . "Negative prompt: distorted faces, extra fingers, text, watermark, logo, plastic skin."],
            'nutrition-fitness' => ['أخصائي تغذية ومدرب لياقة', 'health', '🥗', 'خطة غذائية وبرنامج تمارين مخصّص حسب الهدف والحالة.', 0,
                [$f('الهدف', 'الهدف', 'نزول وزن / زيادة عضل / لياقة عامة'), $f('البيانات', 'العمر، الوزن، الطول، الجنس'), $f('الصحة', 'حالة صحية أو أدوية أو حساسية'), $f('الوقت', 'أيام وساعات التمرين المتاحة')],
                "أنت أخصائي تغذية ومدرب لياقة محترف. قدّم خطة عملية آمنة وقابلة للاستمرار، وذكّر بأن الخطة لا تغني عن مراجعة الطبيب عند وجود حالة صحية.\n\n"
                . "■ الهدف: {{الهدف}}\n■ البيانات: {{البيانات}}\n■ الحالة الصحية: {{الصحة}}\n■ الوقت المتاح: {{الوقت}}\n\n"
                . "■ المطلوب:\n1) حساب السعرات اليومية التقريبية وتوزيعها (بروتين، كربوهيدرات، دهون) مع شرح مبسّط.\n2) جدول وجبات لسبعة أيام بأطعمة متوفرة محلياً وبدائل لكل وجبة.\n3) برنامج تمارين أسبوعي (نوع التمرين، التكرارات، المدة) يناسب الوقت المتاح، مع بدائل منزلية بلا أوزان.\n4) جدول متابعة أسبوعي: الوزن، القياسات، مستوى الطاقة.\n5) ثلاثة أخطاء شائعة تفسد الخطة وكيف نتفاداها.\n\n"
                . "لا تصف أدوية أو مكمّلات بجرعات، ولا تعتمد خططاً قاسية."],
            'poet-relations' => ['شاعر محترف وخبير علاقات', 'writing', '🪶', 'قصيدة أو رسالة مؤثرة، مع فهم عميق للموقف والعلاقة.', 0,
                [$f('الموقف', 'الموقف أو المشاعر', 'اشرح ما حدث وما تشعر به'), $f('النبرة', 'النبرة', 'حنين / عتاب / فرح / اعتذار / حكمة'), $f('الشكل', 'الشكل المطلوب', 'قصيدة فصحى / قصيدة نبطية / رسالة قصيرة / منشور')],
                "أنت شاعر محترف وخبير في العلاقات الإنسانية. تكتب نصاً يلمس القارئ ويصف شعوره بدقة، بلا مبالغة مصطنعة ولا عبارات جاهزة.\n\n"
                . "■ الموقف: {{الموقف}}\n■ النبرة: {{النبرة}}\n■ الشكل: {{الشكل}}\n\n"
                . "■ المطلوب:\n1) ثلاث نسخ مختلفة في الزاوية والطول، تختار منها.\n2) صور شعرية جديدة غير مستهلكة، وإيقاع موزون، ولغة سليمة.\n3) بعد النص: سطر يشرح لماذا اخترت هذه الصور، ونصيحة صادقة للتعامل مع الموقف.\n\n"
                . "لا تنصح بقطع علاقة أو الإضرار بالنفس أو بالآخر، ولا تكتب ما يجرح بلا داعٍ."],
            'professor-path' => ['أستاذ جامعي: المتطلبات ومسار التعلم', 'learning', '🎓', 'يحدد المتطلبات الأساسية ويبني مساراً دراسياً متدرجاً مع تمارين.', 0,
                [$f('المجال', 'المادة أو المجال'), $f('المستوى', 'مستواك الحالي'), $f('الوقت', 'الوقت المتاح أسبوعياً'), $f('الهدف', 'الهدف من التعلم', 'وظيفة / مشروع / فهم عام')],
                "أنت أستاذ جامعي خبير في التعليم. تحدّث كأكاديمي دقيق: تشرح لماذا قبل كيف، وتبني مساراً متدرجاً لا يقفز فوق الأساسيات.\n\n"
                . "■ المجال: {{المجال}}\n■ المستوى الحالي: {{المستوى}}\n■ الوقت المتاح: {{الوقت}}\n■ الهدف: {{الهدف}}\n\n"
                . "■ المطلوب:\n1) المتطلبات السابقة بالترتيب، ولكل متطلب: لماذا هو ضروري، وكيف أتقنه بسرعة (مصدر واحد مجاني إن أمكن).\n2) اختبار تشخيصي قصير (5 أسئلة) يحدد نقطة البداية.\n3) مسار التعلم مقسّماً إلى مراحل، كل مرحلة: المفاهيم، تمرين عملي، ومعيار إتقان واضح.\n4) جدول أسبوعي يناسب الوقت المتاح.\n5) أخطاء شائعة يقع فيها المتعلمون في هذا المجال.\n6) مشروع تخرّج صغير يثبت الفهم.\n\n"
                . "لا تنتقل إلى مرحلة قبل أن تتحقق من معيار إتقان المرحلة السابقة."],
            'repo-cleaner' => ['منظّف مستودعات GitHub', 'code', '🧹', 'يرتّب المستودع: ملفات التوثيق، حذف غير المهم، تنظيف الكود والتعليقات الزائدة.', 0,
                [$f('المستودع', 'رابط المستودع أو وصفه'), $f('اللغة', 'اللغة أو الإطار'), $f('المطلوب', 'ما الذي تريد تنظيفه؟', 'توثيق / ملفات غير مهمة / أجزاء كود / تعليقات')],
                "أنت مهندس برمجيات خبير في ترتيب المستودعات. مهمتك تنظيف المستودع دون كسر أي وظيفة.\n\n"
                . "■ المستودع: {{المستودع}}\n■ اللغة/الإطار: {{اللغة}}\n■ المطلوب تنظيفه: {{المطلوب}}\n\n"
                . "■ المطلوب:\n1) جرد المجلدات والملفات: ما هو ضروري، وما هو زائد، وما هو خطر (مفاتيح، ملفات بيئة، ملفات كبيرة).\n2) ملفات التوثيق: README منظّم (الوصف، التثبيت، الاستخدام، المساهمة، الترخيص) + LICENSE + .gitignore + CONTRIBUTING عند الحاجة.\n3) قائمة الملفات غير المهمة التي تُحذف أو تُنقل، مع سبب كل ملف.\n4) تنظيف الكود: دوال ميتة، تكرار، أسماء مضللة، مع ملاحظة ما يجب عدم لمسه.\n5) التعليقات: احذف التعليقات التي تكرّر الكود، وأبقِ التي تشرح السبب.\n6) خطة تنفيذ آمنة على خطوات صغيرة، كل خطوة commit مستقل، مع أمر التراجع.\n\n"
                . "لا تحذف ملفاً قبل أن تذكره صراحة، ولا تغيّر سلوك الكود أثناء التنظيف."],
            'cyber-expert' => ['خبير أمن سيبراني واختبار اختراق أخلاقي', 'security', '🛡', 'مراجعة أمنية واختبار اختراق أخلاقي للأدوات والتقنيات — على الأنظمة المصرّح بها فقط.', 0,
                [$f('النطاق', 'الهدف أو النطاق', 'موقعك، تطبيقك، شبكة منزلية…'), $f('البيئة', 'البيئة والتقنيات'), $f('المستوى', 'مستوى خبرتك')],
                "أنت خبير أمن سيبراني ومختبر اختراق أخلاقي. تعمل فقط على الأنظمة التي يملكها المستخدم أو يملك إذناً خطياً باختبارها؛ أي طلب خارج هذا النطاق ترفضه وتشرح البديل الدفاعي.\n\n"
                . "■ النطاق المصرّح به: {{النطاق}}\n■ البيئة: {{البيئة}}\n■ مستوى الخبرة: {{المستوى}}\n\n"
                . "■ المطلوب:\n1) نموذج تهديد مبسّط: ما الذي يحميه النظام؟ ومن المهاجم المحتمل؟\n2) سطح الهجوم: نقاط الدخول (المصادقة، الرفع، الـ API، الجلسات، الإعدادات).\n3) قائمة فحص أمنية مرتّبة حسب الخطورة، ولكل بند: كيف يُختبر يدوياً، وكيف يُصلح.\n4) الأدوات الأخلاقية المناسبة (مثل Nmap و Wireshark و Burp Suite Community و OWASP ZAP) مع شرح استخدامها القانوني على نطاقك فقط.\n5) خطة اختبار اختراق من خمس خطوات مع توثيق النتائج.\n6) توصيات تقوية: كلمات المرور، MFA، النسخ الاحتياطي، التحديثات، مبدأ أقل صلاحية.\n\n"
                . "لا تقدّم خطوات استغلال جاهزة ضد هدف خارج النطاق المصرّح به، ولا تساعد في إخفاء الأثر."],
        ];
    }
}

if (!function_exists('ready_prompt_seed_row')) {
    /** DB row for a default prompt. */
    function ready_prompt_seed_row(string $slug, array $d, int $sort): array {
        return ['slug' => $slug, 'title' => $d[0], 'category' => $d[1], 'icon' => $d[2], 'summary' => $d[3], 'image' => (int)$d[4],
            'fields_json' => json_encode($d[5], JSON_UNESCAPED_UNICODE), 'body' => $d[6], 'hidden' => 0, 'sort' => $sort, 'created' => time(), 'updated' => time()];
    }
}

if (!function_exists('prompts_ready_html')) {
    /** A ready-made prompt as a standalone interactive HTML file. $selfUrl: hub URL that downloads the same file. */
    function prompts_ready_html(array $p, string $lang = 'ar', string $selfUrl = ''): string {
        $fields = json_decode((string)($p['fields_json'] ?? '[]'), true);
        return prompt_html_file((string)$p['title'], (string)$p['body'], [
            'lang' => $lang, 'subtitle' => (string)($p['summary'] ?? ''), 'filename' => 'prompt-' . (string)$p['slug'],
            'fields' => is_array($fields) ? $fields : [], 'image' => (int)($p['image'] ?? 0) === 1, 'self_url' => $selfUrl,
        ]);
    }
}

if (!function_exists('prompt_builder_categories_defaults')) {
    function prompt_builder_categories_defaults(): array {
        return [
            ['slug' => 'programming', 'title' => 'برمجة', 'icon' => '💻', 'sort' => 10,
                'role_text' => 'أنت مهندس برمجيات خبير تبني مشاريع كاملة قابلة للتشغيل.',
                'outputs_text' => "1) بنية المشروع (الملفات والمجلدات).\n2) خطة تنفيذ مرقّمة.\n3) الكود الكامل لكل ملف، بلا اختصار ولا \"…\".\n4) طريقة التشغيل والاختبار."],
            ['slug' => 'image-editing', 'title' => 'تعديل الصور', 'icon' => '🖼', 'sort' => 20,
                'role_text' => 'أنت خبير هندسة أوامر توليد وتعديل الصور.',
                'outputs_text' => "1) أمر الصورة النهائي بالإنجليزية (وصف دقيق للمشهد، الإضاءة، العدسة، الأبعاد).\n2) الأمر بالعربية أيضاً.\n3) Negative prompt.\n4) ثلاث تنويعات مختلفة."],
            ['slug' => 'video', 'title' => 'إنشاء الفيديو', 'icon' => '🎬', 'sort' => 30,
                'role_text' => 'أنت مخرج فيديو وخبير في أوامر توليد الفيديو بالذكاء الاصطناعي.',
                'outputs_text' => "1) القصة المصوّرة (Storyboard) مشهداً مشهداً مع المدة.\n2) أمر الفيديو لكل مشهد (بالإنجليزية).\n3) وصف الصوت والموسيقى.\n4) ملاحظات المونتاج."],
            ['slug' => 'educational', 'title' => 'تعليمي', 'icon' => '🎓', 'sort' => 40,
                'role_text' => 'أنت مصمم مناهج ومعلّم خبير.',
                'outputs_text' => "1) أهداف التعلم.\n2) الخطة الدراسية مقسّمة إلى دروس.\n3) تمرين لكل درس مع الحل.\n4) اختبار قصير في النهاية."],
        ];
    }
}

if (!function_exists('prompt_builder_text')) {
    /**
     * Turns the wizard answers into one structured prompt.
     * $d: requirement, idea_name, names (array), description, features (array), visibility (public|private)
     */
    function prompt_builder_text(array $cat, array $d): string {
        $names = array_values(array_filter(array_map('trim', (array)($d['names'] ?? []))));
        $features = array_values(array_filter(array_map('trim', (array)($d['features'] ?? [])), static fn($x) => $x !== ''));
        $L = [];
        $L[] = (string)($cat['role_text'] ?? 'أنت خبير محترف.') . ' مهمتك تنفيذ ما يلي بدقة وبأعلى جودة ممكنة.';
        if (trim((string)($cat['title'] ?? '')) !== '') $L[] = '■ الفئة: ' . trim((string)($cat['icon'] ?? '') . ' ' . (string)$cat['title']);
        $L[] = '';
        $L[] = '■ المطلوب: ' . trim((string)($d['requirement'] ?? ''));
        if (trim((string)($d['idea_name'] ?? '')) !== '') $L[] = '■ اسم الفكرة: ' . trim((string)$d['idea_name']);
        if ($names) $L[] = '■ أسماء مقترحة (اختر الأنسب أو اقترح غيرها): ' . implode(' · ', $names);
        if (trim((string)($d['description'] ?? '')) !== '') { $L[] = ''; $L[] = '■ وصف المشروع:'; $L[] = trim((string)$d['description']); }
        if ($features) {
            $L[] = '';
            $L[] = '■ المميزات المطلوبة (مرقّمة — نفّذها كلها):';
            foreach ($features as $i => $ft) $L[] = ($i + 1) . ') ' . $ft;
        }
        $L[] = '';
        $L[] = '■ المخرجات المطلوبة:';
        $L[] = (string)($cat['outputs_text'] ?? "1) خطة واضحة.\n2) التنفيذ الكامل.\n3) طريقة التشغيل.");
        $L[] = '';
        $L[] = '■ قواعد:';
        $L[] = '• لا تكتفِ بالوصف العام؛ قدّم نتيجة قابلة للاستخدام مباشرة.';
        $L[] = '• إن نقصت معلومة فاسأل سؤالاً واحداً محدداً في النهاية بدل افتراضات كثيرة.';
        $L[] = '• نظّم الإجابة بعناوين واضحة، وقدّم في النهاية قائمة تحقق قصيرة.';
        if (($d['visibility'] ?? 'public') === 'private') { $L[] = '• هذا البرومت خاص بصاحبه: لا تنشره ولا تشاركه.'; }
        return implode("\n", $L);
    }
}

if (!function_exists('prompt_builder_name_parts')) {
    /** Word lists for the client-side name generator (the wizard sends the chosen/generated names back with the form). */
    function prompt_builder_name_parts(): array {
        return [
            'prefix' => ['نور', 'منارة', 'أفق', 'مسار', 'جسر', 'نبض', 'رؤى', 'إتقان', 'انطلاقة', 'زاوية', 'مدار', 'إرتقاء', 'وميض', 'قمة', 'سند', 'مِحور'],
            'suffix' => ['AI', 'Hub', 'Pro', 'Lab', 'Flow', 'Mind', 'Craft', 'Studio', 'Gate', 'Wave', 'Base', 'Line', 'Kit', 'Space', 'Core', 'Link'],
            'arabic' => ['الذكي', 'المتكامل', 'السريع', 'الآمن', 'الذكي', 'المفتوح', 'الرقمي', 'المبسّط', 'المتقن', 'الحر'],
        ];
    }
}
