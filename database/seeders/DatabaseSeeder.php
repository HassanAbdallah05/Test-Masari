<?php

namespace Database\Seeders;

use App\Models\Career;
use App\Models\College;
use App\Models\Course;
use App\Models\DataUpdate;
use App\Models\KuRule;
use App\Models\KuSource;
use App\Models\Major;
use App\Models\RiasecMapping;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample records that demonstrate the interface. Nothing here is verified
 * Kuwait University data: majors are flagged is_sample and rules is_demo.
 */
class DatabaseSeeder extends Seeder
{
    /** Sample courses treated as electives in their major's plan; every other sample course is required. */
    private const SAMPLE_ELECTIVES = ['Embedded Systems', 'Statics', 'Operating Systems', 'Business Law', 'Public Relations', 'Numerical Analysis'];

    public function run(): void
    {
        $this->call(ScholarshipSeeder::class);

        $admin = new User(['name' => 'Masari Admin', 'first_name' => 'Masari', 'last_name' => 'Admin', 'email' => 'admin@masari.test', 'password' => env('DEMO_ADMIN_PASSWORD', Str::random(24))]);
        $admin->role = 'admin';
        $admin->save();

        // The documents the admission figures were taken from, and the KU-wide minimum to apply by stream.
        foreach (array_slice(config('masari.sources'), 0, 5) as $source) {
            KuSource::create(['title' => $source['title'], 'publisher' => $source['publisher'], 'public_url' => $source['url']]);
        }
        $minimum = KuRule::create([
            'rule_key' => KuRule::GENERAL_MINIMUM, 'rule_type' => 'admission', 'academic_year' => config('masari.admission.cycle'), 'version_number' => 1, 'scope' => 'ku',
            'rule_definition' => ['minimum_by_stream' => config('masari.admission.general_min')],
            'status' => 'approved', 'approved_at' => now(), 'approved_by_user_id' => $admin->id,
        ]);
        $minimum->sources()->attach(KuSource::where('public_url', config('masari.sources.4.url'))->value('id'));

        $student = User::create(['name' => 'Noura Al-Salem', 'first_name' => 'Noura', 'last_name' => 'Al-Salem', 'email' => 'student@masari.test', 'password' => env('DEMO_STUDENT_PASSWORD', Str::random(24))]);
        $student->update(['education_stage' => 'grade12', 'actual_stream' => 'science', 'onboarded_at' => now()]);
        $student->rememberLikes(['Mathematics', 'Computer studies'], ['Technology', 'Science and research'], null);
        $student->saveScores(['school_percentage' => 91.5, 'apt_english' => 78, 'apt_math' => 84]);

        $younger = User::create(['name' => 'Yousef Al-Ali', 'first_name' => 'Yousef', 'last_name' => 'Al-Ali', 'email' => 'grade10@masari.test', 'password' => env('DEMO_STUDENT_PASSWORD', Str::random(24))]);
        $younger->update(['education_stage' => 'grade10', 'onboarded_at' => now()]);
        $younger->rememberLikes(['Physics'], [], null);

        // A graduate with final results and every aptitude score.
        $graduate = User::create(['name' => 'Mariam Al-Hasan', 'first_name' => 'Mariam', 'last_name' => 'Al-Hasan', 'email' => 'graduate@masari.test', 'password' => env('DEMO_STUDENT_PASSWORD', Str::random(24))]);
        $graduate->update(['education_stage' => 'graduate', 'actual_stream' => 'science', 'onboarded_at' => now()]);
        $graduate->rememberLikes(['Biology', 'English'], ['Health', 'Education'], null);
        $graduate->saveScores(['school_percentage' => 88, 'apt_english' => 74, 'apt_math' => 69, 'apt_arabic' => 81, 'apt_chemistry' => 66]);

        // ── Careers ──────────────────────────────────────────────────────────
        $careers = [];
        foreach ($this->careers() as $slug => $c) {
            $careers[$slug] = Career::create([
                'slug' => $slug, 'title_en' => $c[0], 'title_ar' => $c[1], 'category_en' => $c[2], 'category_ar' => $c[3],
                'overview_en' => $c[4], 'overview_ar' => $c[5],
                'responsibilities_en' => $c[6], 'responsibilities_ar' => $c[7], 'skills_en' => $c[8], 'skills_ar' => $c[9],
            ]);
        }

        // ── Colleges and majors ──────────────────────────────────────────────
        foreach ($this->colleges() as $col) {
            $college = College::create(['name_en' => $col['en'], 'name_ar' => $col['ar'], 'description_en' => $col['d_en'], 'description_ar' => $col['d_ar']]);

            foreach ($col['majors'] as $m) {
                $major = Major::create([
                    'college_id' => $college->id, 'slug' => Str::slug($m['en']),
                    'name_en' => $m['en'], 'name_ar' => $m['ar'], 'field_en' => $m['field'][0], 'field_ar' => $m['field'][1],
                    'summary_en' => $m['summary'][0], 'summary_ar' => $m['summary'][1],
                    'overview_en' => $m['overview'][0], 'overview_ar' => $m['overview'][1],
                ]);
                foreach ($m['courses'] as $c) {
                    // Codes, credit hours and the required/elective split are placeholders for the sample catalogue.
                    $major->courses()->create(
                        ['name_en' => $c[0], 'name_ar' => $c[1], 'course_code' => sprintf('SAMPLE-%03d', Course::count() + 1), 'credit_hours' => 3],
                        ['plan_version' => 'sample-1', 'course_category' => in_array($c[0], self::SAMPLE_ELECTIVES, true) ? 'elective' : 'required',
                            'source_reference' => 'Sample record. Not taken from a Kuwait University study plan.'],
                    );
                }
                foreach ($m['skills'] as $s) {
                    $major->skills()->create(['name_en' => $s[0], 'name_ar' => $s[1]]);
                }
                $major->careers()->sync(collect($m['careers'])->map(fn ($slug) => $careers[$slug]->id));

                // College-level rule from KU's published table of aptitude tests and weights.
                KuRule::publishForMajor($major, config('masari.admission.cycle'), $m['rule'], config('masari.sources.0.url'), $admin);

                [$weights, $status, $ev] = $m['riasec'];
                $mapping = new RiasecMapping(array_combine(RiasecMapping::DIMS, $weights) + [
                    'major_id' => $major->id, 'status' => $status, 'evidence_en' => $ev[0], 'evidence_ar' => $ev[1],
                    'generated_by' => 'sample-proposal',
                ]);
                if ($status === 'approved') {
                    $mapping->reviewed_by = $admin->id;
                    $mapping->reviewed_at = now()->subDays(rand(2, 20));
                }
                $mapping->save();
            }
        }

        // Sample tags linking majors to school subjects and interest areas (used by Quick Discovery).
        foreach ([
            'computer-science' => [['Mathematics', 'Computer studies', 'Physics'], ['Technology', 'Science and research']],
            'mathematics' => [['Mathematics', 'Physics'], ['Science and research', 'Education']],
            'computer-engineering' => [['Mathematics', 'Physics', 'Computer studies'], ['Technology', 'Engineering and building']],
            'civil-engineering' => [['Mathematics', 'Physics'], ['Engineering and building', 'Design']],
            'accounting' => [['Mathematics', 'Economics'], ['Business']],
            'finance' => [['Mathematics', 'Economics'], ['Business']],
            'english-language-and-literature' => [['English', 'Arabic', 'History'], ['Languages', 'Education']],
            'mass-communication' => [['Arabic', 'English', 'Art'], ['Media', 'Languages']],
            'psychology' => [['Biology'], ['Health', 'Education', 'Law and society']],
            'law' => [['Arabic', 'History', 'Islamic studies'], ['Law and society']],
        ] as $slug => [$subjects, $interests]) {
            Major::where('slug', $slug)->update(['related_subjects' => json_encode($subjects), 'related_interests' => json_encode($interests)]);
        }

        $kuStudent = User::create(['name' => 'Fahad Al-Mutairi', 'first_name' => 'Fahad', 'last_name' => 'Al-Mutairi', 'email' => 'ku@masari.test', 'password' => env('DEMO_STUDENT_PASSWORD', Str::random(24))]);
        $kuStudent->update(['education_stage' => 'ku', 'enrolled_major_id' => Major::where('slug', 'mathematics')->value('id'), 'onboarded_at' => now()]);

        // ── KU data-update queue ─────────────────────────────────────────────
        DataUpdate::create([
            'title_en' => 'Admission guide import, 2026/2027 cycle', 'title_ar' => 'استيراد دليل القبول لدورة 2026/2027',
            'source' => 'KU admission guide (PDF)', 'file_ref' => 'storage/ku-updates/admission-guide-2026.pdf',
            'changes' => [
                ['entity' => 'College of Pharmacy', 'field' => 'Admission rule', 'old' => 'None', 'new' => 'High school 70%, English 15%, Mathematics 15%; 80% or higher in high school'],
                ['entity' => 'College of Architecture', 'field' => 'Admission rule', 'old' => 'None', 'new' => 'High school 70%, English 15%, Mathematics 15%'],
            ],
        ]);
        DataUpdate::create([
            'title_en' => 'College of Science course list', 'title_ar' => 'قائمة مقررات كلية العلوم',
            'source' => 'College of Science study plan (PDF)', 'file_ref' => 'storage/ku-updates/science-study-plan.pdf',
            'changes' => [
                ['entity' => 'Mathematics', 'field' => 'Courses', 'old' => '5 courses', 'new' => '7 courses'],
            ],
        ]);
        $done = DataUpdate::create([
            'title_en' => 'Career links for business majors', 'title_ar' => 'ربط المهن بتخصصات العلوم الإدارية',
            'source' => 'Manual entry by the team', 'file_ref' => null,
            'changes' => [
                ['entity' => 'Finance', 'field' => 'Related careers', 'old' => '1 career', 'new' => '2 careers'],
            ],
            'status' => 'approved',
        ]);
        $done->forceFill(['reviewed_by' => $admin->id, 'reviewed_at' => now()->subDays(3)])->save();

        // Interest tags and their links to majors: what the recommendations are ranked from.
        $this->call(ActivityTagSeeder::class);
        $this->call(AdminSampleSeeder::class);
    }

