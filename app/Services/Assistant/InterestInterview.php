<?php

namespace App\Services\Assistant;

use App\Models\Major;
use App\Models\User;
use App\Services\RecommendationService;
use App\Services\RiasecScorer;

/**
 * The interest interview: the companion asks the 30 fixed questionnaire items in the chat, one at
 * a time, and works out the student's interests from what they answer. An answer can be tapped
 * (five choices) or typed in the student's own words; a typed answer is read into the same 0-4
 * scale. The finished answers are scored into six interest areas and ranked against the majors.
 */
class InterestInterview
{
    /** How a typed answer is read, strongest wording first. Each level lists English and Arabic phrases. */
    private const READINGS = [
        0 => ['strongly dislike', 'hate', 'not at all', 'never', 'no way', 'أكره', 'اكره', 'أبدا', 'أبدًا', 'ابدا', 'مستحيل', 'لا أحب أبدا'],
        2 => ['not sure', 'unsure', 'maybe', 'sometimes', 'depends', 'neutral', 'so so', 'dont know', 'ربما', 'يمكن', 'أحيانا', 'أحيانًا', 'احيانا', 'لست متأكدا', 'مو متأكد', 'عادي', 'نوعا ما', 'لا أعرف', 'ما أدري'],
        1 => ['dislike', 'dont like', 'do not like', 'dont enjoy', 'not really', 'not much', 'boring', 'no', 'nope', 'لا أحب', 'لا احب', 'ما أحب', 'ما احب', 'ممل', 'لا', 'مو'],
        4 => ['strongly like', 'love', 'really like', 'really enjoy', 'a lot', 'very much', 'definitely', 'absolutely', 'أعشق', 'اعشق', 'أحب جدا', 'احب جدا', 'كثيرا', 'كثير', 'جدا', 'جدًا', 'بالتأكيد', 'طبعا', 'أكيد', 'اكيد'],
        3 => ['like', 'enjoy', 'yes', 'yeah', 'sure', 'ok', 'okay', 'fun', 'interesting', 'أحب', 'احب', 'نعم', 'ايه', 'إي', 'ممتع', 'يعجبني', 'تمام'],
    ];

    public function __construct(private RiasecScorer $scorer, private RecommendationService $recommendations) {}

    /**
     * The question the interview is at, or null when every item has an answer.
     *
     * @param  array<int|string,int>  $answers  item id => 0..4
     * @return array<string,mixed>|null
     */
    public function current(array $answers): ?array
    {
        $items = config('masari.questionnaire.items');
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';

        foreach ($items as $n => $item) {
            if (array_key_exists($item['id'], $answers)) {
                continue;
            }
            $intro = $answers ? '' : __('I will ask you about 30 activities. Tap an answer, or tell me in your own words how much you would enjoy each one.')."\n\n";

            return [
                'role' => 'assistant', 'tag' => 'interest', 'links' => [], 'source' => null,
                'key' => 'i'.$item['id'], 'type' => 'scale', 'skip' => false, 'at' => $n + 1, 'of' => count($items),
                'text' => $intro.__(':at of :of. Would you enjoy this? :activity', ['at' => $n + 1, 'of' => count($items), 'activity' => $item[$locale]]),
                'options' => array_merge(
                    array_map(fn ($label, $value) => ['value' => $value, 'label' => __($label)], config('masari.questionnaire.scale'), array_keys(config('masari.questionnaire.scale'))),
                    [['label' => __('Stop for now'), 'answer' => 'interest_stop']],
                ),
            ];
        }

        return null;
    }

    /** The item id a question key such as "i7" stands for, or null when it is not one of the 30. */
    public function item(string $key): ?int
    {
        $id = preg_match('/^i(\d+)$/', $key, $m) ? (int) $m[1] : null;

        return $id && collect(config('masari.questionnaire.items'))->contains('id', $id) ? $id : null;
    }

    /**
     * Reads an answer into the 0-4 scale. A tapped choice arrives as its number; a typed answer is
     * read from its wording. Null means the companion could not tell and asks again.
     */
    public function read(mixed $value): ?int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value) && strlen($value) === 1)) {
            return (int) $value <= 4 ? (int) $value : null;
        }
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $text = ' '.preg_replace('/\s+/u', ' ', str_replace(['’', "'"], '', mb_strtolower(trim($value)))).' ';
        foreach (self::READINGS as $level => $phrases) {
            foreach ($phrases as $phrase) {
                if (preg_match('/(?<![\p{L}\p{M}])'.preg_quote($phrase, '/').'(?![\p{L}\p{M}])/u', $text)) {
                    return $level;
                }
            }
        }

        return null;
    }

    /**
     * Saves the finished answers, scores the six interest areas and ranks the majors. Returns what
     * the companion says about the result.
     *
     * @param  array<int|string,int>  $answers
     * @return array<string,mixed>
     */
    public function finish(User $user, array $answers): array
    {
        $scores = $this->scorer->score($answers);
        $user->questionnaireResults()->create(['answers' => $answers, 'scores' => $scores, 'version' => config('masari.questionnaire.version')]);

        $areas = collect(RiasecScorer::top($scores, 2))->map(fn ($d) => __(config("masari.riasec.$d.0")))->join(__(', '));
        $lines = [__('Thank you. From your answers, your strongest interest areas are: :areas.', ['areas' => $areas])];

        if ($recommendation = $this->recommendations->refresh($user)) {
            $ids = array_column($recommendation->items, 'major_id');
            $majors = Major::whereIn('id', $ids)->get()->sortBy(fn (Major $m) => array_search($m->id, $ids))->take(3);
            $lines[] = __('Majors that fit them best: :list.', ['list' => $majors->map->t('name')->join(__(', '))]);
        } else {
            $lines[] = implode(' ', $this->recommendations->blockers($user));
        }

        return [
            'role' => 'assistant', 'tag' => 'interest', 'links' => [], 'source' => null, 'key' => null, 'type' => 'done', 'skip' => false,
            'text' => implode("\n\n", array_filter($lines)),
            'options' => [['label' => __('See my matches'), 'url' => route('recommendations')], ['label' => __('Something else'), 'answer' => 'restart']],
        ];
    }
}
