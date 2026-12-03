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
     * Tag => [Arabic name, keywords, [[major slug, course name, required|elective], ...]].
     *
     * @var array<string,array{0:string,1:array<int,string>,2:array<int,array{0:string,1:string,2:string}>}>
     */
    private const TAGS = [
        'Programming' => ['البرمجة', ['programming', 'program', 'coding', 'code', 'software', 'apps', 'websites', 'games', 'برمجة', 'البرمجة', 'تطبيقات', 'مواقع', 'ألعاب'],
            [['computer-science', 'Programming Fundamentals', 'required'], ['computer-science', 'Software Engineering', 'required'], ['computer-engineering', 'Embedded Systems', 'elective']]],
        'Data analysis' => ['تحليل البيانات', ['data', 'statistics', 'analysing', 'analyzing', 'analysis', 'charts', 'بيانات', 'البيانات', 'إحصاء', 'الإحصاء', 'تحليل'],
            [['mathematics', 'Probability and Statistics', 'required'], ['computer-science', 'Database Systems', 'required'], ['finance', 'Business Statistics', 'required'], ['psychology', 'Research Methods', 'elective']]],
        'Mathematics' => ['الرياضيات', ['math', 'maths', 'mathematics', 'numbers', 'equations', 'calculus', 'algebra', 'puzzles', 'رياضيات', 'الرياضيات', 'أرقام', 'معادلات', 'ألغاز'],
            [['mathematics', 'Calculus', 'required'], ['mathematics', 'Linear Algebra', 'required'], ['computer-science', 'Algorithms', 'required'], ['civil-engineering', 'Statics', 'elective']]],
        'Electronics' => ['الإلكترونيات', ['electronics', 'hardware', 'circuits', 'robots', 'robotics', 'devices', 'إلكترونيات', 'الإلكترونيات', 'دوائر', 'روبوت', 'روبوتات', 'أجهزة'],
            [['computer-engineering', 'Electric Circuits', 'required'], ['computer-engineering', 'Digital Logic Design', 'required']]],
        'Networks and security' => ['الشبكات والأمن', ['networks', 'networking', 'internet', 'cybersecurity', 'security', 'hacking', 'شبكات', 'الشبكات', 'أمن', 'اختراق'],
            [['computer-engineering', 'Computer Networks', 'required'], ['computer-science', 'Operating Systems', 'elective']]],
        'Building and construction' => ['البناء والإنشاء', ['buildings', 'construction', 'bridges', 'structures', 'roads', 'بناء', 'البناء', 'مباني', 'جسور', 'إنشاء', 'طرق'],
            [['civil-engineering', 'Structural Analysis', 'required'], ['civil-engineering', 'Construction Management', 'required']]],
        'Money and investing' => ['المال والاستثمار', ['money', 'investing', 'investment', 'investments', 'stocks', 'banks', 'banking', 'markets', 'مال', 'المال', 'استثمار', 'الاستثمار', 'أسهم', 'بنوك'],
            [['finance', 'Investments', 'required'], ['finance', 'Banking', 'required'], ['accounting', 'Financial Accounting', 'required']]],
        'Business' => ['الأعمال', ['business', 'management', 'managing', 'company', 'companies', 'entrepreneurship', 'trade', 'selling', 'أعمال', 'الأعمال', 'إدارة', 'تجارة', 'شركة', 'شركات'],
            [['finance', 'Corporate Finance', 'required'], ['accounting', 'Business Law', 'elective'], ['civil-engineering', 'Construction Management', 'elective']]],
        'Accounting' => ['المحاسبة', ['accounting', 'budgets', 'budgeting', 'auditing', 'bookkeeping', 'taxes', 'محاسبة', 'المحاسبة', 'ميزانية', 'تدقيق', 'ضرائب'],
            [['accounting', 'Auditing', 'required'], ['accounting', 'Cost Accounting', 'required']]],
        'Writing' => ['الكتابة', ['writing', 'write', 'stories', 'essays', 'articles', 'كتابة', 'الكتابة', 'قصص', 'مقالات'],
            [['english-language-and-literature', 'Academic Writing', 'required'], ['mass-communication', 'News Writing', 'required']]],
        'Languages and translation' => ['اللغات والترجمة', ['languages', 'language', 'translation', 'translating', 'linguistics', 'لغات', 'اللغات', 'ترجمة', 'الترجمة'],
            [['english-language-and-literature', 'Translation', 'required'], ['english-language-and-literature', 'Introduction to Linguistics', 'required']]],
        'Reading and literature' => ['القراءة والأدب', ['reading', 'literature', 'novels', 'poetry', 'books', 'قراءة', 'القراءة', 'أدب', 'الأدب', 'روايات', 'شعر', 'كتب'],
            [['english-language-and-literature', 'English Literature', 'required']]],
        'Media and content' => ['الإعلام وصناعة المحتوى', ['media', 'video', 'videos', 'filming', 'photography', 'journalism', 'content', 'podcast', 'إعلام', 'الإعلام', 'تصوير', 'صحافة', 'محتوى', 'فيديو'],
            [['mass-communication', 'Media Production', 'required'], ['mass-communication', 'Public Relations', 'elective']]],
        'Understanding people' => ['فهم الناس', ['people', 'behaviour', 'behavior', 'mind', 'psychology', 'counselling', 'counseling', 'listening', 'helping', 'الناس', 'سلوك', 'السلوك', 'النفس', 'مساعدة'],
            [['psychology', 'General Psychology', 'required'], ['psychology', 'Counselling Foundations', 'required'], ['mass-communication', 'Public Relations', 'elective']]],
        'Law and justice' => ['القانون والعدالة', ['law', 'laws', 'justice', 'rights', 'court', 'debate', 'debating', 'قانون', 'القانون', 'عدالة', 'حقوق', 'محاماة', 'نقاش'],
            [['law', 'Introduction to Law', 'required'], ['law', 'Constitutional Law', 'required'], ['accounting', 'Business Law', 'elective']]],
        'Research and experiments' => ['البحث والتجارب', ['research', 'experiments', 'experiment', 'discovering', 'investigating', 'بحث', 'البحث', 'تجارب', 'التجارب'],
            [['psychology', 'Research Methods', 'required'], ['mathematics', 'Numerical Analysis', 'elective']]],
    ];

    public function run(): void
    {
        $admin = User::where('role', 'admin')->first();
        $majors = Major::pluck('id', 'slug');
        $source = 'Sample link written by the Masari team. Not taken from a Kuwait University study plan.';

        foreach (self::TAGS as $name => [$arabic, $keywords, $links]) {
            $tag = ActivityTag::create(['name_en' => $name, 'name_ar' => $arabic, 'keywords' => $keywords, 'status' => 'active', 'added_reason' => 'Sample vocabulary for the demonstration.']);
            foreach ($links as [$slug, $course, $category]) {
                $courseId = isset($majors[$slug]) ? Course::where('major_id', $majors[$slug])->where('name_en', $course)->value('id') : null;
                if (! $courseId) {
                    continue;
                }
                MajorTagLink::create(['major_id' => $majors[$slug], 'activity_tag_id' => $tag->id, 'course_id' => $courseId, 'course_category' => $category,
                    'source' => $source, 'status' => 'approved', 'approved_at' => now(), 'approved_by' => $admin?->id]);
            }
        }

        // One tag and one link still waiting for an administrator, so the review screen has something to show.
        $pending = ActivityTag::create(['name_en' => 'Teaching', 'name_ar' => 'التدريس', 'keywords' => ['teaching', 'teach', 'tutoring', 'تدريس', 'التدريس', 'تعليم'],
            'status' => 'pending', 'added_reason' => 'Suggested because a student mentioned it and no tag matched.']);
        if (isset($majors['psychology']) && ($courseId = Course::where('major_id', $majors['psychology'])->where('name_en', 'Developmental Psychology')->value('id'))) {
            MajorTagLink::create(['major_id' => $majors['psychology'], 'activity_tag_id' => $pending->id, 'course_id' => $courseId, 'course_category' => 'required', 'source' => $source, 'status' => 'pending']);
        }
    }
}
