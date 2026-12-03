<?php

namespace App\Services\Assistant;

use App\Models\ActivityTag;
use App\Models\Major;
use App\Models\User;
use App\Services\InterestReader;
use App\Services\MajorTagRanker;

/**
 * Interest discovery in the chat. The companion asks up to five short questions, one at a time,
 * and stops as soon as it knows two clear interests and a favourite subject or learning goal.
 * Which question comes next, how strong each interest is, and the ranking itself are decided
 * here by fixed rules; the companion only words the questions and the explanation.
 *
 * The state travels in the session and is never written to the student's profile: saving
 * inferred interests needs the student's permission, which is off by default.
 */
class InterestDiscovery
{
    public const MAX_QUESTIONS = 5;

    public function __construct(private InterestReader $reader, private MajorTagRanker $ranker) {}

    /** @return array<string,mixed> */
    public function start(): array
    {
        return ['asked' => 0, 'interests' => [], 'phrases' => [], 'anchor' => false, 'broad' => null, 'kind' => null];
    }

    /**
     * The next question, chosen by the first rule that applies, or null when the round is over.
     *
     * @param  array<string,mixed>  $state
     * @return array<string,mixed>|null
     */
    public function current(array &$state): ?array
    {
        $clear = $this->clear($state);
        if ($state['asked'] >= self::MAX_QUESTIONS || ($clear >= 2 && $state['anchor'])) {
            return null;
        }

        if ($clear < 2 && $state['broad']) {
            [$kind, $text] = ['clarify', __('What do you enjoy doing or learning about within :topic?', ['topic' => $state['broad']])];
        } elseif ($clear < 2) {
            [$kind, $text] = ['activity', $clear === 1
                ? __('What is a different activity you enjoy or would like to try?')
                : __('What is an activity you enjoy or would like to try?')];
        } else {
            [$kind, $text] = ['anchor', __('What is your favourite subject, or something you want to learn?')];
        }
        $state['kind'] = $kind;
        $intro = $state['asked'] === 0 ? __('I will ask a few short questions to learn what interests you. You can skip them.')."\n\n" : '';

        return ['role' => 'assistant', 'tag' => 'discovery', 'links' => [], 'source' => null, 'key' => 'discover', 'type' => 'text', 'skip' => true,
            'at' => $state['asked'] + 1, 'of' => self::MAX_QUESTIONS, 'text' => $intro.$text, 'options' => []];
    }

    /**
     * Takes one answer into the state. An interest stated in answer to an interest question is
     * Strong; one that only shows through a favourite subject or goal is Possible, and becomes
     * Strong when the student brings it up a second time.
     *
     * @param  array<string,mixed>  $state
     * @return array<string,mixed>
     */
    public function accept(array $state, string $answer): array
    {
        $answer = mb_substr(trim($answer), 0, 300);
        $kind = $state['kind'] ?? 'activity';
        $read = $this->reader->read($answer);
        $state['asked']++;

        foreach ($read['tags'] as $id => $name) {
            $known = $state['interests'][$id] ?? null;
            $strength = $kind === 'anchor' && ! $known ? 'possible' : 'strong';
            $state['interests'][$id] = [
                'strength' => $strength, 'stance' => $read['avoid'] ? 'avoid' : 'like',
                'said' => array_values(array_unique(array_merge($known['said'] ?? [], [$answer]))),
            ];
        }
        if ($kind === 'anchor') {
            $state['anchor'] = true;
        }
        // A broad topic is asked about once; after that the conversation moves on.
        $state['broad'] = $kind === 'activity' && ! $read['tags'] ? $read['broad'] : null;

        // Nothing in the vocabulary matched: keep the wording for the course search and suggest a tag for review.
        if (! $read['tags'] && ! $read['broad'] && ! $read['avoid'] && $kind !== 'anchor') {
            $state['phrases'][] = $answer;
            $this->suggestTag($answer);
        }

        return $state;
    }

