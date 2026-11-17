<?php

namespace App\Services\Assistant;

use App\Models\Major;
use App\Models\User;
use App\Services\AdmissionEvaluator;

/**
 * The companion side of the assistant. It speaks first with a question that fits the page,
 * asks how school and studying are going, shows the student what they can do in no fixed
 * order, and follows up on whatever they pick. Its study advice is general; it gives no
 * admission facts of its own, those come from Masari's rules.
 */
class JourneyGuide
{
    /**
     * @return array{role:string,text:string,links:array<int,mixed>,source:null,tag:string,options:array<int,array{label:string,answer?:string,url?:string}>}
     */
    public function step(?User $user, ?string $answer = null): array
    {
        return ! $user || $user->isAdmin() ? $this->visitor($answer) : $this->student($user, $answer);
    }

    /**
     * What the companion says first, before the student has asked anything. It depends on who
     * is looking and at what; `key` lets the page show each opener once per visit.
     *
     * @return array{key:string,role:string,text:string,links:array<int,mixed>,source:null,tag:string,options:array<int,array{label:string,answer?:string,url?:string}>}
     */
    public function opener(?User $user, ?string $route = null, ?Major $major = null): array
    {
        if (! $user || $user->isAdmin()) {
            return ['key' => 'visitor'] + $this->say(__('Hi, I am Masari. Are you at school, or at Kuwait University?'), [
                $this->ask(__('At school'), 'v_school'), $this->ask(__('At Kuwait University'), 'v_ku'), $this->ask(__('Just looking'), 'browse'),
            ]);
        }
        $studies = $this->ask(__('Talk about my studies'), 'checkin');

        if ($route === 'majors.show' && $major) {
            return ['key' => 'major'] + $this->say(__('Thinking about :major? I can check it against your grades, or put it next to another major.', ['major' => $major->t('name')]), array_values(array_filter([
                AdmissionEvaluator::canSitAptitude($user->profile->stage) ? $this->go(__('Check my eligibility'), route('calculator')) : null,
                $this->go(__('Compare majors'), route('compare', ['ids' => $major->id])),
                $studies,
            ])));
        }
        if ($route === 'calculator.results') {
            return ['key' => 'results'] + $this->say(__('Your results are in. Shall we see which of these majors also fit what you enjoy?'), [
                $user->recommendations()->exists() ? $this->go(__('See my matches'), route('recommendations')) : $this->ask(__('Find majors that match me'), 'match'),
                $studies,
            ]);
        }

        return ['key' => 'checkin'] + $this->study($user, 'checkin');
    }

