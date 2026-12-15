<?php

namespace App\Services\Assistant;

use App\Models\Career;
use App\Models\Major;
use App\Models\User;
use App\Services\AdmissionEvaluator;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * The functions the assistant is allowed to use. They read approved catalogue data and,
 * for a signed-in student, only that student's own records. Nothing here writes data.
 */
class AssistantTools
{
    public function __construct(private AdmissionEvaluator $evaluator) {}

    /**
     * Every action the assistant takes passes through here. Only actions on the approved allowlist
     * (config masari.assistant.actions) run; the assistant itself never touches the database.
     */
    public function run(string $action, callable $do): mixed
    {
        if (! in_array($action, config('masari.assistant.actions', []), true)) {
            throw new RuntimeException("Assistant action [$action] is not on the allowlist.");
        }

        return $do();
    }

    public function allows(string $action): bool
    {
        return in_array($action, config('masari.assistant.actions', []), true);
    }

    /** @return Collection<int,Major> */
    public function majors(): Collection
    {
        return Major::offered()->with(['college', 'courses', 'skills', 'careers', 'rule'])->orderBy('name_en')->get();
    }

    /** @return Collection<int,Career> */
    public function careers(): Collection
    {
        return Career::with('majors')->orderBy('title_en')->get();
    }

    /** Plain-language admission requirements for a major, from its published rule. */
    public function requirements(Major $major): ?string
    {
        $rule = $major->rule;
        if (! $rule) {
            return null;
        }
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%';
        $lines = [];
        $lines[] = count($rule->weights) > 1
            ? __('Equivalent average').': '.collect($rule->weights)->map(fn ($w, $k) => AdmissionEvaluator::componentLabel($k).' '.$pct($w * 100))->join(__(', '))
            : __('Admission is by high-school percentage. No aptitude test counts toward it.');
        $lines[] = __('Minimum to apply').': '.__('Science :s% · Arts :a%', ['s' => AdmissionEvaluator::generalMinimum()['science'], 'a' => AdmissionEvaluator::generalMinimum()['arts']]);
        if ($rule->min_school !== null) {
            $lines[] = __('College minimum').': '.__(':min or higher in the high-school certificate.', ['min' => $pct($rule->min_school)]);
        }
        foreach ($rule->min_tests ?? [] as $key => $min) {
            $lines[] = AdmissionEvaluator::componentLabel($key).': ≥ '.$pct($min);
        }

        return implode("\n", $lines);
    }

    /** Counts per eligibility status for the student's saved information. */
    public function eligibilitySummary(User $user): array
    {
        return $this->evaluator->evaluateAll($this->evaluator->inputsFor($user))->countBy('status')->all();
    }

    /** The student's latest saved recommendation as an ordered list of majors. */
    public function recommendedMajors(User $user): Collection
    {
        $latest = $user->recommendations()->first();
        if (! $latest) {
            return collect();
        }
        $ids = collect($latest->items)->pluck('major_id');

        return Major::with('college')->whereIn('id', $ids)->get()->sortBy(fn ($m) => $ids->search($m->id))->values();
    }
}