    /**
     * Ranks the majors and saves the result in the student's history. Returns what the companion says.
     *
     * @param  array<string,mixed>  $state
     * @return array<string,mixed>
     */
    public function finish(User $user, array $state): array
    {
        $exclude = $user->profile->stage === 'ku' ? $user->profile->current_major_id : null;
        $items = $this->ranker->rank($state['interests'], $state['phrases'], $exclude);

        if (! $items) {
            return $this->reply(__('I do not know enough about your interests yet to suggest majors. You can look through the majors, or tell me more whenever you like.'), [
                ['label' => __('Explore KU majors'), 'url' => route('majors.index')], ['label' => __('Try again'), 'answer' => 'discover_again'], ['label' => __('Something else'), 'answer' => 'restart'],
            ]);
        }

        $user->recommendations()->create([
            'items' => $items, 'basis' => 'tags', 'ranker' => MajorTagRanker::VERSION, 'is_demo' => true,
            'inputs' => ['interests' => $this->summary($state), 'questions_asked' => $state['asked'], 'skipped' => (bool) ($state['skipped'] ?? false)],
        ]);

        $majors = Major::whereIn('id', array_column($items, 'major_id'))->get()->keyBy('id');
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
        $lines = [__('Preliminary suggestions, based on what you told me:')];
        foreach (array_slice($items, 0, 3) as $item) {
            $e = $item['evidence'][0];
            $lines[] = __(':rank. :major, because you mentioned :tag. Supported by the course :course (:category).', [
                'rank' => $item['rank'], 'major' => $majors[$item['major_id']]->t('name'), 'tag' => $e["tag_$locale"], 'course' => $e["course_$locale"], 'category' => __($e['category']),
            ]);
        }
        $lines[] = __('Suitability is separate from admission. Your grades did not affect this list.');

        return $this->reply(implode("\n\n", $lines), [
            ['label' => __('See my matches'), 'url' => route('recommendations')],
            $user->profile->stage === 'ku'
                ? ['label' => __('Explore KU majors'), 'url' => route('majors.index')]
                : ['label' => __('Check my eligibility'), 'url' => route('calculator')],
            ['label' => __('Something else'), 'answer' => 'restart'],
        ]);
    }

    /** @param array<string,mixed> $state */
    private function clear(array $state): int
    {
        return count(array_filter($state['interests'], fn ($i) => $i['stance'] === 'like')) + count($state['phrases']);
    }

    /**
     * What the ranking was built from, kept with the saved result.
     *
     * @param  array<string,mixed>  $state
     * @return array<int,array<string,mixed>>
     */
    private function summary(array $state): array
    {
        $tags = ActivityTag::whereIn('id', array_keys($state['interests']))->get()->keyBy('id');

        return collect($state['interests'])->map(fn ($i, $id) => ['tag_en' => $tags[$id]->name_en ?? '', 'tag_ar' => $tags[$id]->name_ar ?? '', 'strength' => $i['strength'], 'stance' => $i['stance']])
            ->values()->merge(array_map(fn ($p) => ['tag_en' => $p, 'tag_ar' => $p, 'strength' => 'possible', 'stance' => 'like'], $state['phrases']))->all();
    }

    /** An interest with no tag is saved as a suggestion for an administrator; it is not used until activated. */
    private function suggestTag(string $phrase): void
    {
        $name = mb_substr($phrase, 0, 100);
        ActivityTag::firstOrCreate(['name_en' => $name], ['name_ar' => $name, 'keywords' => [], 'status' => 'pending', 'added_reason' => 'Suggested from a student conversation: no existing tag matched.', 'is_sample' => false]);
    }

    /** @return array<string,mixed> */
    private function reply(string $text, array $options): array
    {
        return ['role' => 'assistant', 'tag' => 'discovery', 'links' => [], 'source' => null, 'key' => null, 'type' => 'done', 'skip' => false, 'text' => $text, 'options' => $options];
    }
}
