<?php

namespace Tests\Feature;

use App\Models\ActivityTag;
use App\Models\KuRule;
use App\Models\Major;
use App\Models\MajorTagLink;
use App\Models\RiasecMapping;
use App\Models\Scholarship;
use App\Models\User;
use App\Services\AdmissionEvaluator;
use App\Services\Assistant\AssistantTools;
use App\Services\Assistant\ClaudeChat;
use App\Services\Assistant\InterestInterview;
use App\Services\MajorTagRanker;
use App\Services\QuickDiscovery;
use App\Services\RiasecScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class MasariTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function student(): User
    {
        return User::where('email', 'student@masari.test')->firstOrFail();
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    public function test_public_pages_render_in_both_languages(): void
    {
        foreach (['/', '/majors', '/majors/computer-science', '/majors/law', '/careers', '/careers/software-developer', '/compare?ids=1,2', '/about', '/data', '/scholarships', '/login', '/register', '/admin/login'] as $url) {
            $this->get($url)->assertOk();
            $this->withSession(['locale' => 'ar'])->get($url)->assertOk()->assertSee('dir="rtl"', false);
        }
    }

    public function test_major_and_career_link_in_both_directions(): void
    {
        $this->get('/majors/computer-science')->assertSee('Software Developer');
        $this->get('/careers/software-developer')->assertSee('Computer Science')->assertSee('Computer Engineering');
    }

    public function test_guests_are_sent_to_log_in_for_personal_features(): void
    {
        foreach (['/dashboard', '/calculator', '/recommendations', '/saved', '/profile'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/majors/computer-science/save')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/')->assertSee('Admin area')->assertSee('/admin/login');
    }

    public function test_open_access_lets_a_student_in_without_email_or_password_checks(): void
    {
        $sara = ['first_name' => 'Sara', 'last_name' => 'Al-Ali', 'email' => 'Sara@Example.test', 'terms' => 1];
        // An account cannot be created without accepting the Terms and Privacy Policy.
        $this->post('/register', ['terms' => null] + $sara)->assertSessionHasErrors('terms');
        $this->assertDatabaseMissing('users', ['email' => 'sara@example.test']);
        $this->post('/register', $sara)->assertRedirect('/grade');
        $this->assertAuthenticated();
        $this->assertSame('Sara Al-Ali', User::where('email', 'sara@example.test')->value('name'));
        $this->get('/dashboard')->assertRedirect('/grade');
        $this->get('/onboarding')->assertOk();

        // Every onboarding question can be skipped, and finishing ends on a confirmation.
        $this->post('/onboarding', [])->assertRedirect('/onboarding/done');
        $this->get('/onboarding/done')->assertOk()->assertSee('Your profile is ready, Sara')
            ->assertSee('Go to the home page')->assertDontSee('aria-label="Your journey"', false);
        $this->get('/dashboard')->assertOk();
        $this->post('/logout');

        // An email belongs to one account. Returning with it opens that account; the admin account stays closed.
        $this->post('/register', $sara)->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'sara@example.test'])->assertRedirect('/dashboard');
        $this->post('/logout');
        $this->post('/login', ['email' => 'nobody@example.test'])->assertRedirect('/register');
        $this->post('/login', ['email' => 'admin@masari.test'])->assertSessionHasErrors('email');

        // Interest profiling is optional and off unless the student ticks it; it can be changed in settings.
        $this->assertFalse((bool) User::where('email', 'sara@example.test')->value('profiling_enabled'));
        $this->post('/register', ['first_name' => 'Huda', 'last_name' => 'Al-Omar', 'email' => 'huda@example.test', 'terms' => 1, 'profiling' => 1])->assertRedirect('/grade');
        $huda = User::where('email', 'huda@example.test')->firstOrFail();
        $this->assertTrue($huda->profiling_enabled);
        $this->post('/grade', ['stage' => 'grade12'])->assertRedirect();
        $this->put('/settings', ['first_name' => 'Huda', 'last_name' => 'Al-Omar', 'locale' => 'en', 'profiling_enabled' => 0])->assertRedirect();
        $this->assertFalse($huda->fresh()->profiling_enabled);
        $this->post('/logout');
        $this->assertGuest();
    }

    public function test_public_sign_up_only_creates_students(): void
    {
        config(['masari.open_access' => false]);
        $this->post('/register', ['first_name' => 'Test', 'last_name' => 'User', 'terms' => 1, 'email' => 'new@masari.test', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'privacy' => '1', 'role' => 'admin'])
            ->assertRedirect('/grade');
        $this->assertSame('student', User::where('email', 'new@masari.test')->value('role'));
        $this->get('/admin')->assertForbidden();
        $this->get('/dashboard')->assertRedirect('/grade');
    }

    public function test_admin_cannot_use_the_student_door_and_student_cannot_use_the_admin_door(): void
    {
        config(['masari.open_access' => false]);
        $this->post('/login', ['email' => 'admin@masari.test', 'password' => env('DEMO_ADMIN_PASSWORD')])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/admin/login', ['email' => 'student@masari.test', 'password' => env('DEMO_STUDENT_PASSWORD')])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admission_checks_follow_the_published_ku_rules(): void
    {
        $evaluator = app(AdmissionEvaluator::class);
        $major = fn (string $slug) => Major::with('rule')->where('slug', $slug)->first();
        $base = ['stage' => 'grade12', 'stream' => 'science', 'school_percentage' => 95];

        // Engineering: 65% high school, 15% English, 20% mathematics, and 80% or higher in high school.
        $engineering = $major('computer-engineering');
        $r = $evaluator->evaluate($base + ['apt_english' => null, 'apt_math' => 90], $engineering);
        $this->assertSame('insufficient', $r['status']);
        $this->assertNull($r['equivalent'], 'A missing score is never treated as zero.');

        $r = $evaluator->evaluate($base + ['apt_english' => 80, 'apt_math' => 90], $engineering);
        $this->assertSame('meets', $r['status']);
        $this->assertEqualsWithDelta(95 * .65 + 80 * .15 + 90 * .20, $r['equivalent'], 0.01);

        $r = $evaluator->evaluate(['school_percentage' => 76] + $base + ['apt_english' => 80, 'apt_math' => 90], $engineering);
        $this->assertSame('not_met', $r['status']);

        // Science: high-school percentage only, no aptitude test needed.
        $this->assertSame('meets', $evaluator->evaluate($base, $major('computer-science'))['status']);

        // Minimum to apply: 70% science, 78% arts.
        $this->assertSame('not_met', $evaluator->evaluate(['stage' => 'graduate', 'stream' => 'arts', 'school_percentage' => 75], $major('law'))['status']);
        $this->assertSame('meets', $evaluator->evaluate(['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 75], $major('law'))['status']);

        // Business Administration: English aptitude 40% or higher.
        $this->assertSame('not_met', $evaluator->evaluate($base + ['apt_english' => 35, 'apt_math' => 90], $major('accounting'))['status']);

        // Grade 10 and 11 cannot sit aptitude tests, so nothing is checked.
        $this->assertSame('not_checked', $evaluator->evaluate(['stage' => 'grade10'] + $base, $engineering)['status']);
        $this->assertSame('not_checked', $evaluator->evaluate(['stage' => 'grade11'] + $base, $engineering)['status']);
    }

    public function test_grade_10_gets_interest_only_recommendations_and_no_aptitude_scores(): void
    {
        $student = User::where('email', 'grade10@masari.test')->firstOrFail();
        $this->actingAs($student);

        // Aptitude scores sent for a Grade 10 student are not stored.
        $this->put('/profile', ['stage' => 'grade10', 'school_percentage' => 88, 'apt_english' => 90, 'apt_math' => 90])->assertRedirect();
        $this->assertNull($student->fresh()->record->apt_english);
        $this->assertSame(88.0, $student->fresh()->record->school_percentage);

        // Before Grade 12 the page explains each major's requirements and what will be needed later.
        $this->get('/calculator')->assertOk()->assertSee('What you will need later')->assertSee('Final high-school percentage')->assertSee('Admission: Not checked')->assertDontSee('Check requirements');
        $this->post('/calculator', ['stage' => 'grade10', 'school_percentage' => 88])->assertSessionHasErrors('stage');
        $this->get('/dashboard')->assertOk()->assertSee('Plan ahead for admission')->assertDontSee('My eligibility')->assertDontSee('English aptitude test');

        $answers = [];
        foreach (config('masari.questionnaire.items') as $item) {
            $answers[$item['id']] = $item['dim'] === 'A' ? 4 : 1;
        }
        // The optional profiler keeps one saved answer per question and never produces recommendations.
        foreach ($answers as $item => $value) {
            $student->answers()->create(['item_id' => (string) $item, 'response_value' => $value]);
        }
        $this->assertSame(20, $student->interestScores()['A']);
        $this->post('/questionnaire', ['answers' => $answers])->assertStatus(405);
        $this->assertSame(0, $student->recommendations()->count());
        $this->get('/recommendations')->assertOk()->assertSee('No suggestions yet')->assertDontSee('Interest suitability: Available');
    }

    public function test_student_journey_calculator_questionnaire_recommendations(): void
    {
        $this->actingAs($this->student());

        foreach (['/dashboard', '/profile', '/saved', '/settings', '/calculator', '/recommendations'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post('/calculator', ['stage' => 'grade12', 'stream' => 'science', 'school_percentage' => 91.5, 'apt_english' => 78, 'apt_math' => 84, 'apt_chemistry' => ''])
            ->assertRedirect();
        $this->get('/calculator/results')->assertOk()->assertSee('Meets checked requirements');

        $this->post('/majors/computer-science/save')->assertRedirect();
        $this->get('/saved')->assertSee('Computer Science');

        // An unfinished profiler has no scores; a finished one does.
        $this->student()->answers()->create(['item_id' => '1', 'response_value' => 4]);
        $this->assertNull($this->student()->interestScores());
        foreach (config('masari.questionnaire.items') as $item) {
            $this->student()->answers()->updateOrCreate(['item_id' => (string) $item['id']], ['response_value' => in_array($item['dim'], ['I', 'C']) ? 4 : 1]);
        }
        $this->assertSame(20, $this->student()->interestScores()['I']);

        // Neither the profiler nor the eligibility check creates or changes recommendations.
        $this->assertSame(0, $this->student()->recommendations()->count());
        $this->post('/recommendations')->assertStatus(405);
        $this->get('/dashboard')->assertOk();
    }

    public function test_admin_can_manage_catalogue_and_review_queues(): void
    {
        $this->actingAs($this->admin());
        foreach (['/admin', '/admin/colleges', '/admin/majors', '/admin/majors/create', '/admin/majors/1/edit', '/admin/careers', '/admin/careers/create', '/admin/careers/1/edit', '/admin/riasec', '/admin/updates', '/admin/updates/1'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post('/admin/colleges', ['name_en' => 'College of Education', 'name_ar' => 'كلية التربية'])->assertRedirect('/admin/colleges');
        $this->assertDatabaseHas('colleges', ['name_en' => 'College of Education']);

        $pending = RiasecMapping::where('status', 'pending')->first();
        $this->put("/admin/riasec/{$pending->id}", ['decision' => 'approved', 'r' => 50, 'i' => 50, 'a' => 50, 's' => 50, 'e' => 50, 'c' => 50])->assertRedirect('/admin/riasec');
        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertSame(2, $pending->fresh()->version);

        $this->put('/admin/updates/1', ['decision' => 'approved'])->assertRedirect('/admin/updates');
        $this->assertDatabaseHas('data_updates', ['id' => 1, 'status' => 'approved']);

        $major = Major::where('slug', 'law')->first();
        $this->put("/admin/majors/{$major->id}", ['college_id' => $major->college_id, 'name_en' => 'Law', 'name_ar' => 'الحقوق', 'courses' => "Civil Law | القانون المدني\nTorts", 'careers' => [],
            'rule_cycle' => '2026/2027', 'rule_weights' => ['school' => 85, 'arabic' => 15], 'rule_min_school' => 80, 'rule_min_tests' => ['arabic' => 50]])->assertRedirect('/admin/majors');
        $this->assertSame(2, $major->courses()->count());
        $this->assertSame(80.0, $major->fresh()->rule->min_school);
        $this->assertEquals(['arabic' => 50], $major->fresh()->rule->min_tests);
    }

    public function test_current_ku_student_only_needs_a_major_and_gets_interest_recommendations(): void
    {
        $this->post('/register', ['first_name' => 'Dana', 'last_name' => 'Al-Sabah', 'email' => 'dana@example.test', 'terms' => 1])->assertRedirect('/grade');
        $this->get('/onboarding')->assertOk()->assertSee('Are you in high school or at Kuwait University?')->assertSee('Which college and major are you in?')->assertSee('Choose a college');

        $major = Major::where('slug', 'finance')->first();
        $this->post('/onboarding', ['stage' => 'ku', 'current_major_id' => $major->id, 'stream' => 'science', 'apt_english' => 90])->assertRedirect('/onboarding/done');
        $user = User::where('email', 'dana@example.test')->first();
        $this->assertSame('ku', $user->education_stage);
        $this->assertSame($major->id, $user->enrolled_major_id);
        $this->assertNull($user->actual_stream);
        $this->assertNull($user->record->apt_english);

        $this->get('/profile')->assertOk()->assertSee('Current college and major');
        $this->get('/dashboard')->assertOk()->assertSee('Finance')->assertSee('College of Business Administration')->assertSee('My major')->assertDontSee('High-school percentage');
        $this->get('/calculator')->assertOk()->assertSee('This calculator is for high-school applicants');
        $this->get('/majors/law')->assertOk()->assertSee('Transfer requirements');

        $this->assertSame(0, $user->recommendations()->count());

        // Suggestions for a KU student leave out the major they are already in.
        $say = fn (array $body) => $this->postJson('/companion', $body);
        $say(['answer' => 'discover_start'])->assertOk()->assertJsonPath('key', 'discover');
        $say(['key' => 'discover', 'value' => 'I enjoy investing and following the stock markets'])->assertOk();
        $say(['key' => 'discover', 'value' => 'I also like accounting and budgets'])->assertOk();
        $say(['key' => 'discover', 'value' => 'skip'])->assertOk()->assertJsonPath('type', 'done');
        $ids = collect($user->recommendations()->firstOrFail()->items)->pluck('major_id');
        $this->assertFalse($ids->contains($user->enrolled_major_id));
        $this->get('/recommendations')->assertOk()->assertSee('Transfer: Not checked');
    }

    public function test_eligibility_results_explain_statuses_and_comparison_shows_the_students_own_status(): void
    {
        $this->actingAs(User::where('email', 'graduate@masari.test')->firstOrFail());

        $this->post('/calculator', ['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => 74])->assertRedirect();
        $this->get('/calculator/results')->assertOk()
            ->assertSee('Still needed')->assertSee('Mathematics aptitude test')
            // Only English and mathematics are collected; a major that also counts another test is not judged.
            ->assertSee('which Masari does not collect yet')
            ->assertSee('Eligibility not yet determined')->assertSee('Masari still needs information from you to finish this check.');
        $this->get('/calculator')->assertOk()->assertSee('name="apt_math"', false)->assertDontSee('name="apt_arabic"', false)->assertDontSee('name="apt_chemistry"', false);
        $this->get('/compare?ids=1,2')->assertOk()->assertSee('Your eligibility');

        // A comparison is set up from a major: the list marks the picked major and every other card opens the comparison.
        $this->get('/majors/law')->assertOk()->assertSee('/majors?compare='.Major::where('slug', 'law')->value('id'), false);
        $this->get('/majors?compare=1')->assertOk()->assertSee('Selected')->assertSee('compare?ids=1%2C2', false);
        $this->get('/compare?ids=1')->assertRedirect('/majors?compare=1');
        $this->get('/compare')->assertRedirect('/majors');
        // Two majors at most.
        $this->get('/compare?ids=1,2,3')->assertOk()->assertDontSee(Major::find(3)->name_en);
        auth()->logout();
        $this->get('/compare?ids=1,2')->assertOk()->assertDontSee('Your eligibility');
    }

    public function test_scholarships_are_listed_for_everyone_and_managed_by_admins(): void
    {
        $open = Scholarship::factory()->verified()->create(['title_en' => 'Open award']);
        Scholarship::factory()->closed()->create(['title_en' => 'Past award']);

        // Guests can browse; sample records are labelled and a closed one is marked.
        $this->get('/scholarships')->assertOk()
            ->assertSeeInOrder(['Open award', 'Past award'])->assertSee('Closed')->assertSee('Sample record')
            ->assertSee('https://example.com/scholarship')->assertDontSee('Filter by stage');
        $this->assertTrue($open->isOpenTo('graduate'));
        $this->assertFalse($open->isOpenTo('grade10'));

        // Students cannot manage them.
        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail());
        $this->post('/admin/scholarships', ['title_en' => 'X', 'title_ar' => 'X'])->assertForbidden();
        $this->assertDatabaseMissing('scholarships', ['title_en' => 'X']);

        // An admin cannot mark a record as checked without the official page it was checked against.
        $this->actingAs(User::where('email', 'admin@masari.test')->firstOrFail());
        $fields = ['title_en' => 'Merit grant', 'title_ar' => 'منحة', 'eligibility_en' => "First rule\nSecond rule", 'verified' => '1'];
        $this->post('/admin/scholarships', $fields)->assertSessionHasErrors('url');
        $this->post('/admin/scholarships', $fields + ['url' => 'https://example.com/grant'])->assertRedirect('/admin/scholarships');

        $saved = Scholarship::where('title_en', 'Merit grant')->firstOrFail();
        $this->assertFalse($saved->is_sample);
        $this->assertSame(['graduate'], $saved->stages);
        $this->assertSame(['First rule', 'Second rule'], $saved->eligibility_en);
        $this->delete("/admin/scholarships/{$saved->id}")->assertRedirect('/admin/scholarships');
        $this->assertModelMissing($saved);
    }

    public function test_home_and_dashboard_offer_options_without_a_fixed_order(): void
    {
        // A visitor's home page introduces Masari, and its four functions. No chat, no AI, no companions.
        $this->get('/')->assertOk()->assertSeeInOrder(['Masari is a companion for students', 'Study help', 'Interest discovery', 'KU guidance', 'Study planning'])
            ->assertSeeInOrder(['Who Masari is for', 'High-school student', 'High-school graduate', 'University student'])
            ->assertDontSee('Choose your companion')->assertDontSee('class="pet"', false)
            ->assertDontSee('x-data="companion', false)->assertDontSee('mascot-dock', false)->assertDontSee('Prototype');
        $this->get('/majors')->assertOk()->assertDontSee('mascot-dock', false);

        // A student sees every option at once, each with where it stands, and no step numbers.
        $this->actingAs(User::where('email', 'graduate@masari.test')->firstOrFail());
        $this->get('/onboarding')->assertOk()->assertSee('agent-bubble', false);
        $this->get('/dashboard')->assertOk()->assertSeeInOrder(['My academic profile', 'High-school percentage', 'My eligibility', 'Not checked yet', 'My matches', 'Saved majors'])
            ->assertDontSee('Your next step')->assertDontSee('aria-current="step"', false);

        // Grade 10 plans ahead instead of checking; a KU student sees their major instead of admission.
        $this->actingAs(User::where('email', 'grade10@masari.test')->firstOrFail());
        $this->get('/dashboard')->assertOk()->assertSee('Plan ahead for admission')->assertDontSee('My eligibility');
        $this->actingAs(User::where('email', 'ku@masari.test')->firstOrFail());
        $this->get('/dashboard')->assertOk()->assertSee('My major')->assertSee('Mathematics')->assertDontSee('My eligibility');
    }

    public function test_with_a_key_claude_answers_study_questions_and_masari_keeps_admission_facts(): void
    {
        config(['masari.ai.live' => true]);
        $sent = [];
        $this->mock(ClaudeChat::class, function ($mock) use (&$sent) {
            $mock->shouldReceive('reply')->once()->andReturnUsing(function (string $system, array $messages) use (&$sent) {
                $sent = compact('system', 'messages');

                return 'Start with past papers. Which subject worries you most?';
            });
        });
        $noura = User::where('email', 'student@masari.test')->firstOrFail();
        $this->actingAs($noura);

        // An admission question is answered from Masari data and never reaches Claude.
        $this->postJson('/assistant', ['message' => 'What are the requirements for Computer Engineering?'])->assertOk()->assertJsonPath('tag', 'ku');

        // An open study question goes to Claude with the student's stage, but no name or grades.
        $this->postJson('/assistant', ['message' => 'How should I revise for my physics exam?'])->assertOk()
            ->assertJsonPath('tag', 'ai')->assertSee('Which subject worries you most?');
        $this->assertStringContainsString('Grade 12', $sent['system']);
        $this->assertStringNotContainsString('Noura', $sent['system']);
        $this->assertStringNotContainsString((string) $noura->record->school_percentage, $sent['system']);
        $this->assertSame('user', $sent['messages'][0]['role']);
        $this->assertSame('How should I revise for my physics exam?', end($sent['messages'])['content']);

        // The data page says what is sent once a key is set.
        $this->get('/data')->assertOk()->assertSee('What is sent to an AI service')->assertDontSee('No outside AI service is connected');
    }

    public function test_a_failed_ai_call_falls_back_to_the_honest_answer(): void
    {
        config(['masari.ai.live' => true]);
        $this->mock(ClaudeChat::class, fn ($mock) => $mock->shouldReceive('reply')->once()->andThrow(new RuntimeException('down')));

        $this->postJson('/assistant', ['message' => 'How should I revise for my physics exam?'])->assertOk()->assertJsonPath('tag', 'unknown')->assertSee('could not reach the study assistant');
    }

    public function test_after_sign_up_the_companion_asks_the_grade_level_and_saves_it(): void
    {
        // No questions before an account exists.
        $this->get('/')->assertOk()->assertDontSee('Which grade are you in?')->assertDontSee('Masari companion')->assertDontSee('long form');
        $this->postJson('/companion', ['key' => 'stage', 'value' => 'grade12'])->assertOk()->assertJsonPath('options.0.url', route('register'));

        // After first name, last name and email, the next screen asks for the grade level, and nothing else opens first.
        $this->post('/register', ['first_name' => 'Lulwa', 'last_name' => 'Al-Fahad', 'email' => 'lulwa@example.test', 'terms' => 1])->assertRedirect('/grade');
        $this->get('/')->assertRedirect('/grade');
        $this->get('/chat')->assertRedirect('/grade');
        $this->get('/grade')->assertOk()->assertSee('Hi Lulwa. Which one are you?')->assertSeeInOrder(['High-school student', 'High-school graduate', 'University student'])->assertDontSee('Grade 12');
        $this->get('/grade?level=school')->assertOk()->assertSee('Hi Lulwa. Which grade are you in?')->assertSee('Grade 12')->assertDontSee('Current KU student')->assertDontSee('High-school graduate');
        // A university student picks the college first, then one of its majors.
        $major = Major::firstOrFail();
        $this->get('/grade?level=university')->assertOk()->assertSee('Which college and major are you in?')->assertSee($major->college->name_en)->assertSee($major->name_en)->assertDontSee('Grade 12');
        $this->get('/grade?level=university')->assertDontSee('Not decided yet');
        $this->post('/grade', ['stage' => 'ku', 'current_major_id' => 999999])->assertSessionHasErrors('current_major_id');
        $this->post('/grade', ['stage' => 'ku'])->assertSessionHasErrors('current_major_id');
        $this->post('/grade', ['stage' => 'grade13'])->assertSessionHasErrors('stage');
        $this->post('/grade', [])->assertSessionHasErrors('stage');
        $this->post('/grade', ['stage' => 'grade12'])->assertRedirect('/');
        $this->get('/grade')->assertRedirect('/');

        $user = User::where('email', 'lulwa@example.test')->firstOrFail();
        $this->assertSame('grade12', $user->education_stage);
        $this->assertNotNull($user->onboarded_at);

        // Back on the home page it offers its four functions instead of asking again.
        $this->get('/')->assertOk()->assertSee('Hi Lulwa. What can I help with?')->assertSee('KU guidance')->assertDontSee('Which grade are you in?');

        // Picking a pixel companion is switched off for now: the normal robot shows and there is no picker.
        $this->get('/chat')->assertOk()->assertSee('class="mascot"', false)->assertDontSee('Choose your companion')->assertDontSee('class="pet"', false);

        // Switched on, the picker is a row of small pictures; only the listed ones are accepted.
        config(['masari.companion.choose_pet' => true]);
        $this->get('/chat')->assertSee('Choose your companion')->assertSee('aria-label="Mishmish"', false)->assertDontSee('A curious cat for exploring.');
        $this->putJson('/companion/pet', ['pet' => 'dragon'])->assertStatus(422);
        $this->putJson('/companion/pet', ['pet' => 'owl'])->assertOk();
        $this->assertSame('owl', $user->fresh()->companion_pet);

        // The student can give the companion a name of their own, and clear it again.
        $this->putJson('/companion/name', ['name' => 'Noor'])->assertOk()->assertJsonPath('name', 'Noor');
        $this->get('/chat')->assertOk()->assertSee('Noor');
        $this->putJson('/companion/name', ['name' => ''])->assertOk()->assertJsonPath('name', 'Masari');
    }

    public function test_the_fuller_question_set_builds_a_profile_and_typed_questions_get_prototype_replies(): void
    {
        config(['masari.companion.questions' => ['who', 'stage', 'stream', 'school_percentage', 'apt_english', 'apt_math', 'subjects', 'interests', 'goal', 'challenge']]);
        $this->post('/register', ['first_name' => 'Ali', 'last_name' => 'Saleh', 'email' => 'ali@example.test', 'terms' => 1])->assertRedirect('/grade');
        $say = fn (string $key, mixed $value) => $this->postJson('/companion', ['key' => $key, 'value' => $value]);

        $say('who', 'school')->assertOk()->assertJsonPath('key', 'stage')->assertJsonMissing(['value' => 'ku']);
        $say('stage', 'graduate')->assertJsonPath('key', 'stream')->assertJsonMissing(['value' => 'undecided']);
        $say('stream', 'science')->assertJsonPath('type', 'number');
        $say('school_percentage', 140)->assertStatus(422);
        $say('school_percentage', 91)->assertJsonPath('key', 'apt_english');
        $say('apt_english', 80);
        $say('apt_math', 'skip')->assertJsonPath('type', 'multi');
        $say('subjects', ['Mathematics', 'Computer studies', 'Cooking']);
        $say('interests', ['Technology']);
        $say('goal', 'software developer')->assertJsonPath('key', 'challenge');
        $say('challenge', 'exams')->assertOk()->assertJsonPath('type', 'done')
            ->assertSee('From your scores')->assertSee('Computer Science')->assertSee('About exams')
            ->assertJsonPath('options.2.answer', 'ku');

        $user = User::where('email', 'ali@example.test')->firstOrFail();
        $this->assertSame(['Mathematics', 'Computer studies'], $user->favorite_subjects);
        $this->assertSame('software developer', $user->career_preferences);
        $this->assertEquals(91, $user->record->school_percentage);
        $this->assertNull($user->record->apt_math);
        $this->assertTrue($user->calculatorResults()->exists());
        // Recommendations come only from interest discovery, never from the set-up questions.
        $this->assertFalse($user->recommendations()->exists());

        // A typed study question gets a scripted reply that ends in a question; nothing is sent anywhere.
        $this->postJson('/assistant', ['message' => 'I am stressed about my physics exam'])->assertOk()
            ->assertJsonPath('tag', 'prototype')->assertSee('When is the exam?');
    }

    public function test_chatting_with_masari_opens_a_page_of_its_own_and_keeps_the_conversation(): void
    {
        // Visitors have no chat page.
        $this->get('/chat')->assertRedirect('/login');

        $this->actingAs(User::where('email', 'graduate@masari.test')->firstOrFail());

        // The search box sits under the four cards, not between Masari and them. Comparing, scholarships and files are not offered.
        $this->get('/')->assertSeeInOrder(['What can I help with?', 'Explore majors', 'Explore careers', 'name="q" type="search"'], false)
            ->assertDontSee('Find scholarships')->assertDontSee('Compare majors');
        $this->get('/dashboard')->assertOk()->assertDontSee('My files');
        $this->get('/discovery')->assertNotFound();

        // The home page shows Masari's opening line; every choice and the text field lead to the chat page.
        $this->get('/')->assertOk()->assertSee('Hi Mariam. What can I help with?')
            ->assertSee('/chat?answer=ku', false)->assertSee('action="'.route('chat').'"', false)->assertDontSee('x-data="companion', false);

        // The corner companion on other pages links there too; it is left out on the chat page itself.
        $this->get('/majors')->assertOk()->assertSee('mascot-dock', false)->assertSee(route('chat'), false);
        $this->get('/chat?answer=ku&label=KU+guidance')->assertOk()->assertSee('x-data="companion', false)
            ->assertSee('KU guidance')->assertDontSee('mascot-dock', false);

        // What is said is kept, so the page shows the conversation again after a reload.
        $this->postJson('/companion', ['answer' => 'ku', 'label' => 'KU guidance'])->assertOk()->assertSee('What do you need about Kuwait University?');
        $this->postJson('/assistant', ['message' => 'I am stressed about my exam'])->assertOk();
        $this->assertSame(['KU guidance', 'What do you need about Kuwait University?', 'I am stressed about my exam'], array_slice(array_column(session('assistant'), 'text'), 0, 3));
        $this->get('/chat')->assertOk()->assertSee('What do you need about Kuwait University?');

        // A new chat clears it.
        $this->deleteJson('/assistant')->assertNoContent();
        $this->assertEmpty(session('assistant', []));
    }

    public function test_companion_speaks_first_and_asks_about_school_and_study(): void
    {
        $step = fn (?string $answer = null) => $this->postJson('/assistant/guide', ['answer' => $answer, 'label' => 'x'])->assertOk();

        // A student is asked how studying is going; the follow-ups are general study advice.
        $this->actingAs(User::where('email', 'graduate@masari.test')->firstOrFail());
        $this->get('/dashboard')->assertOk()->assertSee('How is studying going this week?');
        $step('study_stress')->assertSee('When is your next exam?')->assertJsonPath('options.0.answer', 'stress_week');
        $step('stress_week')->assertSee('past papers')->assertJsonPath('options.0.answer', 'restart');
        $step('good_grades')->assertJsonPath('options.0.answer', 'check');

        // Study planning leads to the same advice by another door.
        $step('planning')->assertSee('What are you planning for?')->assertJsonPath('options.0.answer', 'tip_time');

        // On a major's page the opening question is about that major.
        $this->get('/majors/law')->assertOk()->assertSee('Thinking about Law?');

        // A KU student gets the same check-in, and is never pushed back to admission.
        $this->actingAs(User::where('email', 'ku@masari.test')->firstOrFail());
        $step('good_grades')->assertJsonPath('options.0.url', route('majors.index'));
    }

    public function test_guide_offers_options_and_asks_a_follow_up_for_the_one_chosen(): void
    {
        $step = fn (?string $answer = null) => $this->postJson('/assistant/guide', ['answer' => $answer, 'label' => $answer ? 'My answer' : null])->assertOk();

        // A visitor is asked where they are; checking eligibility leads to an account first.
        $step()->assertJsonPath('tag', 'guide')->assertJsonPath('options.2.answer', 'check');
        $step('check')->assertJsonPath('options.0.url', route('register'));

        // A student is offered Masari's four functions; only the one picked gets a follow-up question.
        $this->actingAs(User::where('email', 'graduate@masari.test')->firstOrFail());
        $step()->assertJsonMissingPath('step')->assertJsonCount(4, 'options')
            ->assertJsonPath('options.0.answer', 'checkin')->assertJsonPath('options.1.answer', 'match')
            ->assertJsonPath('options.2.answer', 'ku')->assertJsonPath('options.3.answer', 'planning');
        // Interest discovery is the 30 questions; with matches saved already it offers them or a fresh start.
        $step('match')->assertDontSee('Quick Discovery')->assertSee('profiler_');
        $step('ku')->assertJsonPath('options.0.answer', 'check')->assertDontSee('Find scholarships');
        $step('check')->assertJsonPath('options.0.answer', 'have_scores');
        $step('no_scores')->assertSee('never counted as zero')->assertJsonPath('options.0.url', route('calculator'));
        $this->assertSame('My answer', session('assistant')[count(session('assistant')) - 2]['text']);

        // Grade 10 cannot run the check yet; a current KU student is not offered admission at all.
        $this->actingAs(User::where('email', 'grade10@masari.test')->firstOrFail());
        $step('ku')->assertJsonPath('options.0.url', route('calculator'))->assertSee('See what I will need later');
        $this->actingAs(User::where('email', 'ku@masari.test')->firstOrFail());
        $step('ku')->assertSee('Mathematics')->assertDontSee('eligibility');
        $step('planning')->assertJsonPath('options.2.answer', 'plan');
    }

    public function test_assistant_guides_a_ku_student_and_asks_a_follow_up(): void
    {
        $this->actingAs(User::where('email', 'ku@masari.test')->firstOrFail());   // enrolled in Mathematics

        $this->postJson('/assistant', ['message' => 'Help me plan my next semester'])->assertOk()
            ->assertJsonPath('text', fn ($text) => str_contains($text, 'Mathematics') && str_contains($text, 'not in Masari yet') && str_ends_with($text, '?'));
    }

    public function test_quick_discovery_puts_interests_and_subjects_before_preferences(): void
    {
        $quick = app(QuickDiscovery::class);
        // Law matches the stated interest; Accounting only matches a chosen activity (Conventional).
        $items = $quick->suggest(['interests' => ['Law and society'], 'subjects' => [], 'activities' => ['C'], 'field' => 'Business']);
        $this->assertSame('law', Major::find($items[0]['major_id'])->slug);
    }

    public function test_transfer_requirements_are_public_and_editable_by_admin(): void
    {
        $this->get('/majors/finance')->assertOk()->assertSee('Transfer requirements')->assertSee('Not yet available');

        $major = Major::where('slug', 'finance')->first();
        $this->actingAs($this->admin());
        $this->put("/admin/majors/{$major->id}", ['college_id' => $major->college_id, 'name_en' => 'Finance', 'name_ar' => 'التمويل',
            'transfer_en' => 'Example transfer condition entered by an administrator.', 'transfer_source' => 'KU transfer rules'])->assertRedirect('/admin/majors');
        $this->post('/logout');

        $this->get('/majors/finance')->assertSee('Example transfer condition entered by an administrator.');
        $this->postJson('/assistant', ['message' => 'What are the transfer requirements for Finance?'])->assertOk()->assertSee('Example transfer condition');
    }

    public function test_requesting_regeneration_keeps_an_approved_mapping_active(): void
    {
        $this->actingAs($this->admin());
        $mapping = RiasecMapping::where('status', 'approved')->first();
        $this->put("/admin/riasec/{$mapping->id}", ['decision' => 'regenerate'])->assertRedirect('/admin/riasec');
        $this->assertSame('approved', $mapping->fresh()->status);
        $this->assertNotNull($mapping->fresh()->regeneration_requested_at);
    }

    public function test_assistant_actions_are_limited_to_the_allowlist(): void
    {
        config(['masari.assistant.actions' => ['major_details']]);
        $this->postJson('/assistant', ['message' => 'What are the requirements for Computer Engineering?'])->assertOk()->assertSee('not enabled')->assertDontSee('65%');
        $this->expectException(RuntimeException::class);
        app(AssistantTools::class)->run('delete_everything', fn () => true);
    }

    public function test_assistant_answers_from_catalogue_data(): void
    {
        $ask = fn (string $message) => $this->postJson('/assistant', ['message' => $message])->assertOk();

        $ask('What are the requirements for Computer Engineering?')
            ->assertJsonPath('tag', 'ku')
            ->assertJsonFragment(['label' => 'Kuwait University'])
            ->assertSee('65%')->assertSee('80%');
        $ask('Compare Accounting and Finance')->assertSee('compare?ids=');
        $this->assertSame(2, substr_count(urldecode($ask('Compare Accounting, Finance and Law')->json('links.0.url')), ',') + 1);
        $ask('What careers follow Computer Science?')->assertSee('Software Developer');
        $ask('Who can take the aptitude tests?')->assertSee('Grade 12');
        $this->assertStringContainsString('المعدل المكافئ', $ask('ما شروط القبول في المحاسبة؟')->json('text'));
        $ask('قارن بين المحاسبة والتمويل')->assertSee('compare?ids=');
        $ask('Can you write my essay about volcanoes?')->assertJsonPath('tag', 'prototype')->assertSee('I am a prototype');

        // Guests get no personal data.
        $ask('What do you recommend for me?')->assertSee('Log in');

        // A signed-in student gets their own status, and history can be cleared.
        $this->actingAs($this->student());
        $ask('Am I eligible for Computer Engineering?')->assertSee('With your saved information');
        $this->assertNotEmpty(session('assistant'));
        $this->deleteJson('/assistant')->assertNoContent();
        $this->assertEmpty(session('assistant'));
        $this->postJson('/assistant', ['message' => ''])->assertStatus(422);
    }

    public function test_masari_asks_the_30_questions_in_the_chat_and_works_out_the_interests(): void
    {
        $student = User::where('email', 'grade10@masari.test')->firstOrFail();
        $this->actingAs($student);
        $say = fn (array $body) => $this->postJson('/companion', $body);

        // With no saved answers the questionnaire page hands over to the chat.
        $this->get('/questionnaire')->assertRedirect();
        $say(['answer' => 'profiler_start', 'label' => 'Start'])->assertOk()
            ->assertJsonPath('key', 'i1')->assertJsonPath('type', 'scale')->assertJsonPath('of', 30)->assertJsonCount(6, 'options');

        // A typed answer is read into the scale; one that says nothing about liking is asked again.
        $say(['key' => 'i1', 'value' => 'the weather is nice'])->assertStatus(422);
        $say(['key' => 'i1', 'value' => 'I really love this'])->assertOk()->assertJsonPath('key', 'i2');
        $say(['key' => 'i2', 'value' => "I don't like it"])->assertOk()->assertJsonPath('key', 'i3');
        $say(['key' => 'i3', 'value' => 'لست متأكدا'])->assertOk()->assertJsonPath('key', 'i4');
        $this->assertSame([1 => 4, 2 => 1, 3 => 2], $student->profilerAnswers());

        // Stopping keeps the answers; starting again carries on from the next question.
        $say(['answer' => 'profiler_stop'])->assertOk()->assertSee('kept');
        $say(['answer' => 'profiler_start'])->assertOk()->assertJsonPath('key', 'i4');

        // The home page always opens with Masari's four choices; the chat page carries on with the next question.
        $this->get('/')->assertOk()->assertSee('What can I help with?')->assertSee('Interest discovery')->assertDontSee('4 of 30');
        $this->get('/chat')->assertOk()->assertSee('4 of 30');

        // Tapped answers finish it: investigative items are liked most, so that area comes out on top.
        foreach (config('masari.questionnaire.items') as $item) {
            if ($item['id'] > 3) {
                $last = $say(['key' => 'i'.$item['id'], 'value' => $item['dim'] === 'I' ? 4 : 1])->assertOk();
            }
        }
        $last->assertJsonPath('type', 'done')->assertSee('Investigative')->assertSee('Preliminary suggestions')->assertSee('Mathematics')
            ->assertJsonPath('options.0.url', route('recommendations'));
        $result = (object) ['answers' => $student->profilerAnswers(), 'scores' => $student->interestScores()];
        $this->assertSame(30, count($result->answers));
        $this->assertSame('I', RiasecScorer::top($result->scores, 1)[0]);
        // The answers become interests: strongly liked activities are Strong, disliked ones are avoided.
        $interests = app(InterestInterview::class)->interests($result->answers);
        $tag = fn (string $name) => ActivityTag::where('tag_name', $name)->value('id');
        $this->assertSame(['strong', 'like'], [$interests[$tag('Mathematics')]['strength'], $interests[$tag('Mathematics')]['stance']]);
        $this->assertSame('avoid', $interests[$tag('Business')]['stance']);
        $this->assertArrayNotHasKey($tag('Writing'), $interests);

        // The majors are ranked from those interests with the tag rules and saved as a dated run with course evidence.
        $run = $student->recommendations()->sole();
        $this->assertSame('mathematics', Major::find($run->items[0]['major_id'])->slug);
        $this->assertSame('required', $run->items[0]['evidence'][0]['category']);
        $this->assertLessThanOrEqual(5, count($run->items));
        $this->get('/recommendations')->assertOk()->assertSee('Your suggested majors')->assertSee('Calculus');
        $this->assertNull(session('profiler'));
        $this->get('/questionnaire')->assertOk()->assertSee('Your six interest areas');
    }

    public function test_majors_are_ranked_by_the_fixed_scoring_rules(): void
    {
        $ranker = app(MajorTagRanker::class);
        $tag = fn (string $name) => ActivityTag::where('tag_name', $name)->value('id');
        $slugs = fn (array $items) => Major::whereIn('id', array_column($items, 'major_id'))->pluck('slug', 'id')->all();

        // One Strong required match beats any number of Elective matches.
        $items = $ranker->rank([$tag('Programming') => ['strength' => 'strong', 'stance' => 'like'], $tag('Business') => ['strength' => 'strong', 'stance' => 'like']]);
        $names = $slugs($items);
        $this->assertSame('computer-science', $names[$items[0]['major_id']]);
        $this->assertSame(1, $items[0]['strong_required']);
        $accounting = collect($items)->first(fn ($i) => $names[$i['major_id']] === 'accounting');
        $this->assertSame(['strong_required' => 0, 'elective' => 1], ['strong_required' => $accounting['strong_required'], 'elective' => $accounting['elective']]);

        // A Possible interest scores in its own category, below a Strong one.
        $items = $ranker->rank([$tag('Law and justice') => ['strength' => 'possible', 'stance' => 'like'], $tag('Writing') => ['strength' => 'strong', 'stance' => 'like']]);
        $names = $slugs($items);
        $this->assertContains($names[$items[0]['major_id']], ['english-language-and-literature', 'mass-communication']);
        $law = collect($items)->first(fn ($i) => $names[$i['major_id']] === 'law');
        $this->assertSame(1, $law['possible_required']);

        // Each recommendation names its supporting course and whether it is required or elective.
        $this->assertSame('required', $items[0]['evidence'][0]['category']);
        $this->assertNotEmpty($items[0]['evidence'][0]['course_en']);

        // Fewer than five can be returned, never more; no interest gives no list; the same input gives the same order.
        $this->assertLessThan(5, count($items));
        $this->assertSame([], $ranker->rank([]));
        $this->assertSame($items, $ranker->rank([$tag('Law and justice') => ['strength' => 'possible', 'stance' => 'like'], $tag('Writing') => ['strength' => 'strong', 'stance' => 'like']]));

        // A pending link or a retired tag is not used; an avoided area never earns a point.
        $this->assertSame([], $ranker->rank([$tag('Teaching') => ['strength' => 'strong', 'stance' => 'like']]));
        ActivityTag::where('tag_name', 'Writing')->update(['status' => 'retired', 'retired_reason' => 'Test.']);
        $this->assertSame([], $ranker->rank([$tag('Writing') => ['strength' => 'strong', 'stance' => 'like']]));
        $this->assertSame([], $ranker->rank([$tag('Programming') => ['strength' => 'strong', 'stance' => 'avoid']]));
    }

    public function test_masari_discovers_interests_in_up_to_five_questions_and_suggests_majors_with_evidence(): void
    {
        $student = User::where('email', 'graduate@masari.test')->firstOrFail();
        $this->actingAs($student);
        $say = fn (array $body) => $this->postJson('/companion', $body);

        // The first question asks for an activity; a broad topic is narrowed down with one follow-up.
        $say(['answer' => 'discover_start', 'label' => 'Start'])->assertOk()->assertJsonPath('key', 'discover')->assertJsonPath('skip', true)->assertSee('an activity you enjoy');
        $say(['key' => 'discover', 'value' => 'I like technology'])->assertOk()->assertSee('within technology');
        $say(['key' => 'discover', 'value' => 'I love programming and building apps'])->assertOk()->assertSee('a different activity');
        $say(['key' => 'discover', 'value' => 'Working with data and statistics'])->assertOk()->assertSee('favourite subject');
        // Two clear interests and a favourite subject end the round before the fifth question.
        $done = $say(['key' => 'discover', 'value' => 'Mathematics'])->assertOk()->assertJsonPath('type', 'done')
            ->assertSee('Preliminary')->assertSee('Computer Science')->assertSee('did not affect');
        $done->assertJsonPath('options.0.url', route('recommendations'));

        $run = $student->recommendations()->firstOrFail();
        // The run is dated, and each major is saved with its rank, its reason and the evidence shown.
        $this->assertNotNull($run->recommended_at);
        $first = $run->majors->first();
        $this->assertSame(1, $first->rank);
        $this->assertStringContainsString('Computer Science', $first->reason);
        $this->assertSame('Programming Fundamentals', $first->evidence_snapshot['evidence'][0]['course_en']);
        $this->assertSame('computer-science', Major::find($run->items[0]['major_id'])->slug);
        // Stated interests are Strong; one shown only through the favourite subject is Possible.
        $levels = collect($run->interests())->pluck('strength', 'tag_en');
        $this->assertSame(['Programming' => 'strong', 'Data analysis' => 'strong', 'Mathematics' => 'possible'], $levels->all());
        // Profiling is off, so nothing inferred is saved: the interests lived only in that chat.
        $this->assertSame(0, $student->profileItems()->whereNotNull('tag_id')->count());

        $this->get('/recommendations')->assertOk()->assertSee('Your suggested majors')->assertSee('Preliminary')
            ->assertSee('Programming Fundamentals')->assertSee('Required')->assertSee('Sample record')->assertSee('Admission, checked separately');

        // An interest with no tag is saved as a pending suggestion and searched in the course titles.
        $say(['answer' => 'discover_again'])->assertOk();
        $say(['key' => 'discover', 'value' => 'counselling teenagers psychology'])->assertOk();
        $say(['key' => 'discover', 'value' => 'beekeeping'])->assertOk();
        $this->assertDatabaseHas('activity_tags', ['tag_name' => 'beekeeping', 'status' => 'pending']);
        // Skipping ends the round with what is known.
        $say(['key' => 'discover', 'value' => 'skip'])->assertOk()->assertJsonPath('type', 'done')->assertSee('Psychology');
        $this->assertSame(2, $student->recommendations()->count());

        // The dated history can be deleted by its owner only.
        $this->get('/recommendations')->assertOk()->assertSee('Earlier suggestions');
        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail())->delete("/recommendations/{$run->id}")->assertNotFound();
        $this->actingAs($student)->delete("/recommendations/{$run->id}")->assertRedirect('/recommendations');
        $this->assertSame(1, $student->recommendations()->count());

        // With permission, inferred interests are saved as provisional items the student confirms or removes.
        $student->update(['profiling_enabled' => true]);
        $say(['answer' => 'discover_again'])->assertOk();
        $say(['key' => 'discover', 'value' => 'I enjoy writing stories'])->assertOk();
        $say(['key' => 'discover', 'value' => 'skip'])->assertOk();
        $item = $student->profileItems()->whereNotNull('tag_id')->sole();
        $this->assertFalse($item->is_confirmed);
        $this->assertSame(['Writing', 'strong', 'like'], [$item->custom_text, $item->interest_strength, $item->interest_stance]);
        // A provisional interest is not presented as one of the student's confirmed interests.
        $this->assertNotContains('Writing', $student->fresh()->interests);
        $this->get('/preferences')->assertOk()->assertSee('Provisional')->assertSee('Writing');
        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail())->put("/preferences/items/{$item->id}")->assertNotFound();
        $this->actingAs($student)->put("/preferences/items/{$item->id}")->assertRedirect();
        $this->assertContains('Writing', $student->fresh()->interests);
        $this->delete("/preferences/items/{$item->id}")->assertRedirect();
        $this->assertSame(0, $student->profileItems()->whereNotNull('tag_id')->count());
        $student->recommendations()->latest('id')->first()->delete();

        // With nothing to go on, Masari does not invent a list.
        $say(['answer' => 'discover_again'])->assertOk();
        $say(['key' => 'discover', 'value' => 'skip'])->assertOk()->assertSee('do not know enough')->assertJsonPath('options.0.url', route('majors.index'));
        $this->assertSame(1, $student->recommendations()->count());
    }

    public function test_admins_activate_tags_and_approve_links_before_they_are_used(): void
    {
        $tag = ActivityTag::where('tag_name', 'Teaching')->firstOrFail();
        $link = MajorTagLink::where('tag_id', $tag->id)->firstOrFail();
        $interest = [$tag->id => ['strength' => 'strong', 'stance' => 'like']];

        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail())->put("/admin/tags/{$tag->id}", ['decision' => 'active'])->assertForbidden();
        $this->assertSame('pending', $tag->fresh()->status);

        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $this->get('/admin/tags')->assertOk()->assertSee('Teaching')->assertSee('Awaiting review');
        // An active tag with a pending link still does not count.
        $this->put("/admin/tags/{$tag->id}", ['decision' => 'active'])->assertRedirect('/admin/tags');
        $this->assertSame([], app(MajorTagRanker::class)->rank($interest));
        $this->put("/admin/tag-links/{$link->major_id}/{$tag->id}", ['decision' => 'approved'])->assertRedirect('/admin/tags');
        $this->assertSame('psychology', Major::find(app(MajorTagRanker::class)->rank($interest)[0]['major_id'])->slug);
        $this->assertNotNull(MajorTagLink::where('tag_id', $tag->id)->value('approved_by_user_id'));

        // Retiring needs a written reason and removes the tag from the ranking.
        $this->put("/admin/tags/{$tag->id}", ['decision' => 'retired'])->assertSessionHasErrors('reason');
        $this->put("/admin/tags/{$tag->id}", ['decision' => 'retired', 'reason' => 'Covered by another tag.'])->assertRedirect('/admin/tags');
        $this->assertSame([], app(MajorTagRanker::class)->rank($interest));
    }

    public function test_grades_attempts_rules_and_results_are_stored_as_the_proposal_describes(): void
    {
        $student = User::where('email', 'graduate@masari.test')->firstOrFail();
        $this->actingAs($student);
        $law = Major::where('slug', 'law')->firstOrFail();

        // One percentage per grade level; a changed aptitude score is a new attempt, and the latest one is used.
        $this->assertDatabaseHas('academic_results', ['user_id' => $student->id, 'grade_level' => 12, 'percentage' => 88]);
        $this->assertSame(1, $student->aptitudeAttempts()->where('test_type', 'english')->count());
        $this->post('/calculator', ['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => 80, 'apt_math' => 69])->assertRedirect('/calculator/results');
        $this->assertSame([74.0, 80.0], $student->aptitudeAttempts()->where('test_type', 'english')->pluck('score')->all());
        $this->assertSame(80.0, $student->fresh()->record->apt_english);

        // The latest actual result is saved once per major, with the rule versions it was checked against.
        $this->assertSame(Major::count(), $student->calculatorResults()->where('calculator_type', 'admission')->count());
        $saved = $student->calculatorResults()->where('target_major_id', $law->id)->sole();
        $this->assertSame(['actual', 'meets', 1], [$saved->input_mode, $saved->output_snapshot['status'], $saved->output_snapshot['rule_version']]);
        $this->assertEqualsCanonicalizing([$law->rule->id, KuRule::generalMinimum()->id], $saved->rules->pluck('id')->all());
        // Running it again refreshes the same rows; it does not add more.
        $this->post('/calculator', ['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => 80, 'apt_math' => 69]);
        $this->assertSame(Major::count(), $student->calculatorResults()->count());
        $this->get('/calculator/results')->assertOk()->assertDontSee('A rule changed after this check was saved');

        // An administrator's change is a new rule version; the old one is kept and the saved result is flagged.
        $first = $law->rule;
        $this->assertSame([1, 'approved', 'major'], [$first->version_number, $first->status, $first->scope]);
        $this->assertNotNull($first->sources->first()->public_url);
        $second = KuRule::publishForMajor($law, $first->academic_year, ['weights' => ['school' => 1.0], 'min_school' => 95.0], $first->source, User::where('role', 'admin')->first());
        $this->assertSame([2, 'superseded'], [$second->version_number, $first->fresh()->status]);
        $this->assertSame($second->id, $law->fresh()->rule->id);
        $this->assertSame($second->id, KuRule::publishForMajor($law, $first->academic_year, ['weights' => ['school' => 1.0], 'min_school' => 95.0], $first->source)->id);
        $this->get('/calculator/results')->assertOk()->assertSee('A rule changed after this check was saved');

        // The student can delete the saved results; another student's are untouched.
        $other = User::where('email', 'student@masari.test')->firstOrFail();
        app(AdmissionEvaluator::class)->saveResults($other, app(AdmissionEvaluator::class)->inputsFor($other));
        $this->delete('/calculator/results')->assertRedirect('/calculator');
        $this->assertSame(0, $student->calculatorResults()->count());
        $this->assertSame(Major::count(), $other->calculatorResults()->count());
        $this->get('/calculator/results')->assertRedirect('/calculator');

        // An emptied score is removed, never kept as zero.
        $this->post('/calculator', ['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => '']);
        $this->assertNull($student->fresh()->record->apt_english);
        $this->assertSame(0, $student->aptitudeAttempts()->where('test_type', 'english')->count());
    }

    public function test_open_access_opens_the_admin_area_without_credentials(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Open the admin area')->assertDontSee('name="password"', false);
        $this->post('/admin/login')->assertRedirect('/admin');
        $this->assertTrue(auth()->user()->isAdmin());
        $this->get('/admin')->assertOk();
    }

    public function test_admin_password_is_required_again_when_open_access_is_off(): void
    {
        config(['masari.open_access' => false]);
        $this->get('/admin/login')->assertOk()->assertSee('name="password"', false);
        $this->post('/admin/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/admin/login', ['email' => 'admin@masari.test', 'password' => env('DEMO_ADMIN_PASSWORD')])->assertRedirect('/admin');
    }

    public function test_students_cannot_open_the_admin_area(): void
    {
        $this->actingAs($this->student())->get('/admin')->assertForbidden();
    }

    public function test_a_student_can_reopen_and_delete_previous_chats(): void
    {
        $student = User::where('email', 'student@masari.test')->firstOrFail();
        $this->actingAs($student);

        // Nothing is kept until the student says something; then the chat is saved under their first message.
        $this->get('/chat')->assertOk()->assertSee('Nothing yet.')->assertSee(route('preferences'))->assertDontSee('Prototype');
        $this->postJson('/companion', ['answer' => 'checkin', 'label' => 'Study help'])->assertOk();
        $this->postJson('/companion', ['answer' => 'study_good', 'label' => 'Going well'])->assertOk();
        $chat = $student->chats()->sole();
        $this->assertSame('Study help', $chat->title);
        $this->assertCount(4, $chat->messages);
        $this->assertSame(['student', 'agent', 'student', 'agent'], $chat->messages->pluck('sender_role')->all());

        // A reply can be reported as incorrect, once, by the student whose chat it is.
        $reply = $chat->messages->last();
        $this->actingAs(User::where('email', 'grade10@masari.test')->firstOrFail())->postJson("/chat/messages/{$reply->id}/report")->assertNotFound();
        $this->actingAs($student)->postJson("/chat/messages/{$chat->messages->first()->id}/report")->assertNotFound();
        $this->postJson("/chat/messages/{$reply->id}/report")->assertOk()->assertJsonPath('reported', true);
        $this->assertSame('pending', $reply->fresh()->report_status);
        $this->get('/admin/reports')->assertForbidden();

        // An administrator sees the reported reply and the question before it, nothing else from the chat.
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $this->get('/admin/reports')->assertOk()->assertSee($reply->content)->assertSee('Going well')->assertDontSee($chat->messages[1]->content);
        $this->put("/admin/reports/{$reply->id}")->assertRedirect('/admin/reports');
        $this->assertSame('reviewed', $reply->fresh()->report_status);
        $this->actingAs($student);

        // A new chat moves the finished one to the list, and opening it brings the conversation back.
        $this->delete('/assistant')->assertRedirect('/chat');
        $this->get('/chat')->assertOk()->assertSee('Previous chats')->assertSee('Study help');
        $this->get('/chat/'.$chat->id)->assertRedirect('/chat');
        $this->get('/chat')->assertOk()->assertSee('Going well')->assertSee('Nothing yet.');

        // Another student cannot open or delete it; the owner can delete it.
        $this->actingAs(User::where('email', 'grade10@masari.test')->firstOrFail());
        $this->get('/chat/'.$chat->id)->assertNotFound();
        $this->delete('/chat/'.$chat->id)->assertNotFound();
        $this->actingAs($student)->delete('/chat/'.$chat->id)->assertRedirect('/chat');
        $this->assertSame(0, $student->chats()->count());
    }

    public function test_a_student_controls_what_masari_remembers_about_their_interests(): void
    {
        $student = User::where('email', 'student@masari.test')->firstOrFail();
        $this->actingAs($student);

        $this->get('/preferences')->assertOk()->assertSee('My interests and preferences')->assertSee('Mathematics');
        $this->put('/preferences', ['favorite_subjects' => ['Physics'], 'interests' => ['Health'], 'career_preferences' => 'Doctor'])->assertRedirect();
        $profile = $student->fresh();
        $this->assertSame(['Physics'], $profile->favorite_subjects);
        $this->assertSame(['Health'], $profile->interests);
        $this->assertSame('Doctor', $profile->career_preferences);
        // The grade level is not part of this screen and stays as it was.
        $this->assertSame($student->education_stage, $profile->education_stage);

        $this->put('/preferences', ['interests' => ['Not an interest']])->assertSessionHasErrors('interests.0');

        // Interests are not limited to the list: the student can add their own words.
        $this->put('/preferences', ['interests' => ['Health'], 'own_interests' => 'robotics, بيئة'])->assertRedirect();
        $this->assertSame(['Health', 'robotics', 'بيئة'], $student->fresh()->interests);
        $this->assertDatabaseHas('student_profile_items', ['user_id' => $student->id, 'category' => 'interest', 'custom_text' => 'robotics', 'is_confirmed' => true]);

        $this->delete('/preferences')->assertRedirect();
        $profile->refresh();
        $this->assertSame([], $profile->favorite_subjects);
        $this->assertSame([], $profile->interests);
        $this->assertNull($profile->career_preferences);
    }
}
