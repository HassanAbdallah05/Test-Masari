<?php

namespace App\Services\Assistant;

use App\Models\Major;
use App\Models\User;
use App\Services\AdmissionEvaluator;
use Illuminate\Support\Collection;

/**
 * Demonstration assistant used until an AI API is connected. It recognises what the student is
 * asking about (a major, a career, requirements, a comparison, their own results) and answers
 * from approved Masari data through AssistantTools. It never writes free-form advice, so it
 * cannot invent KU facts; questions it does not recognise get an honest "I can't answer that yet".
 */
class CatalogAssistant implements AssistantDriver
{
    private const WORDS = [
        'requirements' => ['requirement', 'admission', 'admit', 'weights', 'get in', 'get into', 'شروط', 'قبول', 'اوزان', 'وزن', 'المعدل المكافئ'],
        'courses' => ['course', 'study', 'curriculum', 'learn', 'مقرر', 'مواد', 'ادرس', 'يدرس', 'دراسه'],
        'careers' => ['career', 'job', 'work', 'مهن', 'وظيف', 'وظائف', 'عمل', 'شغل'],
        'skills' => ['skill', 'مهار'],
        'compare' => ['compare', 'difference', ' vs ', 'versus', 'قارن', 'مقارن', 'الفرق', 'فرق'],
        'aptitude' => ['aptitude', 'قدرات'],
        // Signs that a message is about school work in a subject, not about the major of the same name.
        'schoolwork' => ['exam', 'revis', 'homework', 'quiz', 'lesson', 'stress', 'امتحان', 'مراجع', 'مذاكر', 'واجب', 'درس'],
        'minimum' => ['minimum', 'lowest', 'الحد الادني', 'ادني نسبه', 'اقل نسبه'],
        'recommend' => ['recommend', 'suggest', 'best major', 'suit', 'توصي', 'اقترح', 'انسب', 'يناسبني'],
        'eligible' => ['eligible', 'eligibility', 'can i', 'my chance', 'qualify', 'مؤهل', 'اهليتي', 'هل اقدر', 'هل استطيع', 'هل يمكنني'],
        'list' => ['majors', 'colleges', 'what can i study', 'تخصصات', 'كليات'],
        'transfer' => ['transfer', 'تحويل'],
        'gpa' => ['gpa', 'المعدل التراكمي'],
        'planning' => ['prerequisite', 'semester', 'study plan', 'plan my', 'study strateg', 'study tip', 'how to study', 'how should i study', 'متطلب سابق', 'متطلبات سابقه', 'الفصل الدراسي', 'خطه دراسيه', 'خطتي', 'استذكار', 'مذاكره', 'كيف ادرس'],
        'greet' => ['hi', 'hello', 'hey', 'help', 'what can you do', 'مرحبا', 'السلام', 'اهلا', 'مساعده', 'ماذا تستطيع'],
        'help' => ['help', 'what can you do', 'مساعده', 'ماذا تستطيع'],
    ];

    public function __construct(private AssistantTools $tools, private AdmissionEvaluator $evaluator) {}

    public function isDemo(): bool
    {
        return true;
    }