    /** Questions about school and studying. General study advice only; null when the answer is not one of these. */
    private function study(User $user, ?string $answer): ?array
    {
        $back = $this->ask(__('Something else'), 'restart');
        $enrolled = $user->profile->stage === 'ku';
        $explore = $this->go(__('Explore KU majors'), route('majors.index'));

        return match ($answer) {
            'checkin' => $this->say(__('Hi :name. How is studying going this week?', ['name' => $user->first_name ?: $user->name]), [
                $this->ask(__('Going well'), 'study_good'), $this->ask(__('I feel behind'), 'study_behind'), $this->ask(__('Exams are stressing me'), 'study_stress'), $back,
            ]),
            'study_good' => $this->say(__('Good to hear. What is going well?'), [
                $this->ask(__('A subject I enjoy'), 'good_subject'), $this->ask(__('My grades'), 'good_grades'), $back,
            ]),
            'good_subject' => $this->say(__('The subjects you enjoy are the best hint for a major. Shall I match what you like to KU majors?'), [
                $enrolled ? $explore : $this->ask(__('Find majors that match me'), 'match'), $back,
            ]),
            'good_grades' => $this->say(__('Strong grades open more majors. Want to see where they take you?'), [
                match (true) {
                    $enrolled => $explore,
                    AdmissionEvaluator::canSitAptitude($user->profile->stage) => $this->ask(__('Check my eligibility'), 'check'),
                    default => $this->go(__('See what I will need later'), route('calculator')),
                }, $back,
            ]),
            'study_behind' => $this->say(__('That happens to most students. What makes it hard?'), [
                $this->ask(__('Too much material'), 'tip_material'), $this->ask(__('Not enough time'), 'tip_time'), $back,
            ]),
            'tip_material' => $this->say(__('Split it up. Pick the one chapter that worries you most, study it for 25 minutes, then rest for 5. Start with the hardest subject while you are fresh.'), [
                $this->ask(__('Exams are stressing me'), 'study_stress'), $back,
            ]),
            'tip_time' => $this->say(__('Write down your fixed hours first: school, sleep and meals. Then give each subject two short slots a week. Short and regular works better than long and rare.'), [$back]),
            'study_stress' => $this->say(__('Exam stress is normal, and it usually eases once there is a plan. When is your next exam?'), [
                $this->ask(__('This week'), 'stress_week'), $this->ask(__('Later than that'), 'stress_later'), $back,
            ]),
            'stress_week' => $this->say(__('Then keep it simple. Review past papers and your own notes, skip new material, and sleep properly the night before.'), [$back]),
            'stress_later' => $this->say(__('You have time to plan. List the topics, mark the hard ones, and do a little each day, starting with those.'), [$back]),
            default => null,
        };
    }

    /** Someone browsing without a student account. */
    private function visitor(?string $answer): array
    {
        $account = [$this->go(__('Create an account'), route('register')), $this->go(__('Log in'), route('login')), $this->ask(__('Something else'), 'restart')];

        return match ($answer) {
            'v_school' => $this->say(__('Which year are you in? The eligibility check opens in Grade 12.'), [
                $this->ask(__('Grade 10 or 11'), 'match'), $this->ask(__('Grade 12 or graduated'), 'check'), $this->ask(__('Something else'), 'restart'),
            ]),
            'v_ku' => $this->say(__('Then admission is behind you. I can show what each major leads to, and with an account I can help you plan your studies.'), [
                $this->go(__('Explore KU majors'), route('majors.index')), $this->go(__('Create an account'), route('register')), $this->ask(__('Something else'), 'restart'),
            ]),
            'browse' => $this->say(__('Start with the directory. Open any major to see what you would study, the skills it builds and its published admission requirements.'), [
                $this->go(__('Explore KU majors'), route('majors.index')), $this->ask(__('Something else'), 'restart'),
            ]),
            'decided' => $this->say(__('Search for it and open its page. From there you can check its requirements against your own grades.'), [
                $this->go(__('Find my major'), route('majors.index')), $this->ask(__('Something else'), 'restart'),
            ]),
            'check' => $this->say(__('The check uses your grades, so the first step is a free account. It takes a minute, then I will take you through the rest.'), $account),
            'match' => $this->say(__('I will ask what you enjoy and match it to KU majors. Your answers are saved to your account, so that comes first. It takes a minute.'), $account),
            default => $this->say(__('I can take you through Masari one step at a time. Where are you right now?'), [
                $this->ask(__('I want to see what KU offers'), 'browse'),
                $this->ask(__('I have a major in mind'), 'decided'),
                $this->ask(__('I want to check my eligibility'), 'check'),
                $this->ask(__('I do not know which major suits me'), 'match'),
            ]),
        };
    }

