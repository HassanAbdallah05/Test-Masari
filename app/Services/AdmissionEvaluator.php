<?php

namespace App\Services;

use App\Models\CalculatorResult;
use App\Models\KuRule;
use App\Models\Major;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Deterministic admission checking against stored rules. The AI API never takes part.
 *
 * What is checked, following Kuwait University's published table of aptitude tests and weights:
 *  - that the college admits the student's high-school stream;
 *  - the minimum high-school percentage to apply, by stream;
 *  - the college's own minimum high-school percentage, where one is published;
 *  - that every aptitude test in the college's equivalent average has a score, and any minimum for it;
 *  - the equivalent average itself, shown as a value. KU publishes no fixed cut-off for it:
 *    final admission depends on competition for seats.
 *
 * Grade 10 and Grade 11 students cannot sit the aptitude tests yet, so nothing is checked for them.
 */
class AdmissionEvaluator
{
    public const MEETS = 'meets';

    public const NOT_MET = 'not_met';

    public const INSUFFICIENT = 'insufficient';

    public const NOT_CHECKED = 'not_checked';

    /** rule weight key => academic record column */
    public const COMPONENTS = [
        'school' => 'school_percentage',
        'english' => 'apt_english',
        'math' => 'apt_math',
        'chemistry' => 'apt_chemistry',
        'arabic' => 'apt_arabic',
    ];

    /**
     * Rule components Masari collects from students: the school percentage and the configured tests.
     *
     * @return array<int,string>
     */
    public static function collected(): array
    {
        return array_merge(['school'], config('masari.admission.tests', []));
    }

    /**
     * Academic record columns shown in forms, in order.
     *
     * @return array<string,string> column => label
     */
    public static function fields(): array
    {
        return collect(self::collected())->mapWithKeys(fn ($key) => [self::COMPONENTS[$key] => self::componentLabel($key)])->all();
    }

    public static function componentLabel(string $key): string
    {
        return match ($key) {
            'school' => __('High-school percentage'),
            'english' => __('English aptitude test'),
            'math' => __('Mathematics aptitude test'),
            'chemistry' => __('Chemistry aptitude test'),
            'arabic' => __('Arabic aptitude test'),
            default => $key,
        };
    }

    /** Aptitude tests are open to Grade 12 students and graduates only. */
    public static function canSitAptitude(?string $stage): bool
    {
        return in_array($stage, config('masari.admission.aptitude_stages'), true);
    }

    /** Snapshot of the inputs the checks run on. Missing values stay null, never zero. */
    public function inputsFor(User $user): array
    {
        $in = ['stage' => $user->education_stage, 'stream' => $user->actual_stream];
        foreach (self::COMPONENTS as $key => $column) {
            $usable = in_array($key, self::collected(), true) && ($key === 'school' || self::canSitAptitude($in['stage']));
            $in[$column] = $usable ? $user->record->{$column} : null;
        }

        return $in;
    }