    public function reply(string $message, ?User $user, array $history = []): array
    {
        $text = ' '.$this->normalize($message).' ';
        $majors = $this->matchMajors($text);
        $careers = $this->tools->careers()->filter(fn ($c) => $this->mentions($text, [$c->title_en, $c->title_ar]))->values();
        $is = fn (string $intent) => $this->hasAny($text, self::WORDS[$intent]);

        if ($is('compare') && $majors->count() >= 2) {
            return $this->act('compare_two_majors', fn () => $this->compare($majors->take(2)));
        }
        if ($is('planning')) {
            return $this->studyGuidance($user, $majors->first());
        }
        // "My physics exam" is school work, not a question about the Physics major, unless it asks for something a major has.
        $asksAboutMajor = $is('transfer') || $is('requirements') || $is('minimum') || $is('eligible') || $is('aptitude') || $is('courses') || $is('careers') || $is('skills');
        if ($majors->isNotEmpty() && ($asksAboutMajor || ! $is('schoolwork'))) {
            $major = $majors->first();

            return match (true) {
                $is('transfer') => $this->act('transfer_requirements', fn () => $this->majorTransfer($major)),
                $is('requirements') || $is('minimum') || $is('eligible') || $is('aptitude') => $this->act('major_requirements', fn () => $this->majorRequirements($major, $user)),
                $is('courses') => $this->majorList($major, __('Courses in :major', ['major' => $major->t('name')]), $major->courses->map->t('name')),
                $is('careers') => $this->act('career_paths', fn () => $this->majorCareers($major)),
                $is('skills') => $this->majorList($major, __('Skills in :major', ['major' => $major->t('name')]), $major->skills->map->t('name')),
                default => $this->majorOverview($major),
            };
        }
        if ($careers->isNotEmpty()) {
            return $this->career($careers->first());
        }
        if ($is('transfer')) {
            return $this->answer(__('Transfer rules are not in Masari yet. Check with the KU Deanship of Admission and Registration.'));
        }
        if ($is('gpa')) {
            return $this->answer(__('The GPA calculator works out your semester and cumulative GPA from your grades and credit hours.'), [['label' => __('GPA calculator'), 'url' => route('calculator.gpa')]]);
        }
        if ($is('aptitude')) {
            return $this->answer(
                __('Kuwait University aptitude tests are open to Grade 12 students and high-school graduates. Scores stay valid for two years and the highest score counts. The College of Science and the College of Law do not require them.'),
                [], ['label' => __('KU Center of Evaluation and Measurement'), 'url' => config('masari.sources.2.url')], 'ku');
        }
        if ($is('recommend')) {
            return $this->act('explain_recommendations', fn () => $this->recommendations($user));
        }
        if ($is('eligible')) {
            return $this->act('eligibility_summary', fn () => $this->eligibility($user));
        }
        if ($is('minimum') || $is('requirements')) {
            return $this->answer(
                __('To apply to Kuwait University you need at least :s% in the science stream or :a% in the arts stream. Each college then has its own weights. Ask me about a major to see them.', ['s' => AdmissionEvaluator::generalMinimum()['science'], 'a' => AdmissionEvaluator::generalMinimum()['arts']]),
                [['label' => __('Explore majors'), 'url' => route('majors.index')]], ['label' => __('Kuwait University'), 'url' => config('masari.sources.3.url')], 'ku');
        }
        if ($is('list')) {
            return $this->answer(
                __('Majors in Masari:')."\n".$this->tools->majors()->map(fn ($m) => '• '.$m->t('name').' ('.$m->college->t('name').')')->join("\n"),
                [['label' => __('Explore majors'), 'url' => route('majors.index')]]);
        }
        if ($is('greet')) {
            // A bare greeting is tagged so an AI service can greet back in its own words; a request for help gets the list.
            return $this->answer($this->welcome()['text'], [], null, $is('help') ? 'masari' : 'greet');
        }

        $found = $is('schoolwork') ? collect() : $this->search($text);
        if ($found->isNotEmpty()) {
            // A loose word match is a guess, tagged so an AI service can answer the question instead.
            return $this->answer(__('These majors mention what you asked about:'), $found->map(fn ($m) => ['label' => $m->t('name'), 'url' => route('majors.show', $m)])->all(), null, 'search');
        }

        return $this->answer(__('I can\'t answer that yet. I can tell you about majors, their courses, admission requirements and careers, or compare two majors. General study help needs the AI service, which is not connected.'), [], null, 'unknown');
    }

    // ── answers ──────────────────────────────────────────────────────────

