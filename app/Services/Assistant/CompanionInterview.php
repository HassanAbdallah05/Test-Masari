<?php

namespace App\Services\Assistant;

use App\Models\Major;
use App\Models\User;
use App\Services\AdmissionEvaluator;
use App\Services\InterestReader;
use App\Services\MajorTagRanker;

/**
 * The questions the companion asks a student after sign-up, one at a time, and what it builds
 * from the answers: the profile, and where there is enough to go on, eligibility from the KU
 * rule engine and majors that fit their interests.
 */
class CompanionInterview
{
    public function __construct(private AdmissionEvaluator $evaluator, private InterestReader $reader, private MajorTagRanker $ranker) {}

    /**
     * The question the conversation is at, or the results once every question is answered.
     *
     * @param  array<string,mixed>  $answers
     * @return array<string,mixed>
     */
    public function current(array $answers, ?User $user): array
    {
        $questions = $this->questions($answers, $user);
        foreach (array_keys($questions) as $n => $key) {
            if (! array_key_exists($key, $answers)) {
                return ['role' => 'assistant', 'key' => $key, 'at' => $n + 1, 'of' => count($questions)]
                    + $questions[$key]
                    + ['options' => [], 'skip' => false];
            }
        }

        return $this->results($answers, $user);
    }

    /**
     * A cleaned answer for one question, or null when it does not fit that question.
     *
     * @param  array<string,mixed>  $answers
     */
    public function accept(array $answers, string $key, mixed $value): mixed
    {
        $question = $this->questions($answers)[$key] ?? null;
        if (! $question) {
            return null;
        }
        $allowed = array_column($question['options'] ?? [], 'value');

        return match ($question['type']) {
            'single' => in_array($value, $allowed, true) ? $value : null,
            'multi' => is_array($value) ? array_values(array_intersect($allowed, $value)) : null,
            'number' => $value === 'skip' ? 'skip' : (is_numeric($value) && $value >= 0 && $value <= 100 ? (float) $value : null),
            'text' => $value === 'skip' ? 'skip' : (is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 200) : null),
            default => null,
        };
    }

    /**
     * Writes the answers to the student's profile and runs what can be run from them.
     *
     * @param  array<string,mixed>  $answers
     */
    public function save(User $user, array $answers): void
    {
        $in = $this->inputs($answers);
        $user->update(['education_stage' => $in['stage'], 'actual_stream' => $in['stage'] === 'ku' ? null : $in['stream'], 'onboarded_at' => now()]);
        $user->rememberLikes($answers['subjects'] ?? [], $answers['interests'] ?? [], $this->given($answers, 'goal'));
        $user->saveScores(collect($in)->only(array_values(AdmissionEvaluator::COMPONENTS))->all());

        if ($this->checkable($in)) {
            $this->evaluator->saveResults($user, $in);
        }
    }

    /**
     * The questions that apply, given what has been answered so far. Which ones are asked at all
     * is set in config/masari.php, so the conversation can grow without changing this class.
     *
     * @param  array<string,mixed>  $answers
     * @return array<string,array<string,mixed>>
     */
    private function questions(array $answers, ?User $user = null): array
    {
        $asked = config('masari.companion.questions');
        $asksWho = in_array('who', $asked, true);
        $stage = $answers['stage'] ?? null;
        $enrolled = ($answers['who'] ?? null) === 'ku' || $stage === 'ku';
        $tests = ! $enrolled && AdmissionEvaluator::canSitAptitude($stage);
        $pick = fn (array $pairs) => collect($pairs)->map(fn ($label, $value) => ['value' => $value, 'label' => __($label)])->values()->all();
        $list = fn (array $items) => array_map(fn ($item) => ['value' => $item, 'label' => __($item)], $items);
        $hello = $user?->first_name ? __('Hi :name.', ['name' => $user->first_name]).' ' : '';

        $all = array_filter([
            'who' => ['type' => 'single', 'text' => $hello.__('Are you at school, or at Kuwait University?'),
                'options' => $pick(['school' => 'At school', 'ku' => 'At Kuwait University'])],
            'stage' => $asksWho && $enrolled ? null : ['type' => 'single', 'text' => ($asksWho ? '' : $hello).__('Which grade are you in?'),
                'options' => $pick(collect(config('masari.stages'))->except($asksWho ? ['ku'] : [])->all())],
            'stream' => $enrolled ? null : ['type' => 'single', 'text' => __('Which stream are you in?'),
                'options' => $pick(config('masari.streams') + ($stage === 'graduate' ? [] : ['undecided' => 'Not decided yet']))],
            'school_percentage' => $enrolled ? null : ['type' => 'number', 'skip' => true,
                'text' => $stage === 'graduate' ? __('What was your final high-school percentage?') : __('What is your school percentage so far?')],
            'apt_english' => $tests ? ['type' => 'number', 'skip' => true, 'text' => __('Your English aptitude test score?')] : null,
            'apt_math' => $tests ? ['type' => 'number', 'skip' => true, 'text' => __('Your mathematics aptitude test score?')] : null,
            'subjects' => ['type' => 'multi', 'text' => __('Which subjects do you like most?'), 'options' => $list(config('masari.subjects'))],
            'interests' => ['type' => 'multi', 'text' => __('What are you interested in?'), 'options' => $list(config('masari.interests'))],
            'goal' => ['type' => 'text', 'skip' => true, 'text' => __('Any career in mind?')],
            'challenge' => ['type' => 'single', 'text' => __('What is hardest about studying right now?'),
                'options' => $pick(['time' => 'Managing my time', 'exams' => 'Exam stress', 'motivation' => 'Staying motivated', 'choice' => 'Choosing a major', 'none' => 'Nothing right now'])],
        ]);

        return array_filter(array_replace(array_fill_keys($asked, null), array_intersect_key($all, array_flip($asked))));
    }

    /**
     * What the companion says once the questions are answered: what it found, in a line or two,
     * and what the student can open next.
     *
     * @param  array<string,mixed>  $answers
     * @return array<string,mixed>
     */
    private function results(array $answers, ?User $user): array
    {
        $in = $this->inputs($answers);
        $lines = [];

        if ($this->checkable($in)) {
            $lines[] = trans_choice('{0} From your scores, no major meets every checked requirement yet.|{1} From your scores, you meet the checked requirements of :count major.|[2,*] From your scores, you meet the checked requirements of :count majors.',
                $met = $this->evaluator->evaluateAll($in)->where('status', AdmissionEvaluator::MEETS)->count(), ['count' => $met]);
        }
        $ids = array_column($this->ranker->rank($this->tastes($answers), [], $user?->education_stage === 'ku' ? $user->enrolled_major_id : null), 'major_id');
        $fits = Major::whereIn('id', $ids)->get()->sortBy(fn (Major $m) => array_search($m->id, $ids))->take(3)->values();
        if ($fits->isNotEmpty()) {
            $lines[] = __('Majors that fit what you like: :list.', ['list' => $fits->map->t('name')->join(__(', '))]);
        }
        $lines[] = match ($answers['challenge'] ?? null) {
            'time' => __('About time: give each subject two short slots a week.'),
            'exams' => __('About exams: start with past papers and the topics you find hardest.'),
            'motivation' => __('About motivation: pick one small task you can finish today.'),
            'choice' => __('About choosing: compare two of these majors side by side.'),
            default => null,
        };
        $lines = array_filter($lines) ?: [__('Got it. What can I help with?')];

        return ['role' => 'assistant', 'key' => null, 'type' => 'done', 'text' => implode("\n\n", $lines), 'options' => [], 'skip' => false];
    }

    /**
     * The answers as the rule engine reads them. A skipped score stays null, never zero.
     *
     * @param  array<string,mixed>  $answers
     * @return array<string,mixed>
     */
    private function inputs(array $answers): array
    {
        $stage = ($answers['who'] ?? null) === 'ku' ? 'ku' : ($answers['stage'] ?? null);
        $stream = in_array($answers['stream'] ?? null, array_keys(config('masari.streams')), true) ? $answers['stream'] : null;
        $in = ['stage' => $stage, 'stream' => $stream];
        foreach (AdmissionEvaluator::COMPONENTS as $key => $column) {
            $usable = in_array($key, AdmissionEvaluator::collected(), true) && $stage !== 'ku' && ($key === 'school' || AdmissionEvaluator::canSitAptitude($stage));
            $in[$column] = $usable ? $this->given($answers, $column) : null;
        }

        return $in;
    }

    /** @param array<string,mixed> $in */
    private function checkable(array $in): bool
    {
        return AdmissionEvaluator::canSitAptitude($in['stage']) && $in['school_percentage'] !== null;
    }

    /**
     * The picked interests and favourite subjects as the ranker reads them (proposal section 3.2):
     * an interest the student picked is Strong, one that only shows through a favourite subject
     * or goal is Possible. Nothing here is saved as a recommendation.
     *
     * @param  array<string,mixed>  $answers
     * @return array<int,array{strength:string,stance:string,said:array<int,string>}>
     */
    private function tastes(array $answers): array
    {
        $interests = [];
        $add = function (string $text, string $strength) use (&$interests) {
            foreach (array_keys($this->reader->read($text, false)['tags']) as $tagId) {
                $known = $interests[$tagId]['strength'] ?? null;
                $interests[$tagId] = ['strength' => $known === 'strong' ? 'strong' : $strength, 'stance' => 'like', 'said' => [$text]];
            }
        };
        foreach ($answers['interests'] ?? [] as $interest) {
            $add((string) $interest, 'strong');
        }
        foreach (array_merge($answers['subjects'] ?? [], array_filter([$this->given($answers, 'goal')])) as $sign) {
            $add((string) $sign, 'possible');
        }

        return $interests;
    }

    /** @param array<string,mixed> $answers */
    private function given(array $answers, string $key): mixed
    {
        return ($answers[$key] ?? 'skip') === 'skip' ? null : $answers[$key];
    }
}
