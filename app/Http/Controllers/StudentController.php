<?php

namespace App\Http\Controllers;

use App\Models\College;
use App\Models\Major;
use App\Services\AdmissionEvaluator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function onboarding(Request $request)
    {
        return view('student.onboarding', ['profile' => $request->user()->profile, 'record' => $request->user()->record, 'majors' => Major::orderBy('name_en')->get(), 'colleges' => College::has('majors')->orderBy('name_en')->get()]);
    }

    public function storeOnboarding(Request $request)
    {
        $this->saveAcademic($request);
        $request->user()->profile()->update(['onboarded_at' => now()]);
        $request->user()->unsetRelation('profile')->unsetRelation('record');

        return redirect()->route('onboarding.done');
    }

    /** Closes the profile set-up: says what was saved and offers the three ways to continue. */
    public function onboardingDone(Request $request)
    {
        $user = $request->user();
        if (! $user->profile->onboarded_at) {
            return redirect()->route('onboarding');
        }

        return view('student.done', ['user' => $user, 'profile' => $user->profile, 'record' => $user->record, 'canSit' => AdmissionEvaluator::canSitAptitude($user->profile->stage)]);
    }

    public function dashboard(Request $request, AdmissionEvaluator $evaluator)
    {
        $user = $request->user()->load(['savedMajors.college']);
        $profile = $user->profile;
        $record = $user->record;
        $assessment = $user->questionnaireResults()->first();
        $result = $user->admissionResults()->first();

        $canSit = AdmissionEvaluator::canSitAptitude($profile->stage);
        $isKu = $profile->stage === 'ku';
        $steps = array_values(array_filter([
            ['done' => (bool) $profile->stage, 'label' => __('Choose your academic stage'), 'sticker' => 'pip-thinking', 'route' => 'profile'],
            $isKu ? ['done' => (bool) $profile->current_major_id, 'label' => __('Choose your current major'), 'sticker' => 'globe', 'route' => 'profile'] : null,
            $isKu ? null : ['done' => (bool) $profile->stream, 'label' => __('Choose your academic stream'), 'sticker' => 'globe', 'route' => 'profile'],
            $isKu ? null : ['done' => $record->school_percentage !== null, 'label' => __('Enter your grades'), 'sticker' => 'star', 'route' => 'profile'],
            // Aptitude tests and the admission check start in Grade 12.
            $canSit ? ['done' => collect(AdmissionEvaluator::fields())->keys()->reject(fn ($c) => $c === 'school_percentage')->contains(fn ($c) => $record->{$c} !== null), 'label' => __('Add aptitude test scores'), 'sticker' => 'flame', 'route' => 'profile'] : null,
            ['done' => ! empty($profile->favorite_subjects), 'label' => __('Pick favourite subjects'), 'sticker' => 'sparkles', 'route' => 'profile'],
            $canSit ? ['done' => (bool) $result, 'label' => __('Run the admission calculator'), 'sticker' => 'nori-laptop', 'route' => 'calculator'] : null,
            ['done' => $user->savedMajors->isNotEmpty(), 'label' => __('Save a major'), 'sticker' => 'heart', 'route' => 'majors.index'],
            ['done' => (bool) $assessment, 'label' => __('Complete the interest questionnaire'), 'sticker' => 'pip-wizard', 'route' => 'questionnaire'],
        ]));

        $activity = collect()
            ->merge($user->admissionResults()->take(3)->get()->map(fn ($r) => ['at' => $r->created_at, 'text' => __('Ran the admission calculator'), 'url' => route('calculator.results', $r)]))
            ->merge($user->savedMajors->map(fn ($m) => ['at' => Carbon::parse($m->pivot->created_at), 'text' => __('Saved :major', ['major' => $m->t('name')]), 'url' => route('majors.show', $m)]))
            ->merge($user->questionnaireResults()->take(1)->get()->map(fn ($q) => ['at' => $q->created_at, 'text' => __('Completed the interest questionnaire'), 'url' => route('questionnaire')]))
            ->sortByDesc('at')->take(5)->values();

        return view('student.dashboard', [
            'user' => $user, 'profile' => $profile, 'record' => $record, 'steps' => $steps, 'canSit' => $canSit, 'isKu' => $isKu,
            'completion' => (int) round(collect($steps)->where('done', true)->count() / count($steps) * 100),
            'next' => collect($steps)->firstWhere('done', false),
            'result' => $result, 'assessment' => $assessment, 'activity' => $activity,
            'recommendation' => $user->recommendations()->first(),
        ]);
    }

    public function profile(Request $request)
    {
        return view('student.profile', ['profile' => $request->user()->profile, 'record' => $request->user()->record, 'majors' => Major::orderBy('name_en')->get(), 'colleges' => College::has('majors')->orderBy('name_en')->get()]);
    }

    public function updateProfile(Request $request)
    {
        $this->saveAcademic($request);

        return back()->with('status', __('Academic profile saved.'));
    }

    private function saveAcademic(Request $request): void
    {
        $score = ['nullable', 'numeric', 'min:0', 'max:100'];
        $data = $request->validate([
            'stage' => ['nullable', Rule::in(array_keys(config('masari.stages')))],
            'stream' => ['nullable', Rule::in(array_keys(config('masari.streams')))],
            'school_percentage' => $score, 'apt_english' => $score, 'apt_math' => $score, 'apt_chemistry' => $score, 'apt_arabic' => $score,
            'favorite_subjects' => ['nullable', 'array'], 'favorite_subjects.*' => [Rule::in(config('masari.subjects'))],
            'interests' => ['nullable', 'array'], 'interests.*' => [Rule::in(config('masari.interests'))],
            'career_preferences' => ['nullable', 'string', 'max:500'],
            'current_major_id' => ['nullable', 'integer', 'exists:majors,id'],
        ]);

        $user = $request->user();
        $user->profile()->updateOrCreate([], [
            'stage' => $data['stage'] ?? null,
            // A current KU student records the enrolled major; school stream no longer applies.
            'stream' => ($data['stage'] ?? null) === 'ku' ? null : ($data['stream'] ?? null),
            'current_major_id' => ($data['stage'] ?? null) === 'ku' ? ($data['current_major_id'] ?? null) : null,
            'favorite_subjects' => $data['favorite_subjects'] ?? [], 'interests' => $data['interests'] ?? [],
            'career_preferences' => $data['career_preferences'] ?? null,
        ]);
        // Empty fields are stored as null: a missing score is never treated as zero.
        // Aptitude scores are kept only for Grade 12 students and graduates, who may sit the tests.
        $canSit = AdmissionEvaluator::canSitAptitude($data['stage'] ?? null);
        $record = [];
        foreach (AdmissionEvaluator::COMPONENTS as $key => $column) {
            $value = $data[$column] ?? null;
            $kept = in_array($key, AdmissionEvaluator::collected(), true) && ($key === 'school' || $canSit);
            $record[$column] = ($value === null || $value === '' || ! $kept) ? null : (float) $value;
        }
        $user->record()->updateOrCreate([], $record);
    }

    public function saved(Request $request)
    {
        return view('student.saved', ['majors' => $request->user()->savedMajors()->with('college')->get()]);
    }

    public function toggleSave(Request $request, Major $major)
    {
        $changes = $request->user()->savedMajors()->toggle([$major->id => ['created_at' => now()]]);

        return back()->with('status', count($changes['attached'])
            ? __(':major saved to your list.', ['major' => $major->t('name')])
            : __(':major removed from your list.', ['major' => $major->t('name')]));
    }

    public function settings(Request $request)
    {
        return view('student.settings', ['user' => $request->user()]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:40'], 'last_name' => ['required', 'string', 'max:40'],
            'locale' => ['required', Rule::in(['en', 'ar'])],
        ]);
        $request->user()->update($data + ['name' => trim($data['first_name'].' '.$data['last_name'])]);
        $request->session()->put('locale', $data['locale']);
        app()->setLocale($data['locale']);

        return back()->with('status', __('Settings saved.'));
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);
        if (! Hash::check($data['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is not correct.')]);
        }
        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', __('Password changed.'));
    }
}
