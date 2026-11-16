<?php

namespace App\Http\Controllers;

use App\Models\Career;
use App\Models\College;
use App\Models\Major;
use App\Services\AdmissionEvaluator;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function home()
    {
        return view('home');
    }

    public function majors(Request $request)
    {
        return view('majors.index', [
            'colleges' => College::withCount('majors')->orderBy('name_en')->get(),
            'majors' => Major::with('college')->orderBy('name_en')->get(),
            'q' => (string) $request->query('q', ''),
            'college' => (string) $request->query('college', ''),
            'savedIds' => $this->savedIds($request),
        ]);
    }

    public function major(Request $request, Major $major, AdmissionEvaluator $evaluator)
    {
        $major->load(['college', 'courses', 'skills', 'careers', 'rule']);
        $user = $request->user();

        return view('majors.show', [
            'major' => $major,
            'saved' => in_array($major->id, $this->savedIds($request), true),
            // Admission status appears only for a signed-in student and a published rule.
            'check' => ($user && ! $user->isAdmin() && $major->rule) ? $evaluator->evaluate($evaluator->inputsFor($user), $major) : null,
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
        $ids = collect(explode(',', (string) $request->query('ids')))->filter(fn ($v) => ctype_digit($v))->map(fn ($v) => (int) $v)->unique()->take(3);

        $selected = Major::with(['college', 'courses', 'skills', 'careers', 'rule'])->whereIn('id', $ids)->get()
            ->sortBy(fn ($m) => $ids->search($m->id))->values();
        // A signed-in student also sees their own eligibility status for each major (journey 17).
        $student = $request->user()?->isAdmin() === false ? $request->user() : null;
        $evaluator = app(AdmissionEvaluator::class);

        return view('tools.compare', [
            'statuses' => $student ? $selected->mapWithKeys(fn ($m) => [$m->id => $evaluator->evaluate($evaluator->inputsFor($student), $m)['status']]) : null,
            'all' => Major::with('college')->orderBy('name_en')->get(),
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
