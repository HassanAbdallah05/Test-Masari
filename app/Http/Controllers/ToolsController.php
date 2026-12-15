<?php

namespace App\Http\Controllers;

use App\Models\Major;
use App\Models\RecommendationRun;
use App\Services\AdmissionEvaluator;
use App\Services\Assistant\InterestDiscovery;
use App\Services\RiasecScorer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ToolsController extends Controller
{
    /**
     * The calculator. Open to everyone from Grade 10: the student picks a major and enters the
     * scores they have, or the ones they expect. Nothing is saved until a signed-in student who
     * can already sit the aptitude tests chooses to save the result. A current KU student has
     * no admission to check, so they get the GPA calculator instead.
     */
    public function calculator(Request $request)
    {
        $user = $request->user()?->isAdmin() === false ? $request->user() : null;
        if ($user?->education_stage === 'ku') {
            return redirect()->route('calculator.gpa');
        }
        $stages = config('masari.admission.calculator_stages');
        $asked = (string) $request->query('major');
        // "Edit inputs" on an unsaved result brings back what was typed, not what is in the profile.
        $typed = $request->boolean('edit') ? $request->session()->get('calculator_inputs') : null;

        return view('tools.calculator', [
            'student' => $user, 'stages' => $stages,
            'stage' => $typed['stage'] ?? (in_array($user?->education_stage, $stages, true) ? $user->education_stage : 'grade12'),
            'stream' => $typed ? $typed['stream'] : $user?->actual_stream,
            'record' => $typed ? (object) $typed : ($user?->record ?? (object) []),
            'majors' => Major::offered()->with(['college', 'rule'])->orderBy('name_en')->get(),
            'picked' => Major::where('slug', $asked)->orWhere('id', ctype_digit($asked) ? (int) $asked : 0)->value('id'),
            'hasResults' => (bool) $user?->calculatorResults()->where('calculator_type', 'admission')->exists(),
        ]);
    }

    public function calculate(Request $request, AdmissionEvaluator $evaluator)
    {
        $score = ['nullable', 'numeric', 'min:0', 'max:100'];
        $data = $request->validate([
            'major_id' => ['required', 'exists:majors,id'],
            'stage' => ['required', Rule::in(config('masari.admission.calculator_stages'))],
            'stream' => ['nullable', Rule::in(array_keys(config('masari.streams')))],
            'school_percentage' => $score, 'apt_english' => $score, 'apt_math' => $score, 'apt_chemistry' => $score, 'apt_arabic' => $score,
        ], ['major_id.*' => __('Choose a major to check.')]);
        $in = ['stage' => $data['stage'], 'stream' => $data['stream'] ?? null];
        foreach (AdmissionEvaluator::COMPONENTS as $key => $column) {
            $in[$column] = isset($data[$column]) && $data[$column] !== '' && in_array($key, AdmissionEvaluator::collected(), true) ? (float) $data[$column] : null;
        }
        $major = Major::offered()->with(['college', 'rule'])->findOrFail($data['major_id']);
        $user = $request->user()?->isAdmin() === false ? $request->user() : null;
        // Before Grade 12 the scores can only be expected ones, so the result is never kept as an actual one.
        $canSave = $user && AdmissionEvaluator::canSitAptitude($in['stage']);

        // The result is worked out and shown. It is saved only when the student asks for that.
        if (! $canSave || ! $request->boolean('save')) {
            $request->session()->put('calculator_inputs', $in);

            return view('tools.result', [
                'r' => $evaluator->evaluate($in, $major, expected: true), 'in' => $in, 'major' => $major, 'canSave' => $canSave,
                'kind' => AdmissionEvaluator::canSitAptitude($in['stage']) ? 'unsaved' : 'expected',
                'savedAt' => null, 'outdated' => false, 'ruleVersion' => $major->rule?->version_number, 'year' => $major->rule?->academic_year,
            ]);
        }

        // Saving keeps the student's scores for reuse and the latest result for this major.
        $user->update(['education_stage' => $in['stage'], 'actual_stream' => $in['stream']]);
        $user->saveScores(collect($in)->only(array_values(AdmissionEvaluator::COMPONENTS))->all());
        $evaluator->saveResult($user, $in, $major);

        return redirect()->route('calculator.result', $major)->with('done', 'check');
    }

    /** One saved result: the latest actual check for a major, exactly as it was shown. */
    public function result(Request $request, Major $major, AdmissionEvaluator $evaluator)
    {
        $saved = $request->user()->calculatorResults()->where('calculator_type', 'admission')->where('target_major_id', $major->id)->with(['rules', 'major.rule'])->first();
        if (! $saved) {
            return redirect()->route('calculator', ['major' => $major->slug]);
        }
        $major->load(['college', 'rule']);

        return view('tools.result', [
            'r' => $saved->output_snapshot + ['major' => $major, 'rule' => $major->rule, 'equivalent' => null, 'checks' => [], 'missing' => [], 'formula' => null, 'note' => null],
            'in' => $saved->input_snapshot, 'major' => $major, 'kind' => 'saved', 'canSave' => false, 'savedAt' => $saved->saved_at,
            'outdated' => $evaluator->isOutdated($saved, $request->user()),
            'ruleVersion' => $saved->output_snapshot['rule_version'] ?? null, 'year' => $saved->output_snapshot['academic_year'] ?? null,
        ]);
    }

    /** My eligibility results: the latest saved result for each major the student has checked. */
    public function results(Request $request, AdmissionEvaluator $evaluator)
    {
        $user = $request->user();
        $saved = $user->calculatorResults()->where('calculator_type', 'admission')->with(['rules', 'major.college', 'major.rule'])->latest('saved_at')->get()
            ->filter(fn ($row) => $row->major !== null)->values();

        return view('tools.results', [
            'saved' => $saved,
            'outdated' => $saved->mapWithKeys(fn ($row) => [$row->id => $evaluator->isOutdated($row, $user)]),
        ]);
    }

    /** The student deletes the saved result for one major. */
    public function forgetResult(Request $request, Major $major)
    {
        $request->user()->calculatorResults()->where('calculator_type', 'admission')->where('target_major_id', $major->id)->delete();

        return redirect()->route('calculator.results')->with('status', __('Result deleted.'));
    }

    /** The student deletes all their saved eligibility results. Their grades stay until they remove those too. */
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

    /** The recommendation results page: the latest run, or an earlier one opened from the history. */
    public function recommendations(Request $request, AdmissionEvaluator $evaluator)
    {
        $user = $request->user();
        $latest = $user->recommendations()->with('majors')->first();
        $run = $request->filled('run') ? $user->recommendations()->with('majors')->findOrFail((int) $request->query('run')) : $latest;

        return view('tools.recommendations', [
            'run' => $run, 'isLatest' => $run?->id === $latest?->id, 'runs' => $user->recommendations()->count(),
            'majors' => Major::with(['college', 'rule'])->whereIn('id', array_column($run?->items ?? [], 'major_id'))->get()->keyBy('id'),
            // Admission is checked separately and shown beside each suggestion; it never changes the order.
            'in' => $evaluator->inputsFor($user), 'evaluator' => $evaluator, 'stage' => $user->education_stage,
            'hasSaved' => $user->profileItems->where('is_confirmed', true)->isNotEmpty(),
        ]);
    }

    /** Recommendation history: every saved run, newest first. */
    public function recommendationHistory(Request $request)
    {
        $runs = $request->user()->recommendations()->with('majors')->get();

        return view('tools.recommendation-history', [
            'runs' => $runs,
            'majors' => Major::whereIn('id', $runs->flatMap(fn ($run) => array_column($run->items, 'major_id'))->unique())->get()->keyBy('id'),
            'hasSaved' => $request->user()->profileItems->where('is_confirmed', true)->isNotEmpty(),
        ]);
    }

    /** New recommendations from the interests the student has already saved, with no new conversation. */
    public function recommendFromSaved(Request $request, InterestDiscovery $discovery)
    {
        if (! $discovery->recommendFromProfile($request->user())) {
            return redirect()->route('preferences')->withErrors(['saved' => __('Your saved interests do not point to a major yet. Add or change them, or tell Masari more in the chat.')]);
        }

        return redirect()->route('recommendations')->with('status', __('New recommendations from your saved interests.'));
    }

    /** The student removes one dated set of recommendations from their history. */
    public function forgetRecommendation(Request $request, RecommendationRun $recommendation)
    {
        abort_unless($recommendation->user_id === $request->user()->id, 404);
        $recommendation->delete();

        return redirect()->route('recommendations.history')->with('status', __('Removed from your history.'));
    }

    /** The student clears their whole recommendation history. Their saved interests are kept. */
    public function forgetAllRecommendations(Request $request)
    {
        $request->user()->recommendations()->get()->each->delete();

        return redirect()->route('recommendations.history')->with('status', __('Recommendation history deleted.'));
    }
}
