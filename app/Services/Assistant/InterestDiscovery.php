<?php

namespace App\Services\Assistant;

use App\Models\ActivityTag;
use App\Models\RecommendationRun;
use App\Models\User;
use App\Services\InterestReader;
use App\Services\MajorTagRanker;

/**
 * Interest discovery in the chat (proposal section 3.2). The companion asks up to three short
 * questions, one at a time, and stops as soon as it knows two clear interests and a favourite
 * subject or learning goal.
 * Which question comes next, how strong each interest is, and the ranking itself are decided
 * here by fixed rules; the companion only words the questions and the explanation.
 *
 * The state travels in the session and is never written to the student's profile: saving
 * inferred interests needs the student's permission, which is off by default.
 */
class InterestDiscovery
{
    public const MAX_QUESTIONS = 3;

    public function __construct(private InterestReader $reader, private MajorTagRanker $ranker) {}

    /** @return array<string,mixed> */
    public function start(): array
    {
        return ['asked' => 0, 'interests' => [], 'phrases' => [], 'anchor' => false, 'broad' => null, 'kind' => null, 'misses' => 0];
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
        // Two replies in a row that are not answers end the round with what is known.
        if ($state['asked'] >= self::MAX_QUESTIONS || ($clear >= 2 && $state['anchor']) || ($state['misses'] ?? 0) >= 2) {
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
        $intro = match (true) {
            ($state['misses'] ?? 0) > 0 => __('That did not tell me what you enjoy. Answer in a few words, or skip.')."\n\n",
            $state['asked'] === 0 => __('I will ask a few short questions to learn what interests you. You can skip them.')."\n\n",
            default => '',
        };

        return ['role' => 'assistant', 'tag' => 'discovery', 'links' => [], 'source' => null, 'key' => 'discover', 'type' => 'text', 'skip' => true,
            'at' => $state['asked'] + 1, 'of' => self::MAX_QUESTIONS, 'text' => $intro.$text, 'options' => []];
    }

    /**
     * Takes one answer into the state. An interest stated in answer to an interest question is
     * Strong; one that only shows through a favourite subject or goal is Possible, and becomes
     * Strong when the student brings it up a second time. A topic that only comes up for school
     * work stays Unscored and is not counted. A reply that is not an answer (a greeting, "I don't
     * know") does not use up a question; the same question is asked once more.
     *
     * @param  array<string,mixed>  $state
     * @return array<string,mixed>
     */
    public function accept(array $state, string $answer): array
    {
        $answer = mb_substr(trim($answer), 0, 300);
        $kind = $state['kind'] ?? 'activity';
        $read = $this->reader->read($answer);
        if (! $read['answer']) {
            $state['misses'] = ($state['misses'] ?? 0) + 1;

            return $state;
        }
        $state['misses'] = 0;
        $state['asked']++;
        if ($read['passing']) {
            return $state;
        }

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
            $state['phrases'][] = $read['new'] ?? $answer;
            $this->suggestTag($read['new'] ?? $answer);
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
        $exclude = $user->education_stage === 'ku' ? $user->enrolled_major_id : null;
        $items = $this->ranker->rank($state['interests'], $state['phrases'], $exclude);

        if (! $items) {
            return $this->reply(__('I do not know enough about your interests yet to recommend majors. You can look through the majors, or tell me more whenever you like.'), [
                ['label' => __('Explore KU majors'), 'url' => route('majors.index')], ['label' => __('Try again'), 'answer' => 'discover_again'], ['label' => __('Something else'), 'answer' => 'restart'],
            ]);
        }

        // The run is saved with the date, and each major with its rank, reason and the evidence shown.
        $reasons = RecommendationRun::record($user, $items);
        $this->saveInferred($user, $state);

        $lines = array_merge([__('Preliminary recommendations, based on what you told me:')], array_slice($reasons, 0, 3),
            [__('Suitability is separate from admission. Your grades did not affect this list.')]);

        return $this->reply(implode("\n\n", $lines), [
            ['label' => __('See my recommendations'), 'url' => route('recommendations')],
            $user->education_stage === 'ku'
                ? ['label' => __('Explore KU majors'), 'url' => route('majors.index')]
                : ['label' => __('Check my eligibility'), 'url' => route('calculator')],
            ['label' => __('Something else'), 'answer' => 'restart'],
        ]);
    }

    /**
     * Ranks majors from what the student has saved and confirmed, without a new conversation.
     * Provisional items are left out until the student confirms them. Returns false when the saved
     * interests do not point to any major.
     */
    public function recommendFromProfile(User $user): bool
    {
        $interests = [];
        $phrases = [];
        foreach ($user->profileItems->where('is_confirmed', true) as $item) {
            $text = (string) ($item->option_code ?? $item->custom_text);
            // A favourite subject or a goal is an indirect sign; an interest the student named is a direct one.
            $strength = $item->category === 'interest' ? ($item->interest_strength ?: 'strong') : 'possible';
            $tags = $item->tag_id ? [$item->tag_id => true] : $this->reader->read($text)['tags'];
            foreach (array_keys($tags) as $tagId) {
                $known = $interests[$tagId]['strength'] ?? null;
                $interests[$tagId] = ['strength' => $known === 'strong' ? 'strong' : $strength, 'stance' => $item->interest_stance ?: 'like', 'said' => [$text]];
            }
            if (! $tags && $item->category === 'interest' && ! $item->option_code) {
                $phrases[] = $text;
            }
        }
        $items = $this->ranker->rank($interests, $phrases, $user->education_stage === 'ku' ? $user->enrolled_major_id : null);
        if (! $items) {
            return false;
        }
        RecommendationRun::record($user, $items);

        return true;
    }

    /**
     * With the student's permission, keeps the interests found in this conversation as provisional
     * profile items. With profiling off nothing is saved: the interests live only in the chat.
     *
     * @param  array<string,mixed>  $state
     */
    private function saveInferred(User $user, array $state): void
    {
        if (! $user->profiling_enabled) {
            return;
        }
        $known = $user->profileItems()->whereNotNull('tag_id')->pluck('tag_id')->all();
        $tags = ActivityTag::whereIn('id', array_keys($state['interests']))->get()->keyBy('id');
        foreach ($state['interests'] as $tagId => $interest) {
            if (in_array($tagId, $known, true) || ! isset($tags[$tagId])) {
                continue;
            }
            $user->profileItems()->create([
                'category' => 'interest', 'custom_text' => $tags[$tagId]->tag_name, 'tag_id' => $tagId, 'is_confirmed' => false,
                'interest_strength' => $interest['strength'], 'interest_stance' => $interest['stance'],
            ]);
        }
    }

    /** @param array<string,mixed> $state */
    private function clear(array $state): int
    {
        return count(array_filter($state['interests'], fn ($i) => $i['stance'] === 'like')) + count($state['phrases']);
    }

    /** An interest with no tag is saved as a suggestion for an administrator; it is not used until activated. */
    private function suggestTag(string $phrase): void
    {
        $name = mb_substr($phrase, 0, 100);
        ActivityTag::firstOrCreate(['tag_name' => $name], ['name_ar' => $name, 'keywords' => [], 'status' => 'pending', 'added_reason' => 'Suggested from a student conversation: no existing tag matched.', 'is_sample' => false]);
    }

    /** @return array<string,mixed> */
    private function reply(string $text, array $options): array
    {
        return ['role' => 'assistant', 'tag' => 'discovery', 'links' => [], 'source' => null, 'key' => null, 'type' => 'done', 'skip' => false, 'text' => $text, 'options' => $options];
    }
}
