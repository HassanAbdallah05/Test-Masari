<?php

namespace Database\Seeders;

use App\Models\Scholarship;
use Illuminate\Database\Seeder;

/**
 * Sample scholarships that demonstrate the page. They are placeholders, not real programmes:
 * every record is flagged is_sample until an admin replaces it with one checked against the
 * provider's official page.
 */
class ScholarshipSeeder extends Seeder
{
    public function run(): void
    {
        $samples = [
            ['Example study-abroad scholarship', 'مثال: بعثة دراسية خارجية', 'Sample government provider', 'جهة حكومية (مثال)',
                'A placeholder for a scholarship that funds a degree outside Kuwait.', 'سجل تجريبي لبعثة تموّل الدراسة خارج الكويت.',
                ['Example condition: a minimum high-school percentage set by the provider', 'Example condition: a major on the provider\'s approved list'],
                ['شرط تجريبي: نسبة ثانوية دنيا تحددها الجهة', 'شرط تجريبي: تخصص ضمن القائمة المعتمدة لدى الجهة'],
                ['graduate'], today()->addMonths(3)],
            ['Example local scholarship', 'مثال: بعثة داخلية', 'Sample government provider', 'جهة حكومية (مثال)',
                'A placeholder for a scholarship that funds study at a university in Kuwait.', 'سجل تجريبي لبعثة تموّل الدراسة في جامعة داخل الكويت.',
                ['Example condition: a high-school certificate from the current year'],
                ['شرط تجريبي: شهادة ثانوية من العام الحالي'],
                ['graduate'], today()->addMonths(2)],
        ];

        foreach ($samples as [$titleEn, $titleAr, $providerEn, $providerAr, $summaryEn, $summaryAr, $whoEn, $whoAr, $stages, $deadline]) {
            Scholarship::firstOrCreate(['title_en' => $titleEn], [
                'title_ar' => $titleAr, 'provider_en' => $providerEn, 'provider_ar' => $providerAr,
                'summary_en' => $summaryEn, 'summary_ar' => $summaryAr, 'eligibility_en' => $whoEn, 'eligibility_ar' => $whoAr,
                'stages' => $stages, 'deadline' => $deadline, 'is_sample' => true,
            ]);
        }
    }
}