    /**
     * Checks one major. With $expected the stage is not a barrier: the calculator lets a student
     * before Grade 12 try the grades they expect, and shows the result as expected, never as final.
     */
    public function evaluate(array $in, Major $major, bool $expected = false): array
    {
        $rule = $major->rule;
        $out = ['major' => $major, 'rule' => $rule, 'status' => self::INSUFFICIENT, 'equivalent' => null, 'checks' => [], 'missing' => [], 'formula' => null, 'note' => null];

        // "Not checked" means Masari cannot run the check at all: the stage is too early, or the
        // major has no verified rule. "Not yet determined" means the student still owes information.
        if ((! $expected && ! self::canSitAptitude($in['stage'] ?? null)) || ! $rule) {
            $out['status'] = self::NOT_CHECKED;
            $out['note'] = $rule ? null : __('No verified rule yet.');

            return $out;
        }
        // A major that counts a test Masari does not ask for cannot be judged either way.
        $uncollected = array_diff(array_keys($rule->weights), self::collected());
        if ($uncollected) {
            $out['status'] = self::NOT_CHECKED;
            $out['note'] = __('This major also counts the :tests, which Masari does not collect yet.', ['tests' => collect($uncollected)->map(fn ($key) => self::componentLabel($key))->join(__(', '))]);

            return $out;
        }

        $failed = false;
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
        $school = $in['school_percentage'] ?? null;
        $stream = $in['stream'] ?? null;

        // 1. The streams the college admits
        if ($rule->streams && $stream) {
            $ok = in_array($stream, $rule->streams, true);
            $failed = $failed || ! $ok;
            $out['checks'][] = ['label' => __('Academic stream'), 'state' => $ok ? 'ok' : 'fail', 'detail' => self::streamsLabel($rule->streams)];
        }

        // 2. Minimum to apply, by stream. Some colleges hold every applicant to one stream's minimum.
        $minStream = $stream ? ($rule->min_as ?? $stream) : null;
        $min = $minStream ? (self::generalMinimum()[$minStream] ?? null) : null;
        if (! $stream) {
            $out['missing'][] = __('Academic stream');
        }
        if ($school === null) {
            $out['missing'][] = self::componentLabel('school');
        }
        if ($min !== null && $school !== null) {
            $ok = $school >= $min;
            $failed = $failed || ! $ok;
            $out['checks'][] = ['label' => __('Minimum to apply'), 'state' => $ok ? 'ok' : 'fail',
                'detail' => $minStream === $stream
                    ? __(':stream needs :min or higher. Yours: :mine', ['stream' => __(config("masari.streams.$stream")), 'min' => $pct($min), 'mine' => $pct($school)])
                    : __('This college needs :min or higher from every applicant. Yours: :mine', ['min' => $pct($min), 'mine' => $pct($school)])];
        } else {
            $out['checks'][] = ['label' => __('Minimum to apply'), 'state' => 'unknown', 'detail' => __('Needs your stream and high-school percentage.')];
        }

        // 3. College minimum for the high-school percentage
        if ($rule->min_school !== null) {
            if ($school === null) {
                $out['checks'][] = ['label' => __('College minimum'), 'state' => 'unknown', 'detail' => __(':min or higher in the high-school certificate.', ['min' => $pct($rule->min_school)])];
            } else {
                $ok = $school >= $rule->min_school;
                $failed = $failed || ! $ok;
                $out['checks'][] = ['label' => __('College minimum'), 'state' => $ok ? 'ok' : 'fail',
                    'detail' => __(':min or higher in the high-school certificate.', ['min' => $pct($rule->min_school)])];
            }
        }

        // 4. Aptitude tests that count toward the equivalent average
        $sum = 0.0;
        $complete = true;
        foreach ($rule->weights as $key => $weight) {
            $value = $in[self::COMPONENTS[$key] ?? ''] ?? null;
            if ($value === null || $value === '') {
                $complete = false;
                if ($key !== 'school') {
                    $out['missing'][] = self::componentLabel($key);
                    $out['checks'][] = ['label' => self::componentLabel($key), 'state' => 'unknown', 'detail' => __('Required. No score entered.')];
                }

                continue;
            }
            $sum += (float) $value * (float) $weight;
            $testMin = $rule->min_tests[$key] ?? null;
            if ($testMin !== null) {
                $ok = $value >= $testMin;
                $failed = $failed || ! $ok;
                $out['checks'][] = ['label' => self::componentLabel($key), 'state' => $ok ? 'ok' : 'fail',
                    'detail' => __(':min or higher needed. Yours: :mine', ['min' => $pct($testMin), 'mine' => $pct($value)])];
            }
        }

        $out['formula'] = collect($rule->weights)->map(fn ($wgt, $key) => self::componentLabel($key).' × '.$pct($wgt * 100))->join(' + ');
        if ($complete) {
            $out['equivalent'] = round($sum, 2);
        }

        $out['missing'] = array_values(array_unique($out['missing']));
        $out['status'] = $failed ? self::NOT_MET : (empty($out['missing']) ? self::MEETS : self::INSUFFICIENT);

        return $out;
    }

    /**
     * Says which high-school streams a college admits.
     *
     * @param  array<int,string>  $streams
     */
    public static function streamsLabel(array $streams): string
    {
        return count($streams) === 1
            ? __('Admits :stream graduates only.', ['stream' => __(config('masari.streams.'.$streams[0]))])
            : __('Admits both science and arts stream graduates.');
    }

    /**
     * The minimum high-school percentage to apply, by stream, from the approved KU-wide rule.
     *
     * @return array<string,float>
     */
    public static function generalMinimum(): array
    {
        static $cached = null;

        return $cached ??= (KuRule::generalMinimum()?->rule_definition['minimum_by_stream'] ?? config('masari.admission.general_min'));
    }