    /**
     * Guidance for a student already at KU (journey 21). Masari holds no prerequisite chains or
     * semester offerings, so the answer says so, gives what the catalogue does have, and ends
     * with one short question that narrows what the student needs.
     */
    private function studyGuidance(?User $user, ?Major $mentioned): array
    {
        $major = $mentioned ?? ($user?->education_stage === 'ku' ? $user->enrolledMajor : null);
        if (! $major) {
            return $this->answer(__('I can help you plan. Which major are you studying, and is your question about a course, a semester or how to study?'));
        }
        $major->loadMissing('courses');
        $courses = $major->courses->map->t('name')->take(6);
        $lines = [
            __('Here is what Masari has for :major.', ['major' => $major->t('name')]),
            $courses->isNotEmpty() ? __('Courses listed: :list.', ['list' => $courses->join(__(', '))]) : null,
            __('Prerequisites and which semester each course is offered are not in Masari yet. Confirm them on your official major sheet or with your academic advisor.'),
            __('Which course or semester are you planning, so I can point you to the right page?'),
        ];

        return $this->answer(implode("\n", array_filter($lines)), [['label' => $major->t('name'), 'url' => route('majors.show', $major)]]);
    }

    /** Runs an allowlisted action, or says plainly that it is not enabled. */
    private function act(string $action, callable $do): array
    {
        if (! $this->tools->allows($action)) {
            return $this->answer(__('That action is not enabled for the assistant.'));
        }

        return $this->tools->run($action, $do);
    }

    private function majorTransfer(Major $major): array
    {
        $text = $major->t('transfer');
        if (! $text) {
            return $this->answer(__('Transfer requirements for :major are not in Masari yet. Check with the KU Deanship of Admission and Registration.', ['major' => $major->t('name')]),
                [['label' => __('View details'), 'url' => route('majors.show', $major)]]);
        }

        return $this->answer(__('Transfer requirements for :major', ['major' => $major->t('name')])."\n".$text."\n".__('This lists the published rules. It does not check your own transfer eligibility.'),
            [['label' => __('View details'), 'url' => route('majors.show', $major)]],
            str_starts_with((string) $major->transfer_source, 'http') ? ['label' => __('Kuwait University'), 'url' => $major->transfer_source] : null, 'ku');
    }

    private function welcome(): array
    {
        return $this->answer(__('Ask me about a major, its courses or admission requirements, a career, or to compare two majors.'));
    }

    /** Tagged 'overview' so an AI service can answer the student's actual question from the major's facts. */
    private function majorOverview(Major $major): array
    {
        return $this->answer(
            $major->t('name').' · '.$major->college->t('name')."\n".($major->t('overview') ?: $major->t('summary')),
            [['label' => __('View details'), 'url' => route('majors.show', $major)]], null, 'overview');
    }

    /**
     * Masari's checked facts about the major a message names, for an AI service to answer from,
     * or null when no major is named.
     */
    public function facts(string $message): ?string
    {
        $major = $this->matchMajors(' '.$this->normalize($message).' ')->first();
        if (! $major) {
            return null;
        }
        $major->loadMissing(['college', 'courses', 'careers', 'skills']);
        $list = fn (Collection $items) => $items->isEmpty() ? __('Not yet available') : $items->join(__(', '));

        return implode("\n", array_filter([
            'Major: '.$major->name_en.' ('.$major->name_ar.'), '.$major->college->name_en,
            'Overview: '.($major->overview_en ?: $major->summary_en),
            'Admission requirements'.($major->rule ? ' ('.$major->rule->cycle.')' : '').":\n".($this->tools->requirements($major) ?? 'No verified rule is stored yet.'),
            $major->transfer_en ? 'Transfer requirements: '.$major->transfer_en : null,
            'Courses: '.$list($major->courses->pluck('name_en')),
            'Careers: '.$list($major->careers->pluck('title_en')),
            'Skills: '.$list($major->skills->pluck('name_en')),
        ]));
    }

