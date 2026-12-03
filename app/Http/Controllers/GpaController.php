<?php

namespace App\Http\Controllers;

use App\Models\CalculatorResult;
use App\Services\GpaCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The GPA calculator for current KU students. The page works the GPA out as the student types;
 * saving is a separate, deliberate step, and each save is kept as its own calculation.
 */
class GpaController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user()?->isAdmin() === false ? $request->user() : null;

        return view('tools.gpa', [
            'student' => $user,
            'scale' => GpaCalculator::scale(),
            'saved' => $user ? $user->calculatorResults()->where('calculator_type', 'gpa')->latest('saved_at')->latest('id')->get() : collect(),
        ]);
    }

    public function save(Request $request, GpaCalculator $calculator): RedirectResponse
    {
        // Rows the student left empty are dropped before anything is checked.
        $request->merge(['courses' => collect($request->input('courses', []))
            ->filter(fn ($row) => is_array($row) && (filled($row['grade'] ?? null) || filled($row['credits'] ?? null)))->values()->all()]);

        $data = $request->validate([
            'courses' => ['required', 'array', 'min:1', 'max:'.config('masari.gpa.max_courses')],
            'courses.*.grade' => ['required', Rule::in(array_keys(GpaCalculator::scale()))],
            'courses.*.credits' => ['required', 'numeric', 'min:0.5', 'max:12'],
            'previous_gpa' => ['nullable', 'required_with:previous_credits', 'numeric', 'min:0', 'max:'.max(GpaCalculator::scale())],
            'previous_credits' => ['nullable', 'required_with:previous_gpa', 'numeric', 'min:1', 'max:300'],
        ], [
            'courses.required' => __('Add at least one course with its grade and credit hours.'),
            'courses.*.grade.*' => __('Choose a grade for each course.'),
            'courses.*.credits.*' => __('Enter the credit hours for each course, from 0.5 to 12.'),
            'previous_gpa.required_with' => __('Enter both your current GPA and your completed credit hours, or leave both empty.'),
            'previous_credits.required_with' => __('Enter both your current GPA and your completed credit hours, or leave both empty.'),
        ]);

        $previousGpa = isset($data['previous_gpa']) ? (float) $data['previous_gpa'] : null;
        $previousCredits = isset($data['previous_credits']) ? (float) $data['previous_credits'] : null;

        CalculatorResult::create([
            'user_id' => $request->user()->id, 'calculator_type' => 'gpa', 'input_mode' => 'actual', 'saved_at' => now(),
            'input_snapshot' => ['courses' => $data['courses'], 'previous_gpa' => $previousGpa, 'previous_credits' => $previousCredits],
            'output_snapshot' => $calculator->calculate($data['courses'], $previousGpa, $previousCredits),
        ]);

        // The entries go back to the page with the student, so they can change them and calculate again.
        return redirect()->route('calculator.gpa')->withInput()->with('status', __('GPA result saved.'));
    }

    public function forget(Request $request, CalculatorResult $result): RedirectResponse
    {
        abort_unless($result->user_id === $request->user()->id && $result->calculator_type === 'gpa', 404);
        $result->delete();

        return redirect()->to(route('calculator.gpa').'#saved')->with('status', __('GPA result deleted.'));
    }
}
