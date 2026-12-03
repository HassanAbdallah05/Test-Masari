<?php

namespace App\Http\Controllers;

use App\Models\Major;
use App\Models\RecommendationRun;
use App\Services\AdmissionEvaluator;
use App\Services\RiasecScorer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ToolsController extends Controller
{
    public function calculator(Request $request, AdmissionEvaluator $evaluator)
    {
        $user = $request->user();
        // Before Grade 12 nothing can be checked, so the page explains what each major will ask for.
        $plan = collect();
        if (in_array($user->education_stage, ['grade10', 'grade11'], true)) {
            $savedIds = $user->savedMajors()->pluck('majors.id')->all();
            $plan = Major::with(['college', 'rule'])->orderBy('name_en')->get()
                ->sortByDesc(fn (Major $m) => in_array($m->id, $savedIds, true))->values()
                ->map(fn (Major $m) => ['major' => $m, 'saved' => in_array($m->id, $savedIds, true), 'needs' => $evaluator->requirements($m, $user->actual_stream)]);
        }

        return view('tools.calculator', [
            'plan' => $plan,
            'profile' => $request->user(), 'record' => $request->user()->record,
            'canSit' => AdmissionEvaluator::canSitAptitude($request->user()->education_stage),
        ]);
    }

    public function calculate(Request $request, AdmissionEvaluator $evaluator)
    {
        $score = ['nullable', 'numeric', 'min:0', 'max:100'];
        $data = $request->validate([
            'stage' => ['required', Rule::in(config('masari.admission.aptitude_stages'))],
            'stream' => ['nullable', Rule::in(array_keys(config('masari.streams')))],
            'school_percentage' => $score, 'apt_english' => $score, 'apt_math' => $score, 'apt_chemistry' => $score, 'apt_arabic' => $score,
        ]);
        $in = collect($data)->map(fn ($v) => $v === '' ? null : $v)->all() + ['stream' => null];
        foreach (AdmissionEvaluator::COMPONENTS as $key => $column) {
            $in[$column] = isset($in[$column]) && in_array($key, AdmissionEvaluator::collected(), true) ? (float) $in[$column] : null;
        }

        // The calculator works on the saved academic record, so keep the two in step.
        $user = $request->user();
        $user->update(['education_stage' => $in['stage'], 'actual_stream' => $in['stream']]);
        $user->saveScores(collect($in)->only(array_values(AdmissionEvaluator::COMPONENTS))->all());

        // The latest actual result for each major is saved, with the rule version it was checked against.
        // Eligibility never changes the recommendations: suitability and admission are separate questions.
        $evaluator->saveResults($user, $in);

        return redirect()->route('calculator.results')->with('done', 'check');
    }

    public function results(Request $request, AdmissionEvaluator $evaluator)
    {
        $check = $request->user()->eligibility();
        if (! $check) {
            return redirect()->route('calculator');
        }
        $results = $evaluator->evaluateAll($check->inputs);
        // A saved result names the rule version it used, so one checked against an older version can be told apart.
        $current = $results->mapWithKeys(fn ($r) => [$r['major']->id => $r['rule']?->id]);
        $outdated = $request->user()->calculatorResults()->where('calculator_type', 'admission')->with('rules')->get()
            ->contains(fn ($saved) => $current->get($saved->target_major_id) && ! $saved->rules->contains('id', $current->get($saved->target_major_id)));

        return view('tools.results', [
            'result' => $check, 'in' => $check->inputs, 'outdated' => $outdated,
            'results' => $results->groupBy('status'),
            'savedIds' => $request->user()->savedMajors()->pluck('majors.id')->all(),
            'hasAssessment' => $request->user()->interestScores() !== null,
        ]);
    }

    /** The student deletes their saved eligibility results. Their grades stay until they remove those too. */
    public function forgetResults(Request $request)
    {
        $request->user()->calculatorResults()->where('calculator_type', 'admission')->delete();

        return redirect()->route('calculator')->with('status', __('Your saved eligibility results were deleted.'));
    }

    public function questionnaire(Request $request, RiasecScorer $scorer)
    {
        // The questions are asked by the companion in the chat. This page only shows the finished result.
        $scores = $request->user()->interestScores();
        if (! $scores || $request->boolean('retake')) {
            return redirect()->route('chat', ['answer' => $request->boolean('retake') ? 'profiler_again' : 'profiler_start', 'label' => __('Interest profiler')]);
        }

        return view('tools.questionnaire', ['scores' => $scores, 'max' => $scorer->maxPerDimension()]);
    }

    public function recommendations(Request $request, AdmissionEvaluator $evaluator)
    {
        $user = $request->user();
        $runs = $user->recommendations()->with('majors')->get();
        $ids = $runs->flatMap(fn ($run) => array_column($run->items, 'major_id'))->unique();

        return view('tools.recommendations', [
            'latest' => $runs->first(), 'history' => $runs->slice(1)->values(),
            'majors' => Major::with(['college', 'rule'])->whereIn('id', $ids)->get()->keyBy('id'),
            // Admission is checked separately and shown beside each suggestion; it never changes the order.
            'in' => $evaluator->inputsFor($user), 'evaluator' => $evaluator, 'stage' => $user->education_stage,
            'savedIds' => $user->savedMajors()->pluck('majors.id')->all(),
        ]);
    }

    /** The student removes one dated set of recommendations from their history. */
    public function forgetRecommendation(Request $request, RecommendationRun $recommendation)
    {
        abort_unless($recommendation->user_id === $request->user()->id, 404);
        $recommendation->delete();

        return redirect()->route('recommendations')->with('status', __('Removed from your history.'));
    }
}