    private function majorRequirements(Major $major, ?User $user): array
    {
        $body = $this->tools->requirements($major);
        if (! $body) {
            return $this->answer(__('No verified rule is stored for :major yet.', ['major' => $major->t('name')]), [['label' => __('View details'), 'url' => route('majors.show', $major)]]);
        }
        $text = __('Admission requirements for :major (:cycle)', ['major' => $major->t('name'), 'cycle' => $major->rule->cycle])."\n".$body;

        if ($user && ! $user->isAdmin()) {
            $check = $this->evaluator->evaluate($this->evaluator->inputsFor($user), $major);
            $text .= "\n\n".__('With your saved information: :status', ['status' => AdmissionEvaluator::statusLabel($check['status'])]);
            if ($check['missing']) {
                $text .= "\n".__('Missing: :list', ['list' => implode(__(', '), $check['missing'])]);
            }
        }
        $text .= "\n".__('Seats are competitive, so this is not an admission decision.');

        return $this->answer($text, [['label' => __('View details'), 'url' => route('majors.show', $major)]],
            str_starts_with((string) $major->rule->source, 'http') ? ['label' => __('Kuwait University'), 'url' => $major->rule->source] : null, 'ku');
    }

    private function majorList(Major $major, string $title, Collection $items): array
    {
        // With nothing listed yet, the question is tagged so an AI service can answer it from the major's other facts.
        $body = $items->isEmpty() ? __('Not yet available') : $items->map(fn ($i) => '• '.$i)->join("\n");

        return $this->answer($title."\n".$body, [['label' => __('View details'), 'url' => route('majors.show', $major)]], null, $items->isEmpty() ? 'overview' : 'masari');
    }

    private function majorCareers(Major $major): array
    {
        if ($major->careers->isEmpty()) {
            return $this->answer(__('No careers are linked to :major yet.', ['major' => $major->t('name')]));
        }

        return $this->answer(__('Careers linked to :major. Common paths, not guaranteed jobs.', ['major' => $major->t('name')]),
            $major->careers->map(fn ($c) => ['label' => $c->t('title'), 'url' => route('careers.show', $c)])->all());
    }

    private function career($career): array
    {
        return $this->answer($career->t('title')."\n".$career->t('overview')."\n".__('Majors linked to it:'),
            $career->majors->map(fn ($m) => ['label' => $m->t('name'), 'url' => route('majors.show', $m)])->all());
    }

    private function compare(Collection $majors): array
    {
        $lines = $majors->map(function (Major $m) {
            $weights = $m->rule ? collect($m->rule->weights)->map(fn ($w, $k) => AdmissionEvaluator::componentLabel($k).' '.round($w * 100, 1).'%')->join(__(', ')) : __('Not yet available');

            return $m->t('name').' · '.$m->college->t('name')."\n".$m->t('summary')."\n".__('Equivalent average').': '.$weights;
        });

        return $this->answer($lines->join("\n\n"), [['label' => __('Open the comparison table'), 'url' => route('compare', ['ids' => $majors->pluck('id')->join(',')])]]);
    }

    private function recommendations(?User $user): array
    {
        if (! $user || $user->isAdmin()) {
            return $this->answer(__('Log in and answer the interest questionnaire to get recommendations.'), [['label' => __('Log in'), 'url' => route('login')]]);
        }
        $majors = $this->tools->recommendedMajors($user);
        if ($majors->isEmpty()) {
            return $this->answer(__('You have no saved recommendations yet. Take the interest questionnaire first.'), [['label' => __('Interest questionnaire'), 'url' => route('questionnaire')]]);
        }

        return $this->answer(
            __('Your saved recommendations, ordered by interest match:')."\n".$majors->values()->map(fn ($m, $i) => ($i + 1).'. '.$m->t('name').' ('.$m->college->t('name').')')->join("\n"),
            [['label' => __('Open recommendations'), 'url' => route('recommendations')]]);
    }