    /**
     * Runs the check on a student's actual scores for one major and saves it as that major's
     * latest result, with the exact rule versions it was checked against. A hypothetical check is
     * never saved: call evaluate() for that.
     *
     * @return array<string,mixed> the result, as evaluate() returns it
     */
    public function saveResult(User $user, array $in, Major $major): array
    {
        $result = $this->evaluate($in, $major);
        $general = KuRule::generalMinimum();
        $saved = CalculatorResult::updateOrCreate(
            ['user_id' => $user->id, 'target_major_id' => $major->id, 'calculator_type' => 'admission'],
            ['input_mode' => 'actual', 'input_snapshot' => $in, 'saved_at' => now(),
                'output_snapshot' => collect($result)->only(['status', 'equivalent', 'checks', 'missing', 'formula', 'note'])->all()
                    + ['academic_year' => $result['rule']?->academic_year, 'rule_version' => $result['rule']?->version_number]],
        );
        $saved->rules()->sync(array_filter([$result['rule']?->id, $general?->id]));

        return $result;
    }

    /**
     * Saves the latest actual result for every major.
     *
     * @return Collection<int,array>
     */
    public function saveResults(User $user, array $in): Collection
    {
        return Major::offered()->with(['college', 'rule'])->orderBy('name_en')->get()->map(fn (Major $m) => $this->saveResult($user, $in, $m));
    }

    /**
     * Whether a saved result no longer reflects today: the rule it was checked against has been
     * replaced, or the student has since changed the scores it used.
     */
    public function isOutdated(CalculatorResult $saved, User $user): bool
    {
        $current = $saved->major?->rule?->id;
        $ruleChanged = $current && ! $saved->rules->contains('id', $current);
        $now = $this->inputsFor($user);
        $inputsChanged = collect($saved->input_snapshot)->only(array_keys($now))->all() != $now;

        return $ruleChanged || $inputsChanged;
    }

    /** What a single condition's state is called. */
    public static function conditionLabel(string $state): string
    {
        return match ($state) {
            'ok' => __('Met'),
            'fail' => __('Not met'),
            default => __('Cannot determine'),
        };
    }

    /** @return Collection<int,array> */
    public function evaluateAll(array $in): Collection
    {
        return Major::offered()->with(['college', 'rule'])->orderBy('name_en')->get()
            ->map(fn (Major $m) => $this->evaluate($in, $m));
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::MEETS => __('Meets checked requirements'),
            self::NOT_MET => __('Does not meet checked requirements'),
            self::NOT_CHECKED => __('Not checked'),
            default => __('Cannot determine'),
        };
    }

    /** One plain sentence saying what a status means for the student. */
    public static function statusHelp(string $status): string
    {
        return match ($status) {
            self::MEETS => __('You meet every requirement Masari can check. Seats are competitive, so this is not an admission decision.'),
            self::NOT_MET => __('At least one checked requirement is not met. The breakdown shows which one.'),
            self::NOT_CHECKED => __('Masari cannot check this major yet.'),
            default => __('Masari still needs information from you to finish this check.'),
        };
    }

    /**
     * What a major asks for, without judging anyone: used to plan ahead before Grade 12.
     *
     * @return array{formula:string,minimums:array<int,string>,needs:array<int,string>}|null
     */
    public function requirements(Major $major, ?string $stream = null): ?array
    {
        $rule = $major->rule;
        if (! $rule) {
            return null;
        }
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
        $general = self::generalMinimum();
        $minimums = $rule->streams ? [__('Academic stream').': '.self::streamsLabel($rule->streams)] : [];
        $minimums[] = match (true) {
            $rule->min_as !== null => __('Minimum to apply').': '.__(':min or higher from every applicant.', ['min' => $pct($general[$rule->min_as])]),
            $stream && isset($general[$stream]) => __('Minimum to apply').': '.__(':stream needs :min or higher.', ['stream' => __(config("masari.streams.$stream")), 'min' => $pct($general[$stream])]),
            $rule->streams && count($rule->streams) === 1 => __('Minimum to apply').': '.__(':min or higher.', ['min' => $pct($general[$rule->streams[0]])]),
            default => __('Minimum to apply').': '.__('Science :s% · Arts :a%', ['s' => $general['science'], 'a' => $general['arts']]),
        };
        if ($rule->min_school !== null) {
            $minimums[] = __('College minimum').': '.__(':min or higher in the high-school certificate.', ['min' => $pct($rule->min_school)]);
        }
        foreach ($rule->min_tests ?? [] as $key => $min) {
            $minimums[] = self::componentLabel($key).': '.__(':min or higher.', ['min' => $pct($min)]);
        }

        return [
            'formula' => collect($rule->weights)->map(fn ($w, $key) => self::componentLabel($key).' × '.$pct($w * 100))->join(' + '),
            'minimums' => $minimums,
            'needs' => collect($rule->weights)->keys()->map(fn ($key) => $key === 'school' ? __('Final high-school percentage') : self::componentLabel($key))->all(),
        ];
    }
}
