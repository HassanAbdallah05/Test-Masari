<?php

namespace Database\Seeders;

use App\Models\ActivityTag;
use App\Models\Course;
use App\Models\Major;
use App\Models\MajorTagLink;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample activity tags and their links to majors. These are demonstration records written by the
 * team, not taken from a Kuwait University study plan; each is marked as a sample and names the
 * sample course that supports it.
 */
class ActivityTagSeeder extends Seeder
{
    /**
     * Tag => [Arabic name, keywords, [[major slug, course name], ...]]. Whether a course is required
     * or elective comes from its place in the major's study plan.
     *
     * @var array<string,array{0:string,1:array<int,string>,2:array<int,array{0:string,1:string}>}>
     */
    private const TAGS = [
        'Programming' => ['البرمجة', ['programming', 'program', 'coding', 'code', 'software', 'apps', 'websites', 'games', 'برمجة', 'البرمجة', 'تطبيقات', 'مواقع', 'ألعاب'],
            [['computer-science', 'Programming Fundamentals'], ['computer-science', 'Software Engineering'], ['computer-engineering', 'Embedded Systems']]],
        'Data analysis' => ['تحليل البيانات', ['data', 'statistics', 'analysing', 'analyzing', 'analysis', 'charts', 'بيانات', 'البيانات', 'إحصاء', 'الإحصاء', 'تحليل'],
            [['mathematics', 'Probability and Statistics'], ['computer-science', 'Database Systems'], ['finance', 'Business Statistics'], ['psychology', 'Research Methods']]],
        'Mathematics' => ['الرياضيات', ['math', 'maths', 'mathematics', 'numbers', 'equations', 'calculus', 'algebra', 'puzzles', 'رياضيات', 'الرياضيات', 'أرقام', 'معادلات', 'ألغاز'],
            [['mathematics', 'Calculus'], ['mathematics', 'Linear Algebra'], ['computer-science', 'Algorithms'], ['civil-engineering', 'Statics']]],
        'Electronics' => ['الإلكترونيات', ['electronics', 'hardware', 'circuits', 'robots', 'robotics', 'devices', 'إلكترونيات', 'الإلكترونيات', 'دوائر', 'روبوت', 'روبوتات', 'أجهزة'],
            [['computer-engineering', 'Electric Circuits'], ['computer-engineering', 'Digital Logic Design']]],
        'Networks and security' => ['الشبكات والأمن', ['networks', 'networking', 'internet', 'cybersecurity', 'security', 'hacking', 'شبكات', 'الشبكات', 'أمن', 'اختراق'],
            [['computer-engineering', 'Computer Networks'], ['computer-science', 'Operating Systems']]],
        'Building and construction' => ['البناء والإنشاء', ['buildings', 'construction', 'bridges', 'structures', 'roads', 'بناء', 'البناء', 'مباني', 'جسور', 'إنشاء', 'طرق'],
            [['civil-engineering', 'Structural Analysis'], ['civil-engineering', 'Construction Management']]],
        'Money and investing' => ['المال والاستثمار', ['money', 'investing', 'investment', 'investments', 'stocks', 'banks', 'banking', 'markets', 'مال', 'المال', 'استثمار', 'الاستثمار', 'أسهم', 'بنوك'],
            [['finance', 'Investments'], ['finance', 'Banking'], ['accounting', 'Financial Accounting']]],
        'Business' => ['الأعمال', ['business', 'management', 'managing', 'company', 'companies', 'entrepreneurship', 'trade', 'selling', 'أعمال', 'الأعمال', 'إدارة', 'تجارة', 'شركة', 'شركات'],
            [['finance', 'Corporate Finance'], ['accounting', 'Business Law'], ['civil-engineering', 'Construction Management']]],
        'Accounting' => ['المحاسبة', ['accounting', 'budgets', 'budgeting', 'auditing', 'bookkeeping', 'taxes', 'محاسبة', 'المحاسبة', 'ميزانية', 'تدقيق', 'ضرائب'],
            [['accounting', 'Auditing'], ['accounting', 'Cost Accounting']]],
        'Writing' => ['الكتابة', ['writing', 'write', 'stories', 'essays', 'articles', 'كتابة', 'الكتابة', 'قصص', 'مقالات'],
            [['english-language-and-literature', 'Academic Writing'], ['mass-communication', 'News Writing']]],
        'Languages and translation' => ['اللغات والترجمة', ['languages', 'language', 'translation', 'translating', 'linguistics', 'لغات', 'اللغات', 'ترجمة', 'الترجمة'],
            [['english-language-and-literature', 'Translation'], ['english-language-and-literature', 'Introduction to Linguistics']]],
        'Reading and literature' => ['القراءة والأدب', ['reading', 'literature', 'novels', 'poetry', 'books', 'قراءة', 'القراءة', 'أدب', 'الأدب', 'روايات', 'شعر', 'كتب'],
            [['english-language-and-literature', 'English Literature']]],
        'Media and content' => ['الإعلام وصناعة المحتوى', ['media', 'video', 'videos', 'filming', 'photography', 'journalism', 'content', 'podcast', 'إعلام', 'الإعلام', 'تصوير', 'صحافة', 'محتوى', 'فيديو'],
            [['mass-communication', 'Media Production'], ['mass-communication', 'Public Relations']]],
        'Understanding people' => ['فهم الناس', ['people', 'behaviour', 'behavior', 'mind', 'psychology', 'counselling', 'counseling', 'listening', 'helping', 'الناس', 'سلوك', 'السلوك', 'النفس', 'مساعدة'],
            [['psychology', 'General Psychology'], ['psychology', 'Counselling Foundations'], ['mass-communication', 'Public Relations']]],
        'Law and justice' => ['القانون والعدالة', ['law', 'laws', 'justice', 'rights', 'court', 'debate', 'debating', 'قانون', 'القانون', 'عدالة', 'حقوق', 'محاماة', 'نقاش'],
            [['law', 'Introduction to Law'], ['law', 'Constitutional Law'], ['accounting', 'Business Law']]],
        'Research and experiments' => ['البحث والتجارب', ['research', 'experiments', 'experiment', 'discovering', 'investigating', 'بحث', 'البحث', 'تجارب', 'التجارب'],
            [['psychology', 'Research Methods'], ['mathematics', 'Numerical Analysis']]],
    ];