    private function eligibility(?User $user): array
    {
        if (! $user || $user->isAdmin()) {
            return $this->answer(__('Log in and add your grades so I can check them against each major.'), [['label' => __('Log in'), 'url' => route('login')]]);
        }
        if (! AdmissionEvaluator::canSitAptitude($user->education_stage)) {
            return $user->education_stage === 'ku'
                ? $this->answer(__('Transfer rules are not in Masari yet.'))
                : $this->answer(__('Your own scores are checked from Grade 12. Until then, try the grades you expect in the calculator.'), [['label' => __('Open the calculator'), 'url' => route('calculator')]]);
        }
        $counts = $this->tools->eligibilitySummary($user);
        $text = __('With your saved information:')."\n".collect(['meets', 'insufficient', 'not_met'])
            ->map(fn ($s) => '• '.AdmissionEvaluator::statusLabel($s).': '.($counts[$s] ?? 0))->join("\n");

        return $this->answer($text."\n".__('Seats are competitive, so this is not an admission decision.'), [['label' => __('Open the calculator'), 'url' => route('calculator')]]);
    }

    private function answer(string $text, array $links = [], ?array $source = null, string $tag = 'masari'): array
    {
        return ['role' => 'assistant', 'text' => $text, 'links' => array_values($links), 'source' => $source, 'tag' => $tag];
    }

    // ── matching ─────────────────────────────────────────────────────────

    private function normalize(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
        $s = str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $s);

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s));
    }

    private function hasAny(string $text, array $words): bool
    {
        foreach ($words as $word) {
            $w = $this->normalize($word);
            // Arabic words take prefixes such as "ال", so match them anywhere; English words from their start.
            if (preg_match('/\p{Arabic}/u', $w) ? str_contains($text, $w) : str_contains($text, ' '.$w)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when the message contains one of the names as whole words. Arabic names also match
     * without "ال" and with an attached conjunction or preposition, as in "والتمويل" or "بالمحاسبة".
     */
    private function mentions(string $text, array $names): bool
    {
        foreach (array_filter($names) as $name) {
            $n = $this->normalize($name);
            if ($n === '') {
                continue;
            }
            if (preg_match('/\p{Arabic}/u', $n)) {
                $bare = str_starts_with($n, 'ال') ? mb_substr($n, 2) : $n;
                if (preg_match('/ [وفبلك]?(?:ال|لل)?'.preg_quote($bare, '/').' /u', $text)) {
                    return true;
                }
            } elseif (str_contains($text, ' '.$n.' ')) {
                return true;
            }
        }

        return false;
    }

    /** Majors named in the message, longest name first so "Computer Engineering" wins over a shorter match. */
    private function matchMajors(string $text): Collection
    {
        return $this->tools->majors()
            ->filter(fn (Major $m) => $this->mentions($text, [$m->name_en, $m->name_ar]))
            ->sortByDesc(fn (Major $m) => mb_strlen($m->name_en))->values();
    }

    /** Loose search over major fields for words of four letters or more. */
    private function search(string $text): Collection
    {
        $tokens = collect(explode(' ', trim($text)))->filter(fn ($t) => mb_strlen($t) >= 4)
            ->reject(fn ($t) => in_array($t, ['what', 'which', 'about', 'tell', 'know', 'want', 'like', 'with', 'that', 'this', 'have', 'does', 'from', 'explain', 'please', 'could', 'would', 'give', 'show', 'mean', 'means', 'define', 'اريد', 'ماهو', 'ماهي', 'هذا', 'هذه'], true));
        if ($tokens->isEmpty()) {
            return collect();
        }

        return $this->tools->majors()->filter(function (Major $m) use ($tokens) {
            $haystack = ' '.$this->normalize(implode(' ', [$m->name_en, $m->name_ar, $m->field_en, $m->field_ar, $m->summary_en, $m->summary_ar,
                $m->courses->pluck('name_en')->join(' '), $m->courses->pluck('name_ar')->join(' '), $m->skills->pluck('name_en')->join(' '), $m->skills->pluck('name_ar')->join(' ')])).' ';

            return $tokens->contains(fn ($t) => str_contains($haystack, ' '.$t));
        })->take(4)->values();
    }
}
