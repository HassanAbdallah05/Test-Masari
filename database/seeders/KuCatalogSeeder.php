<?php

namespace Database\Seeders;

use App\Models\College;
use App\Models\KuRule;
use App\Models\KuSource;
use App\Models\Major;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Kuwait University's colleges, majors and admission rules, taken from the university's own guides
 * (listed in config/masari.php under 'documents'). Safe to run again: it adds what is missing and
 * publishes a new rule version only where a rule has changed, so accounts and saved results stay.
 *
 * Colleges and majors come from data/ku-catalog.json: names follow the Student Guide 2025/2026 and
 * descriptions the College Guide 2025/2026. Each major names one of the RULES below.
 */
class KuCatalogSeeder extends Seeder
{
    private const SCIENCE = ['science'];

    private const ARTS = ['arts'];

    private const BOTH = ['science', 'arts'];

    private const INTERVIEW = ['A personal interview is held for admitted students at the start of the semester.', 'تُجرى مقابلة شخصية للمقبولين في بداية الفصل الدراسي.'];

    /**
     * Admission rules by college or track, from the Admission and Transfer Rules Guide 2026/2027:
     * streams on p. 12, weights and college conditions on pp. 20-25. The 2025/2026 college
     * requirements table gives the same weights and names the placement-only tests.
     *
     * @var array<string,array{weights:array<string,float>,streams:array<int,string>,min_as?:string,min_school?:float,min_tests?:array<string,int>,placement_tests?:array<int,string>,notes_en?:string,notes_ar?:string}>
     */
    public const RULES = [
        'science' => ['weights' => ['school' => 1.0], 'streams' => self::SCIENCE, 'placement_tests' => ['english', 'math', 'chemistry'],
            'notes_en' => 'Admission is by high-school percentage. Aptitude tests are for placement only.', 'notes_ar' => 'القبول حسب نسبة الثانوية. اختبارات القدرات لتحديد المستوى فقط.'],
        'law' => ['weights' => ['school' => 1.0], 'streams' => self::BOTH, 'min_as' => 'arts',
            'notes_en' => 'Admission is by high-school percentage. No aptitude test is required.', 'notes_ar' => 'القبول حسب نسبة الثانوية. لا يشترط اختبار قدرات.'],
        'engineering' => ['weights' => ['school' => 0.65, 'english' => 0.15, 'math' => 0.20], 'streams' => self::SCIENCE, 'min_school' => 80.0, 'placement_tests' => ['chemistry']],
        'medicine' => ['weights' => ['school' => 0.75, 'english' => 0.15, 'math' => 0.10], 'streams' => self::SCIENCE, 'min_school' => 85.0],
        'pharmacy' => ['weights' => ['school' => 0.70, 'english' => 0.15, 'math' => 0.15], 'streams' => self::SCIENCE, 'min_school' => 80.0],
        'allied' => ['weights' => ['school' => 0.70, 'english' => 0.20, 'math' => 0.10], 'streams' => self::SCIENCE, 'min_school' => 80.0, 'placement_tests' => ['chemistry']],
        'life' => ['weights' => ['school' => 0.70, 'english' => 0.15, 'math' => 0.15], 'streams' => self::SCIENCE],
        'life_interview' => ['weights' => ['school' => 0.70, 'english' => 0.15, 'math' => 0.15], 'streams' => self::SCIENCE,
            'notes_en' => self::INTERVIEW[0], 'notes_ar' => self::INTERVIEW[1]],
        'business' => ['weights' => ['school' => 0.70, 'english' => 0.15, 'math' => 0.15], 'streams' => self::BOTH, 'min_tests' => ['english' => 40],
            'notes_en' => 'Graduates of the Religious Institute cannot join this college.', 'notes_ar' => 'لا يجوز لخريجي المعهد الديني الالتحاق بهذه الكلية.'],
        'arts' => ['weights' => ['school' => 0.85, 'arabic' => 0.15], 'streams' => self::BOTH, 'min_as' => 'arts'],
        'arts_english' => ['weights' => ['school' => 0.85, 'english' => 0.15], 'streams' => self::BOTH, 'min_as' => 'arts'],
        'arts_french' => ['weights' => ['school' => 0.85, 'arabic' => 0.15], 'streams' => self::BOTH, 'min_as' => 'arts',
            'notes_en' => 'This department also needs 50% or higher in the French aptitude test, which Masari does not check.',
            'notes_ar' => 'يشترط هذا القسم أيضاً الحصول على 50% فأعلى في اختبار القدرات في اللغة الفرنسية، وهو شرط لا يفحصه مساري.'],
        'sharia' => ['weights' => ['school' => 0.85, 'arabic' => 0.15], 'streams' => self::BOTH, 'min_as' => 'arts'],
        'social' => ['weights' => ['school' => 0.90, 'arabic' => 0.10], 'streams' => self::BOTH, 'min_as' => 'arts'],
        'social_work' => ['weights' => ['school' => 0.90, 'arabic' => 0.10], 'streams' => self::BOTH, 'min_as' => 'arts',
            'notes_en' => self::INTERVIEW[0], 'notes_ar' => self::INTERVIEW[1]],
        'education_science' => ['weights' => ['school' => 0.80, 'english' => 0.075, 'math' => 0.075, 'arabic' => 0.05], 'streams' => self::SCIENCE, 'placement_tests' => ['chemistry'],
            'notes_en' => self::INTERVIEW[0], 'notes_ar' => self::INTERVIEW[1]],
        // Arabic, English and Islamic studies teaching: arts graduates, and science graduates on the arts conditions.
        'education_arts' => ['weights' => ['school' => 0.80, 'english' => 0.10, 'arabic' => 0.10], 'streams' => self::BOTH, 'min_as' => 'arts',
            'notes_en' => self::INTERVIEW[0], 'notes_ar' => self::INTERVIEW[1]],
        'education_arts_only' => ['weights' => ['school' => 0.80, 'english' => 0.10, 'arabic' => 0.10], 'streams' => self::ARTS,
            'notes_en' => self::INTERVIEW[0], 'notes_ar' => self::INTERVIEW[1]],
    ];

