<?php

namespace App\Http\Controllers;

use App\Models\College;
use App\Models\Major;
use App\Models\StudentProfileItem;
use App\Services\AdmissionEvaluator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function onboarding(Request $request)
    {
        return view('student.onboarding', ['profile' => $request->user(), 'record' => $request->user()->record, 'majors' => Major::orderBy('name_en')->get(), 'colleges' => College::has('majors')->orderBy('name_en')->get()]);
    }

    public function storeOnboarding(Request $request)
    {
        $this->saveAcademic($request);
        $request->user()->update(['onboarded_at' => now()]);

        return redirect()->route('onboarding.done');
    }

    /** The step right after sign-up: the student's grade level. */
    /** After sign-up: high school or university first, then the grade, or the college and then the major. */
    public function grade(Request $request)
    {
        if ($request->user()->onboarded_at) {
            return redirect()->route('home');
        }
        $level = in_array($request->query('level'), ['school', 'university'], true) ? $request->query('level') : null;

        return view('student.grade', [
            'user' => $request->user(),
            'level' => $level,
            'colleges' => $level === 'university' ? College::has('majors')->with(['majors' => fn ($q) => $q->orderBy('name_en')])->orderBy('name_en')->get() : collect(),
        ]);
    }

    public function storeGrade(Request $request)
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(config('masari.stages')))],
            'current_major_id' => ['exclude_unless:stage,ku', 'required', 'exists:majors,id'],
        ], ['stage.*' => __('Choose your grade level.'), 'current_major_id.*' => __('Choose your college and major.')]);
        $request->user()->update(['education_stage' => $data['stage'], 'enrolled_major_id' => $data['current_major_id'] ?? null, 'onboarded_at' => now()]);

        return redirect()->route('home');
    }

    /** Closes the profile set-up: says what was saved and offers the three ways to continue. */
    public function onboardingDone(Request $request)
    {
        $user = $request->user();
        if (! $user->onboarded_at) {
            return redirect()->route('onboarding');
        }

        return view('student.done', ['user' => $user, 'profile' => $user, 'record' => $user->record, 'canSit' => AdmissionEvaluator::canSitAptitude($user->education_stage)]);
    }

    public function dashboard(Request $request, AdmissionEvaluator $evaluator)
    {
        $user = $request->user()->load(['savedMajors.college']);
        $profile = $user;
        $record = $user->record;
        $assessment = $user->interestScores();
        $result = $user->eligibility();

        $canSit = AdmissionEvaluator::canSitAptitude($profile->education_stage);
        $isKu = $profile->education_stage === 'ku';
        $steps = array_values(array_filter([
            ['done' => (bool) $profile->education_stage, 'label' => __('Choose your academic stage'), 'sticker' => 'pip-thinking', 'route' => 'profile'],
            $isKu ? ['done' => (bool) $profile->enrolled_major_id, 'label' => __('Choose your current major'), 'sticker' => 'globe', 'route' => 'profile'] : null,
            $isKu ? null : ['done' => (bool) $profile->actual_stream, 'label' => __('Choose your academic stream'), 'sticker' => 'globe', 'route' => 'profile'],
            $isKu ? null : ['done' => $record->school_percentage !== null, 'label' => __('Enter your grades'), 'sticker' => 'star', 'route' => 'profile'],
            // Aptitude tests and the admission check start in Grade 12.
            $canSit ? ['done' => collect(AdmissionEvaluator::fields())->keys()->reject(fn ($c) => $c === 'school_percentage')->contains(fn ($c) => $record->{$c} !== null), 'label' => __('Add aptitude test scores'), 'sticker' => 'flame', 'route' => 'profile'] : null,
            ['done' => ! empty($profile->favorite_subjects), 'label' => __('Pick favourite subjects'), 'sticker' => 'sparkles', 'route' => 'profile'],
            $canSit ? ['done' => (bool) $result, 'label' => __('Save a calculator result'), 'sticker' => 'nori-laptop', 'route' => 'calculator'] : null,
            ['done' => $user->savedMajors->isNotEmpty(), 'label' => __('Save a major'), 'sticker' => 'heart', 'route' => 'majors.index'],
            ['done' => (bool) $assessment, 'label' => __('Complete the interest questionnaire'), 'sticker' => 'pip-wizard', 'route' => 'questionnaire'],
        ]));

        $activity = collect()
            ->merge(collect(array_filter([$result]))->map(fn ($r) => ['at' => $r->saved_at, 'text' => __('Saved a calculator result'), 'url' => route('calculator.results')]))
            ->merge($user->savedMajors->map(fn ($m) => ['at' => Carbon::parse($m->pivot->created_at), 'text' => __('Saved :major', ['major' => $m->t('name')]), 'url' => route('majors.show', $m)]))
            ->sortByDesc('at')->take(5)->values();

        $gpaSaved = $isKu ? $user->calculatorResults()->where('calculator_type', 'gpa')->count() : 0;

        return view('student.dashboard', [
            'user' => $user, 'profile' => $profile, 'record' => $record, 'steps' => $steps, 'canSit' => $canSit, 'isKu' => $isKu,
            'completion' => (int) round(collect($steps)->where('done', true)->count() / count($steps) * 100),
            // What the student can open, each with where it stands. No order is implied.
            'options' => array_values(array_filter([
                $isKu
                    ? ($profile->enrolledMajor ? ['url' => route('majors.show', $profile->enrolledMajor), 'icon' => 'book', 'title' => __('My major'), 'status' => $profile->enrolledMajor->t('name'), 'done' => true] : ['url' => route('profile'), 'icon' => 'book', 'title' => __('My major'), 'status' => __('Not set'), 'done' => false])
                    : ($canSit
                        ? ['url' => $result ? route('calculator.results') : route('calculator'), 'icon' => 'calculator', 'title' => __('My eligibility'), 'done' => (bool) $result,
                            'status' => $result ? trans_choice('{0} No major met yet|{1} Meets :count major|[2,*] Meets :count majors', $result->summary['meets'] ?? 0, ['count' => $result->summary['meets'] ?? 0]) : __('Not checked yet')]
                        : ['url' => route('calculator'), 'icon' => 'calculator', 'title' => __('Calculator'), 'status' => __('Try the grades you expect'), 'done' => false]),
                $isKu ? ['url' => route('calculator.gpa'), 'icon' => 'calculator', 'title' => __('GPA calculator'), 'done' => $gpaSaved > 0,
                    'status' => trans_choice('{0} Nothing saved yet|{1} :count saved|[2,*] :count saved', $gpaSaved, ['count' => $gpaSaved])] : null,
                ['url' => route('recommendations'), 'icon' => 'list', 'title' => __('My recommendations'), 'done' => $user->recommendations()->exists(),
                    'status' => $user->recommendations()->exists() ? __('Ranking ready') : ($assessment ? __('Questionnaire done') : __('Not started yet'))],
                ['url' => route('saved'), 'icon' => 'bookmark', 'title' => __('Saved majors'), 'done' => $user->savedMajors->isNotEmpty(),
                    'status' => trans_choice('{0} Nothing saved yet|{1} :count saved|[2,*] :count saved', $user->savedMajors->count(), ['count' => $user->savedMajors->count()])],
            ])),
            'result' => $result, 'assessment' => $assessment, 'activity' => $activity,
            'recommendation' => $user->recommendations()->first(),
        ]);
    }

    /** The profile hub: one page that links to each part of what the student keeps in Masari. */
    public function hub(Request $request)
    {
        $user = $request->user();

        return view('student.hub', [
            'user' => $user, 'pending' => $user->pendingSuggestions(),
            'runs' => $user->recommendations()->count(),
            // A current KU student keeps GPA results; everyone else keeps eligibility results.
            'results' => $user->calculatorResults()->where('calculator_type', $user->education_stage === 'ku' ? 'gpa' : 'admission')->count(),
            'chats' => $user->chats()->count(),
        ]);
    }

    public function profile(Request $request)
    {
        return view('student.profile', ['profile' => $request->user(), 'record' => $request->user()->record, 'majors' => Major::orderBy('name_en')->get(), 'colleges' => College::has('majors')->orderBy('name_en')->get()]);
    }

    public function updateProfile(Request $request)
    {
        $this->saveAcademic($request);

        return back()->with('status', __('Academic profile saved.'));
    }

    /** What Masari remembers about the student's likes: subjects, interests and careers in mind. */
    public function preferences(Request $request)
    {
        return view('student.preferences', ['profile' => $request->user()]);
    }

    public function updatePreferences(Request $request)
    {
        $data = $request->validate([
            'favorite_subjects' => ['nullable', 'array'], 'favorite_subjects.*' => [Rule::in(config('masari.subjects'))],
            'interests' => ['nullable', 'array'], 'interests.*' => [Rule::in(config('masari.interests'))],
            // Interests are not limited to the list: the student can add their own, separated by commas.
            'own_interests' => ['nullable', 'string', 'max:500'],
            'career_preferences' => ['nullable', 'string', 'max:500'],
        ]);
        $own = array_slice(preg_split('/[,،\n]+/u', (string) ($data['own_interests'] ?? '')) ?: [], 0, 15);
        $request->user()->rememberLikes($data['favorite_subjects'] ?? [], $data['interests'] ?? [], $data['career_preferences'] ?? null, $own);

        return back()->with('status', __('Preferences saved.'));
    }

    /** The student removes everything Masari remembers about their likes, inferred items included. */
    public function clearPreferences(Request $request)
    {
        $request->user()->profileItems()->delete();

        return back()->with('status', __('Everything was removed.'));
    }

    /** Turns automatic interest saving on or off. Off stops new saving only; chat and manual entries carry on. */
    public function updateProfiling(Request $request)
    {
        $request->user()->update(['profiling_enabled' => $request->boolean('profiling_enabled')]);

        return back()->with('status', $request->boolean('profiling_enabled') ? __('Masari will save interests it notices.') : __('Masari will no longer save interests from your chats.'));
    }

    /** The student confirms an interest the companion inferred, so it is no longer provisional. */
    public function confirmPreference(Request $request, StudentProfileItem $item)
    {
        abort_unless($item->user_id === $request->user()->id, 404);
        $item->update(['is_confirmed' => true]);

        return back()->with('status', __('Confirmed.'));
    }

    /** The student removes one item. It is not brought back from older conversations. */
    public function forgetPreference(Request $request, StudentProfileItem $item)
    {
        abort_unless($item->user_id === $request->user()->id, 404);
        $item->delete();

        return back()->with('status', __('Removed.'));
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
        $user->update([
            'education_stage' => $data['stage'] ?? null,
            // A current KU student records the enrolled major; school stream no longer applies.
            'actual_stream' => ($data['stage'] ?? null) === 'ku' ? null : ($data['stream'] ?? null),
            'enrolled_major_id' => ($data['stage'] ?? null) === 'ku' ? ($data['current_major_id'] ?? null) : null,
        ]);
        $own = $user->profileItems->where('category', 'interest')->where('is_confirmed', true)->whereNull('option_code')->pluck('custom_text')->all();
        $user->rememberLikes($data['favorite_subjects'] ?? [], $data['interests'] ?? [], $data['career_preferences'] ?? null, $own);
        // Empty fields are stored as null: a missing score is never treated as zero.
        // Aptitude scores are kept only for Grade 12 students and graduates, who may sit the tests.
        $canSit = AdmissionEvaluator::canSitAptitude($data['stage'] ?? null);
        $record = [];
        foreach (AdmissionEvaluator::COMPONENTS as $key => $column) {
            $value = $data[$column] ?? null;
            $kept = in_array($key, AdmissionEvaluator::collected(), true) && ($key === 'school' || $canSit);
            $record[$column] = ($value === null || $value === '' || ! $kept) ? null : (float) $value;
        }
        $user->saveScores($record);
    }

    public function saved(Request $request)
    {
        return view('student.saved', ['majors' => $request->user()->savedMajors()->with('college')->get()]);
    }

    public function toggleSave(Request $request, Major $major)
    {
        $changes = $request->user()->savedMajors()->toggle([$major->id => ['created_at' => now()]]);

        // Saving says where the major went and links there; removing just confirms.
        return count($changes['attached'])
            ? back()->with('status', __(':major saved to your list.', ['major' => $major->t('name')]))->with('status_link', ['label' => __('View saved majors'), 'url' => route('saved')])
            : back()->with('status', __(':major removed from your list.', ['major' => $major->t('name')]));
    }

    public function settings(Request $request)
    {
        return view('student.settings', ['user' => $request->user()]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user()->id)],
        ]);
        $request->user()->update(['email' => Str::lower($data['email']), 'name' => trim($data['first_name'].' '.$data['last_name'])] + $data);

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

    /**
     * The student deletes their account. The current password is asked for again, and everything
     * that belongs to the student goes with the account: profile items, grades, test attempts,
     * answers, chats, recommendations, saved results and favourites. Shared KU data is untouched.
     */
    public function deleteAccount(Request $request)
    {
        $data = $request->validate(['current_password' => ['required', 'string']]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is not correct.')]);
        }

        Auth::logout();
        DB::transaction(fn () => $user->delete());
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', __('Your account and everything in it were deleted.'));
    }
}