    public function run(): void
    {
        $admin = User::where('role', 'admin')->first();
        $majors = Major::pluck('id', 'slug');

        foreach (self::TAGS as $name => [$arabic, $keywords, $links]) {
            $tag = ActivityTag::create(['tag_name' => $name, 'name_ar' => $arabic, 'keywords' => $keywords, 'status' => 'active', 'added_reason' => 'Sample vocabulary for the demonstration.']);
            foreach (collect($links)->groupBy(0) as $slug => $courses) {
                $this->link($tag, $majors[$slug] ?? null, $courses->pluck(1)->all(), 'approved', $admin);
            }
        }

        // One tag and one link still waiting for an administrator, so the review screen has something to show.
        $pending = ActivityTag::create(['tag_name' => 'Teaching', 'name_ar' => 'التدريس', 'keywords' => ['teaching', 'teach', 'tutoring', 'تدريس', 'التدريس', 'تعليم'],
            'status' => 'pending', 'added_reason' => 'Suggested because a student mentioned it and no tag matched.']);
        $this->link($pending, $majors['psychology'] ?? null, ['Developmental Psychology'], 'pending', null);
    }

    /**
     * Links a major to a tag, with the named courses of that major's plan as the evidence.
     *
     * @param  array<int,string>  $courseNames
     */
    private function link(ActivityTag $tag, ?int $majorId, array $courseNames, string $status, ?User $admin): void
    {
        $evidence = $majorId ? Major::find($majorId)->courses()->whereIn('name_en', $courseNames)->get()->map(fn (Course $course) => [
            'course_id' => $course->id, 'course_code' => $course->course_code, 'name_en' => $course->name_en, 'name_ar' => $course->name_ar,
            'category' => $course->pivot->course_category, 'source' => $course->pivot->source_reference, 'is_sample' => true,
        ])->all() : [];
        if (! $evidence) {
            return;
        }
        MajorTagLink::create([
            'major_id' => $majorId, 'tag_id' => $tag->id, 'catalog_version' => 1, 'review_status' => $status,
            'approved_at' => $status === 'approved' ? now() : null, 'approved_by_user_id' => $status === 'approved' ? $admin?->id : null,
            'supporting_course_evidence' => $evidence,
        ]);
    }
}