    private function careers(): array
    {
        // slug => [title en, ar, category en, ar, overview en, ar, responsibilities en, ar, skills en, ar]
        return [
            'software-developer' => ['Software Developer', 'مطوّر برمجيات', 'Technology', 'التقنية',
                'Designs, writes and maintains the programs that run on phones, websites and company systems.',
                'يصمم ويكتب ويصون البرامج التي تعمل على الهواتف والمواقع وأنظمة الشركات.',
                ['Write and test code', 'Fix defects reported by users', 'Review code written by teammates', 'Plan features with designers and clients'],
                ['كتابة الشيفرة واختبارها', 'إصلاح الأعطال التي يبلّغ عنها المستخدمون', 'مراجعة شيفرة الزملاء', 'تخطيط الخصائص مع المصممين والعملاء'],
                ['Programming', 'Problem solving', 'Teamwork', 'Attention to detail'],
                ['البرمجة', 'حل المشكلات', 'العمل الجماعي', 'الانتباه للتفاصيل']],
            'data-analyst' => ['Data Analyst', 'محلل بيانات', 'Technology', 'التقنية',
                'Collects and studies data so an organisation can answer questions and make decisions.',
                'يجمع البيانات ويدرسها لتتمكن المؤسسة من الإجابة عن أسئلتها واتخاذ قراراتها.',
                ['Clean and organise data sets', 'Build reports and charts', 'Explain findings to non-specialists'],
                ['تنظيف مجموعات البيانات وتنظيمها', 'إعداد التقارير والرسوم البيانية', 'شرح النتائج لغير المتخصصين'],
                ['Statistics', 'Spreadsheets and databases', 'Clear writing'],
                ['الإحصاء', 'الجداول وقواعد البيانات', 'الكتابة الواضحة']],
            'network-engineer' => ['Network Engineer', 'مهندس شبكات', 'Technology', 'التقنية',
                'Builds and looks after the networks that connect computers, offices and data centres.',
                'يبني ويصون الشبكات التي تربط الحواسيب والمكاتب ومراكز البيانات.',
                ['Install and configure network equipment', 'Monitor performance and security', 'Resolve connection faults'],
                ['تركيب معدات الشبكة وضبطها', 'مراقبة الأداء والأمان', 'معالجة أعطال الاتصال'],
                ['Networking', 'Hardware knowledge', 'Troubleshooting'],
                ['الشبكات', 'معرفة العتاد', 'تشخيص الأعطال']],
            'civil-engineer' => ['Civil Engineer', 'مهندس مدني', 'Engineering', 'الهندسة',
                'Plans and supervises the building of roads, bridges, buildings and water systems.',
                'يخطط ويشرف على إنشاء الطرق والجسور والمباني وأنظمة المياه.',
                ['Prepare structural designs', 'Visit and inspect sites', 'Estimate materials and cost'],
                ['إعداد التصاميم الإنشائية', 'زيارة المواقع وفحصها', 'تقدير المواد والتكلفة'],
                ['Mathematics', 'Technical drawing', 'Project planning'],
                ['الرياضيات', 'الرسم الهندسي', 'تخطيط المشاريع']],
            'accountant' => ['Accountant', 'محاسب', 'Business', 'الأعمال',
                'Records and checks the financial transactions of a company or a public body.',
                'يسجل ويدقق المعاملات المالية لشركة أو جهة حكومية.',
                ['Prepare financial statements', 'Reconcile accounts', 'Support audits'],
                ['إعداد القوائم المالية', 'مطابقة الحسابات', 'دعم أعمال التدقيق'],
                ['Accuracy with numbers', 'Accounting standards', 'Spreadsheets'],
                ['الدقة في الأرقام', 'المعايير المحاسبية', 'الجداول الإلكترونية']],
            'financial-analyst' => ['Financial Analyst', 'محلل مالي', 'Business', 'الأعمال',
                'Studies financial information to advise on investments, budgets and business plans.',
                'يدرس المعلومات المالية لتقديم المشورة في الاستثمار والميزانيات وخطط العمل.',
                ['Build financial models', 'Follow markets and company results', 'Write recommendations for managers'],
                ['بناء النماذج المالية', 'متابعة الأسواق ونتائج الشركات', 'كتابة التوصيات للإدارة'],
                ['Financial analysis', 'Statistics', 'Presentation'],
                ['التحليل المالي', 'الإحصاء', 'العرض والتقديم']],
            'teacher' => ['Teacher', 'معلّم', 'Education', 'التعليم',
                'Plans lessons and teaches a subject to school students.',
                'يخطط الدروس ويدرّس مادة لطلبة المدارس.',
                ['Prepare and deliver lessons', 'Assess student work', 'Meet parents and colleagues'],
                ['تحضير الدروس وتقديمها', 'تقييم أعمال الطلبة', 'لقاء أولياء الأمور والزملاء'],
                ['Subject knowledge', 'Communication', 'Patience'],
                ['الإلمام بالمادة', 'التواصل', 'الصبر']],
            'translator' => ['Translator', 'مترجم', 'Languages and media', 'اللغات والإعلام',
                'Carries written text from one language into another while keeping its meaning and tone.',
                'ينقل النصوص المكتوبة من لغة إلى أخرى مع الحفاظ على المعنى والأسلوب.',
                ['Translate documents', 'Research terminology', 'Edit and proofread'],
                ['ترجمة المستندات', 'البحث في المصطلحات', 'التحرير والتدقيق'],
                ['Two languages at a high level', 'Writing', 'Research'],
                ['إتقان لغتين', 'الكتابة', 'البحث']],
            'journalist' => ['Journalist', 'صحفي', 'Languages and media', 'اللغات والإعلام',
                'Researches events and reports them in writing, audio or video.',
                'يبحث في الأحداث وينقلها كتابةً أو صوتاً أو صورة.',
                ['Interview sources', 'Check facts', 'Write and edit reports'],
                ['مقابلة المصادر', 'التحقق من المعلومات', 'كتابة التقارير وتحريرها'],
                ['Writing', 'Curiosity', 'Working to deadlines'],
                ['الكتابة', 'الفضول', 'الالتزام بالمواعيد']],
            'school-counsellor' => ['School Counsellor', 'مرشد طلابي', 'Education', 'التعليم',
                'Supports students with study, personal and career questions.',
                'يدعم الطلبة في شؤونهم الدراسية والشخصية والمهنية.',
                ['Meet students one to one', 'Run guidance sessions', 'Work with teachers and families'],
                ['لقاء الطلبة فردياً', 'تنظيم جلسات إرشادية', 'العمل مع المعلمين والأسر'],
                ['Listening', 'Empathy', 'Confidentiality'],
                ['الإصغاء', 'التعاطف', 'حفظ السرية']],
            'legal-adviser' => ['Legal Adviser', 'مستشار قانوني', 'Law', 'القانون',
                'Advises organisations and people on what the law allows and requires.',
                'يقدم المشورة للمؤسسات والأفراد حول ما يجيزه القانون وما يوجبه.',
                ['Review contracts', 'Research laws and rulings', 'Draft legal opinions'],
                ['مراجعة العقود', 'البحث في القوانين والأحكام', 'صياغة الآراء القانونية'],
                ['Legal reasoning', 'Precise writing', 'Negotiation'],
                ['الاستدلال القانوني', 'الكتابة الدقيقة', 'التفاوض']],
        ];
    }

