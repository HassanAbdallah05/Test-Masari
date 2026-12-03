<?php

namespace App\Http\Controllers;

use App\Models\AdmissionResult;
use App\Models\Major;
use App\Models\Recommendation;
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
        if (in_array($user->profile->stage, ['grade10', 'grade11'], true)) {
            $savedIds = $user->savedMajors()->pluck('majors.id')->all();
            $plan = Major::with(['college', 'rule'])->orderBy('name_en')->get()
                ->sortByDesc(fn (Major $m) => in_array($m->id, $savedIds, true))->values()
                ->map(fn (Major $m) => ['major' => $m, 'saved' => in_array($m->id, $savedIds, true), 'needs' => $evaluator->requirements($m, $user->profile->stream)]);
        }

        return view('tools.calculator', [
            'plan' => $plan,
            'profile' => $request->user()->profile, 'record' => $request->user()->record,
            'history' => $request->user()->admissionResults()->take(5)->get(),
            'canSit' => AdmissionEvaluator::canSitAptitude($request->user()->profile->stage),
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
        $user->profile()->updateOrCreate([], ['stage' => $in['stage'], 'stream' => $in['stream']]);
        $user->record()->updateOrCreate([], collect($in)->only(array_values(AdmissionEvaluator::COMPONENTS))->all());

        $results = $evaluator->evaluateAll($in);
        $result = $user->admissionResults()->create([
            'inputs' => $in,
            'summary' => $results->countBy('status')->all(),
        ]);

        // Eligibility never changes the recommendations: suitability and admission are separate questions.
        return redirect()->route('calculator.results', $result)->with('done', 'check');
    }

    public function results(Request $request, AdmissionEvaluator $evaluator, ?AdmissionResult $result = null)
    {
        $result ??= $request->user()->admissionResults()->first();
        if (! $result) {
            return redirect()->route('calculator');
        }
        abort_unless($result->user_id === $request->user()->id, 403);

        return view('tools.results', [
            'result' => $result, 'in' => $result->inputs,
            'results' => $evaluator->evaluateAll($result->inputs)->groupBy('status'),
            'savedIds' => $request->user()->savedMajors()->pluck('majors.id')->all(),
            'hasAssessment' => $request->user()->questionnaireResults()->exists(),
        ]);
    }

    public function questionnaire(Request $request, RiasecScorer $scorer)
    {
        // The questions are asked by the companion in the chat. This page only shows a saved result.
        $latest = $request->user()->questionnaireResults()->first();
        if (! $latest || $request->boolean('retake')) {
            return redirect()->route('chat', ['answer' => $latest ? 'profiler_again' : 'profiler_start', 'label' => __('Interest profiler')]);
        }

        return view('tools.questionnaire', [
            'items' => config('masari.questionnaire.items'),
            'latest' => $request->user()->questionnaireResults()->first(),
            'max' => $scorer->maxPerDimension(),
        ]);
    }

    public function storeQuestionnaire(Request $request, RiasecScorer $scorer)
    {
        $ids = collect(config('masari.questionnaire.items'))->pluck('id');
        $rules = ['answers' => ['required', 'array', 'size:'.$ids->count()]];
        foreach ($ids as $id) {
            $rules["answers.$id"] = ['required', 'integer', 'between:0,4'];
        }
        $answers = $request->validate($rules, ['answers.*' => __('Answer every question before finishing.'), 'answers.*.*' => __('Answer every question before finishing.')])['answers'];

        $request->user()->questionnaireResults()->create([
            'answers' => $answers, 'scores' => $scorer->score($answers),
            'version' => config('masari.questionnaire.version'),
        ]);

        // The profiler is for self-discovery only; it never produces or changes recommendations.
        return redirect()->route('questionnaire')->with('status', __('Questionnaire saved.'));
    }

    public function recommendations(Request $request, AdmissionEvaluator $evaluator)
    {
        $user = $request->user();
        $runs = $user->recommendations()->get();
        $ids = $runs->flatMap(fn ($run) => array_column($run->items, 'major_id'))->unique();

        return view('tools.recommendations', [
            'latest' => $runs->first(), 'history' => $runs->slice(1)->values(),
            'majors' => Major::with(['college', 'rule'])->whereIn('id', $ids)->get()->keyBy('id'),
            // Admission is checked separately and shown beside each suggestion; it never changes the order.
            'in' => $evaluator->inputsFor($user), 'evaluator' => $evaluator, 'stage' => $user->profile->stage,
            'savedIds' => $user->savedMajors()->pluck('majors.id')->all(),
        ]);
    }

    /** The student removes one dated set of recommendations from their history. */
    public function forgetRecommendation(Request $request, Recommendation $recommendation)
    {
        abort_unless($recommendation->user_id === $request->user()->id, 404);
        $recommendation->delete();

        return redirect()->route('recommendations')->with('status', __('Removed from your history.'));
    }
}
