<?php

namespace App\Http\Controllers;

use App\Models\AdmissionResult;
use App\Models\Major;
use App\Services\AdmissionEvaluator;
use App\Services\RecommendationService;
use App\Services\RiasecScorer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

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

    public function calculate(Request $request, AdmissionEvaluator $evaluator, RecommendationService $recommendations)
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

        // New scores can change which majors are open, so saved recommendations follow (journey 12).
        $user->unsetRelation('profile')->unsetRelation('record');
        $before = $user->recommendations()->first()?->id;
        $after = $recommendations->refresh($user)?->id;

        return redirect()->route('calculator.results', $result)->with('done', 'check')->with('recommendations_updated', $after !== null && $after !== $before);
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
            return redirect()->route('chat', ['answer' => $latest ? 'interest_again' : 'interest_start', 'label' => __('Find majors that match me')]);
        }

        return view('tools.questionnaire', [
            'items' => config('masari.questionnaire.items'),
            'latest' => $request->user()->questionnaireResults()->first(),
            'max' => $scorer->maxPerDimension(),
        ]);
    }

    public function storeQuestionnaire(Request $request, RiasecScorer $scorer, RecommendationService $recommendations)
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

        // Finishing the questionnaire leads straight to the result (journey 13).
        if ($recommendations->refresh($request->user())) {
            return redirect()->route('recommendations')->with('done', 'questionnaire');
        }

        return redirect()->route('questionnaire')->with('status', __('Questionnaire saved.'));
    }

    public function recommendations(Request $request, RecommendationService $service, AdmissionEvaluator $evaluator)
    {
        $user = $request->user();
        $latest = $user->recommendations()->first();
        $majors = $latest
            ? Major::with(['college', 'careers', 'courses', 'rule', 'mapping'])->whereIn('id', collect($latest->items)->pluck('major_id'))->get()->keyBy('id')
            : collect();

        return view('tools.recommendations', [
            'latest' => $latest, 'majors' => $majors, 'blockers' => $service->blockers($user),
            'assessment' => $user->questionnaireResults()->first(),
            'hasCheck' => $user->admissionResults()->exists(),
            'eligibleOnly' => $latest?->basis === 'full' && $latest->rule_cycle !== null,
            'questions' => collect(config('masari.questionnaire.items'))->keyBy('id'),
            'in' => $evaluator->inputsFor($user), 'evaluator' => $evaluator,
            'savedIds' => $user->savedMajors()->pluck('majors.id')->all(),
        ]);
    }

    public function generate(Request $request, RecommendationService $service)
    {
        if ($service->blockers($request->user())) {
            return back();
        }
        try {
            $before = $request->user()->recommendations()->first()?->id;
            $same = $service->generate($request->user())->id === $before;
        } catch (Throwable $e) {
            report($e);

            // Never fall back to made-up results when ranking or verification fails.
            return back()->withErrors(['generate' => __('Recommendations could not be produced right now. Nothing was saved. Try again later.')]);
        }

        return redirect()->route('recommendations')->with('status', $same
            ? __('Nothing has changed since your last ranking, so it is shown again.')
            : __('New recommendations are ready.'));
    }
}
