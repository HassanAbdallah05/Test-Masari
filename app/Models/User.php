<?php

namespace App\Models;

use App\Services\RiasecScorer;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

// "role" is deliberately not fillable: public sign-up can only ever create students.
#[Fillable(['name', 'first_name', 'last_name', 'email', 'password', 'locale', 'companion_name', 'companion_pet', 'profiling_enabled',
    'education_stage', 'actual_stream', 'preferred_stream', 'gender', 'enrolled_major_id', 'onboarded_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'profiling_enabled' => 'boolean', 'onboarded_at' => 'datetime',
            'two_factor_secret' => 'encrypted', 'two_factor_recovery_codes' => 'encrypted:array', 'two_factor_confirmed_at' => 'datetime'];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** The major a current KU student is enrolled in. */
    public function enrolledMajor()
    {
        return $this->belongsTo(Major::class, 'enrolled_major_id');
    }

    /** Interests, favourite subjects, preferences and goals, one row each. */
    public function profileItems()
    {
        return $this->hasMany(StudentProfileItem::class)->orderBy('id');
    }

    /** How many interests the companion picked up that still wait for the student to confirm or remove. */
    public function pendingSuggestions(): int
    {
        return $this->profileItems->where('is_confirmed', false)->count();
    }

    /** @return array<int,string> the favourite subjects the student entered */
    public function getFavoriteSubjectsAttribute(): array
    {
        return $this->confirmed('subject')->map(fn (StudentProfileItem $i) => $i->option_code ?? $i->custom_text)->values()->all();
    }

    /** @return array<int,string> the interests the student entered or confirmed, predefined or in their own words */
    public function getInterestsAttribute(): array
    {
        return $this->confirmed('interest')->map(fn (StudentProfileItem $i) => $i->option_code ?? $i->custom_text)->values()->all();
    }

    /** The career or goal the student has in mind, in their own words. */
    public function getCareerPreferencesAttribute(): ?string
    {
        return $this->confirmed('goal')->first()?->custom_text;
    }

    /**
     * Replaces what the student entered about their likes. Items the companion inferred are left
     * alone: they are confirmed or removed one by one.
     *
     * @param  array<int,string>  $subjects  predefined subjects
     * @param  array<int,string>  $interests  predefined interest areas
     * @param  array<int,string>  $own  interests in the student's own words
     */
    public function rememberLikes(array $subjects, array $interests, ?string $goal, array $own = []): void
    {
        $this->profileItems()->where('is_confirmed', true)->whereNull('tag_id')->delete();
        $rows = array_merge(
            array_map(fn ($v) => ['category' => 'subject', 'option_code' => $v], array_values(array_unique($subjects))),
            array_map(fn ($v) => ['category' => 'interest', 'option_code' => $v], array_values(array_unique($interests))),
            array_map(fn ($v) => ['category' => 'interest', 'custom_text' => $v], array_values(array_unique(array_filter(array_map('trim', $own))))),
            filled($goal) ? [['category' => 'goal', 'custom_text' => trim($goal)]] : [],
        );
        foreach ($rows as $row) {
            $this->profileItems()->create($row + ['is_confirmed' => true]);
        }
        $this->unsetRelation('profileItems');
    }

    private function confirmed(string $category)
    {
        return $this->profileItems->where('category', $category)->where('is_confirmed', true);
    }

    /** The overall percentage for each school grade level the student has entered. */
    public function academicResults()
    {
        return $this->hasMany(AcademicResult::class)->orderBy('grade_level');
    }

    /** Every aptitude test attempt the student has recorded, oldest first. */
    public function aptitudeAttempts()
    {
        return $this->hasMany(AptitudeAttempt::class)->orderBy('id');
    }

    /**
     * The scores the eligibility check runs on: the percentage of the highest grade level entered,
     * and the most recent attempt of each aptitude test. A score that was never entered is null.
     */
    public function getRecordAttribute(): object
    {
        $record = ['school_percentage' => $this->academicResults->last()?->percentage];
        foreach (['english', 'math', 'chemistry', 'arabic'] as $test) {
            $record['apt_'.$test] = $this->aptitudeAttempts->where('test_type', $test)->last()?->score;
        }

        return (object) $record;
    }

    /**
     * Saves the scores from a form. An empty field removes what was saved for it; a changed
     * aptitude score is kept as a new attempt, so earlier attempts are not lost.
     *
     * @param  array<string,float|int|string|null>  $scores  school_percentage, apt_english, apt_math, ...
     */
    public function saveScores(array $scores): void
    {
        $level = ['grade10' => 10, 'grade11' => 11][$this->education_stage] ?? 12;
        if (array_key_exists('school_percentage', $scores)) {
            $scores['school_percentage'] === null
                ? $this->academicResults()->delete()
                : $this->academicResults()->updateOrCreate(['grade_level' => $level], ['percentage' => (float) $scores['school_percentage']]);
        }
        foreach (['english', 'math', 'chemistry', 'arabic'] as $test) {
            if (! array_key_exists('apt_'.$test, $scores)) {
                continue;
            }
            $score = $scores['apt_'.$test];
            $latest = $this->aptitudeAttempts()->where('test_type', $test)->latest('id')->first();
            if ($score === null) {
                $this->aptitudeAttempts()->where('test_type', $test)->delete();
            } elseif (! $latest || abs($latest->score - (float) $score) > 0.001) {
                $this->aptitudeAttempts()->create(['test_type' => $test, 'score' => (float) $score]);
            }
        }
        $this->unsetRelation('academicResults')->unsetRelation('aptitudeAttempts');
    }

    public function savedMajors()
    {
        return $this->belongsToMany(Major::class, 'favorite_majors')->withPivot('created_at');
    }

    /** Saved calculations: the latest result per major and check type. */
    public function calculatorResults()
    {
        return $this->hasMany(CalculatorResult::class);
    }

    /**
     * The student's saved eligibility check as a whole: what was entered, how many majors fell in
     * each status, and when. Null when no check is saved.
     *
     * @return object{inputs:array,summary:array,saved_at:Carbon}|null
     */
    public function eligibility(): ?object
    {
        $rows = $this->calculatorResults()->where('calculator_type', 'admission')->get();
        if ($rows->isEmpty()) {
            return null;
        }

        return (object) [
            'inputs' => $rows->sortByDesc('saved_at')->first()->input_snapshot,
            'summary' => $rows->countBy(fn (CalculatorResult $r) => $r->output_snapshot['status'] ?? 'not_checked')->all(),
            'saved_at' => $rows->max('saved_at'),
        ];
    }

    /** Answers to the optional interest questionnaire, one row per question. */
    public function answers()
    {
        return $this->hasMany(StudentAnswer::class);
    }

    /** @return array<int,int> question id => answer (0-4), for the questions answered so far */
    public function profilerAnswers(): array
    {
        return $this->answers()->pluck('response_value', 'item_id')->mapWithKeys(fn ($value, $item) => [(int) $item => (int) $value])->all();
    }

    /**
     * The six interest scores, once every question has an answer; null while the questionnaire is unfinished.
     *
     * @return array<string,int>|null
     */
    public function interestScores(): ?array
    {
        $answers = $this->profilerAnswers();

        return count($answers) >= count(config('masari.questionnaire.items')) ? app(RiasecScorer::class)->score($answers) : null;
    }

    public function chats()
    {
        return $this->hasMany(Conversation::class)->latest('id');
    }

    public function documents()
    {
        return $this->hasMany(Document::class)->latest('id');
    }

    public function recommendations()
    {
        return $this->hasMany(RecommendationRun::class)->latest('id');
    }
}