    /** Where in the admission guide the rules are set out. */
    private const RULE_PAGES = 'pp. 12, 20-25, 40';

    public function run(): void
    {
        $sources = collect(config('masari.documents'))->map(fn (array $document) => KuSource::firstOrCreate(
            ['title' => $document['title']],
            ['publisher' => $document['publisher'], 'academic_year' => $document['year'], 'public_url' => $document['url']],
        ));
        // The KU-wide minimum to apply is set out on p. 40 of the admission guide.
        KuRule::generalMinimum()?->sources()->syncWithoutDetaching([$sources['admission_guide']->id => ['page_or_section' => 'p. 40']]);

        $approver = User::where('role', 'admin')->first();
        $year = config('masari.admission.cycle');
        $catalog = json_decode(file_get_contents(__DIR__.'/data/ku-catalog.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($catalog['colleges'] as $entry) {
            $college = College::updateOrCreate(['name_en' => $entry['name_en']], [
                'name_ar' => $entry['name_ar'], 'description_en' => $entry['description_en'], 'description_ar' => $entry['description_ar'],
            ]);

            foreach ($entry['majors'] as $item) {
                // A major already on the site keeps its own texts; only its admission rule is brought up to date.
                $major = Major::firstOrCreate(['slug' => $item['slug']], [
                    'college_id' => $college->id, 'name_en' => $item['name_en'], 'name_ar' => $item['name_ar'],
                    'field_en' => $item['field_en'], 'field_ar' => $item['field_ar'],
                    'summary_en' => $item['summary_en'] ?? null, 'summary_ar' => $item['summary_ar'] ?? null,
                    'overview_en' => $item['overview_en'] ?? null, 'overview_ar' => $item['overview_ar'] ?? null,
                    'is_sample' => false,
                ]);

                $rule = KuRule::publishForMajor($major, $year, self::RULES[$item['rule']], config('masari.sources.0.url'), $approver);
                $rule->sources()->syncWithoutDetaching([
                    $sources['admission_guide']->id => ['page_or_section' => self::RULE_PAGES],
                    $sources['college_requirements']->id => ['page_or_section' => null],
                ]);
            }
        }
    }
}