    private function colleges(): array
    {
        // Weights as published by Kuwait University for 2026/2027.
        $noAverage = ['Admission is by high-school percentage. Aptitude tests are for placement only.', 'القبول حسب نسبة الثانوية. اختبارات القدرات لتحديد المستوى فقط.'];
        $sci = ['weights' => ['school' => 1.0], 'placement_tests' => ['english', 'math', 'chemistry', 'arabic'], 'notes_en' => $noAverage[0], 'notes_ar' => $noAverage[1]];
        $law = ['weights' => ['school' => 1.0], 'notes_en' => 'Admission is by high-school percentage. No aptitude test is required.', 'notes_ar' => 'القبول حسب نسبة الثانوية. لا يشترط اختبار قدرات.'];
        $eng = ['weights' => ['school' => 0.65, 'english' => 0.15, 'math' => 0.20], 'min_school' => 80.0, 'placement_tests' => ['chemistry']];
        $bus = ['weights' => ['school' => 0.70, 'english' => 0.15, 'math' => 0.15], 'min_tests' => ['english' => 40]];
        $artEnglish = ['weights' => ['school' => 0.85, 'english' => 0.15]];
        $art = ['weights' => ['school' => 0.85, 'arabic' => 0.15]];
        $soc = ['weights' => ['school' => 0.90, 'arabic' => 0.10]];

        return [
            ['en' => 'College of Science', 'ar' => 'كلية العلوم',
                'd_en' => 'Mathematics, computing and the natural sciences.', 'd_ar' => 'الرياضيات والحاسوب والعلوم الطبيعية.',
                'majors' => [
                    ['en' => 'Computer Science', 'ar' => 'علوم الحاسوب', 'field' => ['Computing', 'الحاسوب'],
                        'summary' => ['How software is designed, built and made reliable.', 'كيف تُصمَّم البرمجيات وتُبنى وتصبح موثوقة.'],
                        'overview' => ['Students learn to program, to reason about algorithms and data, and to build complete software systems. The programme mixes theory with project work.',
                            'يتعلم الطلبة البرمجة والتفكير في الخوارزميات والبيانات وبناء أنظمة برمجية متكاملة. يجمع البرنامج بين النظرية والمشاريع العملية.'],
                        'courses' => [['Programming Fundamentals', 'أساسيات البرمجة'], ['Data Structures', 'تراكيب البيانات'], ['Algorithms', 'الخوارزميات'], ['Database Systems', 'نظم قواعد البيانات'], ['Operating Systems', 'نظم التشغيل'], ['Software Engineering', 'هندسة البرمجيات']],
                        'skills' => [['Programming', 'البرمجة'], ['Logical thinking', 'التفكير المنطقي'], ['Working in a project team', 'العمل ضمن فريق مشروع']],
                        'careers' => ['software-developer', 'data-analyst', 'network-engineer'], 'rule' => $sci,
                        'riasec' => [[40, 90, 30, 20, 35, 70], 'approved', ['Courses centre on analysis and problem solving (Investigative) and on structured, rule-based work (Conventional).', 'تركز المقررات على التحليل وحل المشكلات (بحثي) وعلى العمل المنظم وفق قواعد (تقليدي).']]],
                    ['en' => 'Mathematics', 'ar' => 'الرياضيات', 'field' => ['Mathematical sciences', 'العلوم الرياضية'],
                        'summary' => ['Pure and applied mathematics, from calculus to statistics.', 'الرياضيات البحتة والتطبيقية، من التفاضل إلى الإحصاء.'],
                        'overview' => ['The programme builds rigorous reasoning and the ability to model real problems with mathematics.',
                            'يبني البرنامج قدرة على الاستدلال الدقيق وعلى تمثيل المشكلات الواقعية رياضياً.'],
                        'courses' => [['Calculus', 'التفاضل والتكامل'], ['Linear Algebra', 'الجبر الخطي'], ['Probability and Statistics', 'الاحتمالات والإحصاء'], ['Differential Equations', 'المعادلات التفاضلية'], ['Numerical Analysis', 'التحليل العددي']],
                        'skills' => [['Abstract reasoning', 'الاستدلال المجرد'], ['Modelling', 'النمذجة'], ['Precision', 'الدقة']],
                        'careers' => ['data-analyst', 'teacher', 'financial-analyst'], 'rule' => $sci,
                        'riasec' => [[20, 95, 25, 25, 15, 65], 'approved', ['Content is dominated by proof and analysis (Investigative).', 'يغلب على المحتوى البرهان والتحليل (بحثي).']]],
                ]],
            ['en' => 'College of Engineering and Petroleum', 'ar' => 'كلية الهندسة والبترول',
                'd_en' => 'Engineering disciplines and applied technology.', 'd_ar' => 'التخصصات الهندسية والتقنية التطبيقية.',
                'majors' => [
                    ['en' => 'Computer Engineering', 'ar' => 'هندسة الكمبيوتر', 'field' => ['Engineering', 'الهندسة'],
                        'summary' => ['Where hardware and software meet: processors, networks and embedded systems.', 'التقاء العتاد بالبرمجيات: المعالجات والشبكات والأنظمة المدمجة.'],
                        'overview' => ['Students study digital circuits, computer architecture and networks alongside programming, and design working devices in the laboratory.',
                            'يدرس الطلبة الدوائر الرقمية ومعمارية الحاسوب والشبكات مع البرمجة، ويصممون أجهزة تعمل في المختبر.'],
                        'courses' => [['Digital Logic Design', 'تصميم المنطق الرقمي'], ['Computer Architecture', 'معمارية الحاسوب'], ['Computer Networks', 'شبكات الحاسوب'], ['Embedded Systems', 'الأنظمة المدمجة'], ['Electric Circuits', 'الدوائر الكهربائية']],
                        'skills' => [['Hardware design', 'تصميم العتاد'], ['Programming', 'البرمجة'], ['Laboratory work', 'العمل المخبري']],
                        'careers' => ['network-engineer', 'software-developer'], 'rule' => $eng,
                        'riasec' => [[75, 85, 20, 15, 30, 55], 'approved', ['Laboratory and hardware work (Realistic) combined with analysis (Investigative).', 'عمل مخبري وعتاد (واقعي) مع التحليل (بحثي).']]],
                    ['en' => 'Civil Engineering', 'ar' => 'الهندسة المدنية', 'field' => ['Engineering', 'الهندسة'],
                        'summary' => ['Designing and building structures, roads and water systems.', 'تصميم وإنشاء المباني والطرق وأنظمة المياه.'],
                        'overview' => ['The programme covers structures, materials, soil and transport, with site visits and design projects.',
                            'يغطي البرنامج الإنشاءات والمواد والتربة والنقل، مع زيارات ميدانية ومشاريع تصميم.'],
                        'courses' => [['Statics', 'الاستاتيكا'], ['Structural Analysis', 'تحليل الإنشاءات'], ['Soil Mechanics', 'ميكانيكا التربة'], ['Surveying', 'المساحة'], ['Construction Management', 'إدارة التشييد']],
                        'skills' => [['Technical drawing', 'الرسم الهندسي'], ['Site supervision', 'الإشراف الميداني'], ['Estimating', 'التقدير']],
                        'careers' => ['civil-engineer'], 'rule' => $eng,
                        'riasec' => [[85, 65, 30, 20, 40, 50], 'pending', ['Field and construction work points to Realistic; design calculations to Investigative.', 'العمل الميداني والتشييد يشير إلى الواقعي، وحسابات التصميم إلى البحثي.']]],
                ]],
            ['en' => 'College of Business Administration', 'ar' => 'كلية العلوم الإدارية',
                'd_en' => 'Accounting, finance, management and related fields.', 'd_ar' => 'المحاسبة والتمويل والإدارة وما يتصل بها.',
                'majors' => [
                    ['en' => 'Accounting', 'ar' => 'المحاسبة', 'field' => ['Business', 'الأعمال'],
                        'summary' => ['Recording, reporting and auditing financial information.', 'تسجيل المعلومات المالية وإعداد تقاريرها وتدقيقها.'],
                        'overview' => ['Students learn how organisations record transactions, prepare statements and are audited.',
                            'يتعلم الطلبة كيف تسجل المؤسسات معاملاتها وتعد قوائمها وكيف تُدقَّق.'],
                        'courses' => [['Financial Accounting', 'المحاسبة المالية'], ['Cost Accounting', 'محاسبة التكاليف'], ['Auditing', 'التدقيق'], ['Taxation', 'الضرائب'], ['Business Law', 'القانون التجاري']],
                        'skills' => [['Accuracy', 'الدقة'], ['Financial reporting', 'إعداد التقارير المالية'], ['Ethics', 'الأخلاقيات المهنية']],
                        'careers' => ['accountant', 'financial-analyst'], 'rule' => $bus,
                        'riasec' => [[10, 40, 10, 25, 55, 95], 'approved', ['Detailed, standards-based record keeping is strongly Conventional.', 'مسك الدفاتر التفصيلي وفق المعايير تقليدي بدرجة عالية.']]],
                    ['en' => 'Finance', 'ar' => 'التمويل', 'field' => ['Business', 'الأعمال'],
                        'summary' => ['How money is raised, invested and managed.', 'كيف تُجمع الأموال وتُستثمر وتُدار.'],
                        'overview' => ['The programme covers corporate finance, investments, banking and financial markets.',
                            'يغطي البرنامج تمويل الشركات والاستثمار والمصارف والأسواق المالية.'],
                        'courses' => [['Corporate Finance', 'تمويل الشركات'], ['Investments', 'الاستثمار'], ['Financial Markets', 'الأسواق المالية'], ['Banking', 'المصارف'], ['Business Statistics', 'الإحصاء للأعمال']],
                        'skills' => [['Financial analysis', 'التحليل المالي'], ['Decision making', 'اتخاذ القرار'], ['Presentation', 'العرض والتقديم']],
                        'careers' => ['financial-analyst', 'accountant'], 'rule' => $bus,
                        'riasec' => [[10, 55, 10, 20, 80, 80], 'approved', ['Investment decisions (Enterprising) rest on structured quantitative work (Conventional).', 'قرارات الاستثمار (مبادر) تقوم على عمل كمي منظم (تقليدي).']]],
                ]],
            ['en' => 'College of Arts', 'ar' => 'كلية الآداب',
                'd_en' => 'Languages, literature, media and the humanities.', 'd_ar' => 'اللغات والآداب والإعلام والعلوم الإنسانية.',
                'majors' => [
                    ['en' => 'English Language and Literature', 'ar' => 'اللغة الإنجليزية وآدابها', 'field' => ['Languages', 'اللغات'],
                        'summary' => ['The English language, its literature and translation.', 'اللغة الإنجليزية وآدابها والترجمة.'],
                        'overview' => ['Students study linguistics, literature from several periods and translation between English and Arabic.',
                            'يدرس الطلبة اللسانيات والأدب من عصور متعددة والترجمة بين الإنجليزية والعربية.'],
                        'courses' => [['Introduction to Linguistics', 'مدخل إلى اللسانيات'], ['English Literature', 'الأدب الإنجليزي'], ['Translation', 'الترجمة'], ['Academic Writing', 'الكتابة الأكاديمية']],
                        'skills' => [['Writing', 'الكتابة'], ['Critical reading', 'القراءة النقدية'], ['Translation', 'الترجمة']],
                        'careers' => ['translator', 'teacher', 'journalist'], 'rule' => $artEnglish,
                        'riasec' => [[5, 45, 85, 60, 25, 20], 'approved', ['Literature and writing are Artistic; teaching routes add Social.', 'الأدب والكتابة فنيان، ومسارات التدريس تضيف الجانب الاجتماعي.']]],
                    ['en' => 'Mass Communication', 'ar' => 'الإعلام', 'field' => ['Media', 'الإعلام'],
                        'summary' => ['Journalism, broadcasting and public relations.', 'الصحافة والإذاعة والتلفزيون والعلاقات العامة.'],
                        'overview' => ['The programme covers news writing, media production, communication theory and public relations.',
                            'يغطي البرنامج الكتابة الصحفية والإنتاج الإعلامي ونظريات الاتصال والعلاقات العامة.'],
                        'courses' => [['News Writing', 'الكتابة الصحفية'], ['Media Production', 'الإنتاج الإعلامي'], ['Public Relations', 'العلاقات العامة'], ['Media Ethics', 'أخلاقيات الإعلام']],
                        'skills' => [['Storytelling', 'السرد'], ['Interviewing', 'إجراء المقابلات'], ['Working to deadlines', 'الالتزام بالمواعيد']],
                        'careers' => ['journalist', 'translator'], 'rule' => $art,
                        'riasec' => [[15, 35, 80, 55, 70, 25], 'pending', ['Content creation is Artistic; public relations adds Enterprising.', 'صناعة المحتوى فنية، والعلاقات العامة تضيف جانب المبادرة.']]],
                ]],
            ['en' => 'College of Social Sciences', 'ar' => 'كلية العلوم الاجتماعية',
                'd_en' => 'The study of people, behaviour and society.', 'd_ar' => 'دراسة الإنسان والسلوك والمجتمع.',
                'majors' => [
                    ['en' => 'Psychology', 'ar' => 'علم النفس', 'field' => ['Social sciences', 'العلوم الاجتماعية'],
                        'summary' => ['How people think, feel, learn and behave.', 'كيف يفكر الناس ويشعرون ويتعلمون ويتصرفون.'],
                        'overview' => ['Students study development, cognition, research methods and counselling foundations.',
                            'يدرس الطلبة النمو والمعرفة ومناهج البحث وأسس الإرشاد.'],
                        'courses' => [['General Psychology', 'علم النفس العام'], ['Developmental Psychology', 'علم نفس النمو'], ['Research Methods', 'مناهج البحث'], ['Counselling Foundations', 'أسس الإرشاد']],
                        'skills' => [['Listening', 'الإصغاء'], ['Research', 'البحث'], ['Empathy', 'التعاطف']],
                        'careers' => ['school-counsellor', 'teacher'], 'rule' => $soc,
                        'riasec' => [[10, 75, 35, 90, 30, 30], 'pending', ['Helping and counselling content is Social; research methods are Investigative.', 'محتوى المساعدة والإرشاد اجتماعي، ومناهج البحث بحثية.']]],
                ]],
            ['en' => 'College of Law', 'ar' => 'كلية الحقوق',
                'd_en' => 'Kuwaiti and comparative law.', 'd_ar' => 'القانون الكويتي والقانون المقارن.',
                'majors' => [
                    ['en' => 'Law', 'ar' => 'الحقوق', 'field' => ['Law', 'القانون'],
                        'summary' => ['The rules that govern people, companies and the state.', 'القواعد التي تنظم الأفراد والشركات والدولة.'],
                        'overview' => ['Students study civil, criminal, commercial and constitutional law and practise legal writing and argument.',
                            'يدرس الطلبة القانون المدني والجزائي والتجاري والدستوري ويتدربون على الصياغة والمرافعة.'],
                        'courses' => [['Introduction to Law', 'المدخل إلى القانون'], ['Civil Law', 'القانون المدني'], ['Criminal Law', 'القانون الجزائي'], ['Commercial Law', 'القانون التجاري'], ['Constitutional Law', 'القانون الدستوري']],
                        'skills' => [['Legal reasoning', 'الاستدلال القانوني'], ['Argument', 'المحاججة'], ['Precise writing', 'الكتابة الدقيقة']],
                        'careers' => ['legal-adviser'], 'rule' => $law,
                        'riasec' => [[5, 55, 25, 55, 80, 60], 'pending', ['Advocacy and negotiation are Enterprising; statute work is Conventional.', 'المرافعة والتفاوض من جانب المبادرة، والعمل بالنصوص تقليدي.']]],
                ]],
        ];
    }
}