    /**
     * A signed-in student. Masari does four things: study help, interest discovery, KU guidance
     * and study planning. The student picks one, and each asks a short follow-up of its own.
     */
    private function student(User $user, ?string $answer): array
    {
        if ($study = $this->study($user, $answer)) {
            return $study;
        }
        $profile = $user->profile;
        $enrolled = $profile->stage === 'ku';
        $canSit = AdmissionEvaluator::canSitAptitude($profile->stage);
        $back = $this->ask(__('Something else'), 'restart');

        return match ($answer) {
            // Interest discovery
            'match' => $user->recommendations()->exists()
                ? $this->say(__('You already have matches. Open them, or answer again for a fresh look?'), [
                    $this->go(__('See my matches'), route('recommendations')), $this->ask(__('Answer again'), 'rematch'), $back,
                ])
                : $this->student($user, 'rematch'),
            'rematch' => $this->say(__('How much time do you have?'), [
                $this->ask(__('About 10 minutes'), 'long'), $this->ask(__('Just 2 minutes'), 'short'), $back,
            ]),
            'long' => $this->say(__('The full questionnaire has 30 short questions about activities you might enjoy. You can stop at any point and continue later.'), [
                $this->go(__('Start the questionnaire'), route('questionnaire')), $back,
            ]),
            'short' => $this->say(__('Quick Discovery asks about the subjects and activities you like and gives preliminary suggestions. You can take the full questionnaire later for a ranking.'), [
                $this->go(__('Start Quick Discovery'), route('discovery')), $back,
            ]),

            // KU guidance
            'ku' => $this->say(__('What do you need about Kuwait University?'), array_values(array_filter([
                match (true) {
                    $enrolled => ($major = $profile->currentMajor) ? $this->go(__('My major: :major', ['major' => $major->t('name')]), route('majors.show', $major)) : $this->go(__('Choose my current major'), route('profile')),
                    ! $canSit => $this->go(__('See what I will need later'), route('calculator')),
                    $user->admissionResults()->exists() => $this->go(__('Review my eligibility'), route('calculator.results')),
                    default => $this->ask(__('Check my eligibility'), 'check'),
                },
                $this->go(__('Explore KU majors'), route('majors.index')),
                $this->go(__('Compare majors'), route('compare')),
                $this->go(__('Find scholarships'), route('scholarships')),
                $back,
            ]))),
            'check' => $this->say(__('Do you have your aptitude test scores yet?'), [
                $this->ask(__('Yes, I have them'), 'have_scores'), $this->ask(__('Not yet'), 'no_scores'), $back,
            ]),
            'have_scores' => $this->say(__('Good. Enter your school percentage and your scores, then run the check. I will show which majors you meet and the reason for each one.'), [
                $this->go(__('Check my eligibility'), route('calculator')), $back,
            ]),
            'no_scores' => $this->say(__('That is fine. Enter what you have. Masari checks what it can and lists the scores still needed. A missing score is never counted as zero.'), [
                $this->go(__('Check with what I have'), route('calculator')), $back,
            ]),

            // Study planning
            'planning' => $this->say(__('What are you planning for?'), [
                $this->ask(__('This week'), 'tip_time'), $this->ask(__('An exam'), 'study_stress'),
                $enrolled ? $this->ask(__('My semester'), 'plan') : $this->ask(__('Choosing a major'), 'match'), $back,
            ]),
            'plan' => $this->say(__('Tell me what you are planning. Type it in the chat, for example: Help me plan my next semester.'), [$back]),

            default => $this->say(__('Hi :name. What can I help with?', ['name' => $user->first_name ?: $user->name]), $this->functions()),
        };
    }

    /**
     * The four things Masari does, as the student's opening choices.
     *
     * @return array<int,array{label:string,answer:string}>
     */
    public function functions(): array
    {
        return [
            $this->ask(__('Study help'), 'checkin'), $this->ask(__('Interest discovery'), 'match'),
            $this->ask(__('KU guidance'), 'ku'), $this->ask(__('Study planning'), 'planning'),
        ];
    }

    private function say(string $text, array $options = []): array
    {
        return ['role' => 'assistant', 'text' => trim($text), 'links' => [], 'source' => null, 'tag' => 'guide', 'options' => $options];
    }

    private function ask(string $label, string $answer): array
    {
        return ['label' => $label, 'answer' => $answer];
    }

    private function go(string $label, string $url): array
    {
        return ['label' => $label, 'url' => $url];
    }
}
