<?php

namespace App\Http\Controllers;

use App\Models\Career;
use App\Models\College;
use App\Models\Major;
use App\Services\AdmissionEvaluator;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function home(Request $request)
    {
        $user = $request->user();
        // A student who has not given a grade level yet does that first.
        if ($user && ! $user->isAdmin() && ! $user->onboarded_at) {
            return redirect()->route('grade');
        }

        if ($user && ! $user->isAdmin()) {
            return view('home', ['opening' => CompanionController::opening($request)]);
        }

        // A visitor gets the introduction: what the catalogue holds and a few majors and careers to open.
        return view('home', [
            'opening' => null,
            'counts' => ['colleges' => College::count(), 'majors' => Major::offered()->count(), 'careers' => Career::count()],
            'majors' => Major::offered()->with('college')->where('is_sample', true)->orderBy('name_en')->limit(6)->get(),
            'careers' => Career::withCount('majors')->orderByDesc('majors_count')->orderBy('title_en')->limit(6)->get(),
        ]);
    }

    public function majors(Request $request)
    {
        return view('majors.index', [
            'colleges' => College::withCount(['majors' => fn ($q) => $q->offered()])->orderBy('name_en')->get(),
            'majors' => Major::offered()->with('college')->orderBy('name_en')->get(),
            'q' => (string) $request->query('q', ''),
            'college' => (string) $request->query('college', ''),
            'savedIds' => $this->savedIds($request),
            // The major already picked for a comparison; choosing a second one opens the comparison.
            'comparing' => ctype_digit((string) $request->query('compare')) ? Major::find((int) $request->query('compare')) : null,
        ]);
    }

    public function major(Request $request, Major $major, AdmissionEvaluator $evaluator)
    {
        $user = $request->user();
        // A major still waiting for review is hidden from everyone but admins.
        abort_if($major->review_status !== 'approved' && ! $user?->isAdmin(), 404);
        $major->load(['college', 'courses', 'skills', 'careers', 'rule']);

        return view('majors.show', [
            'major' => $major,
            'saved' => in_array($major->id, $this->savedIds($request), true),
            // Admission status appears only for a signed-in student and a published rule.
            'check' => ($user && ! $user->isAdmin() && ! $major->is_discontinued && $major->rule) ? $evaluator->evaluate($evaluator->inputsFor($user), $major) : null,
        ]);
    }

    public function careers(Request $request)
    {
        return view('careers.index', [
            'careers' => Career::withCount('majors')->orderBy('title_en')->get(),
            'q' => (string) $request->query('q', ''),
        ]);
    }

    public function career(Career $career)
    {
        return view('careers.show', ['career' => $career->load('majors.college')]);
    }

    public function compare(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))->filter(fn ($v) => ctype_digit($v))->map(fn ($v) => (int) $v)->unique()->take(2);

        $selected = Major::with(['college', 'courses', 'skills', 'careers', 'rule'])->whereIn('id', $ids)->get()
            ->sortBy(fn ($m) => $ids->search($m->id))->values();
        // A comparison needs two majors; with fewer, the student picks from the majors list.
        if ($selected->count() < 2) {
            return redirect()->route('majors.index', array_filter(['compare' => $selected->first()?->id]));
        }
        // A signed-in student also sees their own eligibility status for each major (journey 17).
        $student = $request->user()?->isAdmin() === false ? $request->user() : null;
        $evaluator = app(AdmissionEvaluator::class);

        return view('tools.compare', [
            'statuses' => $student ? $selected->mapWithKeys(fn ($m) => [$m->id => $evaluator->evaluate($evaluator->inputsFor($student), $m)['status']]) : null,
            'selected' => $selected,
        ]);
    }

    public function locale(Request $request, string $locale)
    {
        $request->session()->put('locale', $locale);
        $request->user()?->update(['locale' => $locale]);

        return back();
    }

    private function savedIds(Request $request): array
    {
        return $request->user()?->savedMajors()->pluck('majors.id')->all() ?? [];
    }
}
