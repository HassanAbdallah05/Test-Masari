<?php

namespace Tests\Feature;

use App\Models\Major;
use App\Models\RiasecMapping;
use App\Models\Scholarship;
use App\Models\User;
use App\Services\AdmissionEvaluator;
use App\Services\Assistant\AssistantTools;
use App\Services\Assistant\ClaudeChat;
use App\Services\InterestMatcher;
use App\Services\QuickDiscovery;
use App\Services\Ranking\DemoRanker;
use App\Services\RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        foreach (['/', '/majors', '/majors/computer-science', '/majors/law', '/careers', '/careers/software-developer', '/compare?ids=1,2,3', '/about', '/data', '/scholarships', '/login', '/register', '/admin/login'] as $url) {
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
        foreach (['/dashboard', '/calculator', '/recommendations', '/questionnaire', '/saved', '/profile'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/majors/computer-science/save')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/')->assertSee('Admin area')->assertSee('/admin/login');
    }

    public function test_open_access_lets_a_student_in_without_email_or_password_checks(): void
    {
        $sara = ['first_name' => 'Sara', 'last_name' => 'Al-Ali', 'username' => 'Sara.A'];
        $this->post('/register', $sara)->assertRedirect('/grade');
        $this->assertAuthenticated();
        $this->assertSame('Sara Al-Ali', User::where('username', 'sara.a')->value('name'));
        $this->get('/dashboard')->assertRedirect('/grade');
        $this->get('/onboarding')->assertOk();

        // Every onboarding question can be skipped, and finishing ends on a confirmation.
        $this->post('/onboarding', [])->assertRedirect('/onboarding/done');
        $this->get('/onboarding/done')->assertOk()->assertSee('Your profile is ready, Sara')
            ->assertSee('Go to the home page')->assertDontSee('aria-label="Your journey"', false);
        $this->get('/dashboard')->assertOk();
        $this->post('/logout');

        // A username belongs to one account. Returning with it opens that account; the admin account stays closed.
        $this->post('/register', $sara)->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'sara.a'])->assertRedirect('/dashboard');
        $this->post('/logout');
        $this->post('/login', ['username' => 'nobody'])->assertRedirect('/register');
        $this->post('/login', ['username' => 'admin'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_public_sign_up_only_creates_students(): void
    {
        config(['masari.open_access' => false]);
        $this->post('/register', ['first_name' => 'Test', 'last_name' => 'User', 'username' => 'tester', 'email' => 'new@masari.test', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'privacy' => '1', 'role' => 'admin'])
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
        $this->assertNull($student->record()->first()->apt_english);
        $this->assertSame(88.0, $student->record()->first()->school_percentage);

        // Before Grade 12 the page explains each major's requirements and what will be needed later.
        $this->get('/calculator')->assertOk()->assertSee('What you will need later')->assertSee('Final high-school percentage')->assertSee('Admission: Not checked')->assertDontSee('Check requirements');
        $this->post('/calculator', ['stage' => 'grade10', 'school_percentage' => 88])->assertSessionHasErrors('stage');
        $this->get('/dashboard')->assertOk()->assertSee('Plan ahead for admission')->assertDontSee('My eligibility')->assertDontSee('English aptitude test');

        $answers = [];
        foreach (config('masari.questionnaire.items') as $item) {
            $answers[$item['id']] = $item['dim'] === 'A' ? 4 : 1;
        }
        // Finishing the questionnaire leads straight to the ranked majors.
        $this->post('/questionnaire', ['answers' => $answers])->assertRedirect('/recommendations');

        $rec = $student->recommendations()->first();
        $this->assertSame('full', $rec->basis);
        $this->assertLessThanOrEqual(5, count($rec->items));
        $this->assertSame('english-language-and-literature', Major::find($rec->items[0]['major_id'])->slug);
        $this->get('/recommendations')->assertOk()->assertSee('Admission: Not checked')->assertSee('Interest suitability: Available');
    }

    public function test_student_journey_calculator_questionnaire_recommendations(): void
    {
        $this->actingAs($this->student());

        foreach (['/dashboard', '/profile', '/saved', '/settings', '/calculator', '/questionnaire', '/recommendations'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post('/calculator', ['stage' => 'grade12', 'stream' => 'science', 'school_percentage' => 91.5, 'apt_english' => 78, 'apt_math' => 84, 'apt_chemistry' => ''])
            ->assertRedirect();
        $this->get('/calculator/results')->assertOk()->assertSee('Meets checked requirements');

        $this->post('/majors/computer-science/save')->assertRedirect();
        $this->get('/saved')->assertSee('Computer Science');

        // Incomplete questionnaire is rejected.
        $this->post('/questionnaire', ['answers' => [1 => 4]])->assertSessionHasErrors();
        $answers = [];
        foreach (config('masari.questionnaire.items') as $item) {
            $answers[$item['id']] = in_array($item['dim'], ['I', 'C']) ? 4 : 1;
        }
        $this->post('/questionnaire', ['answers' => $answers])->assertRedirect('/recommendations');
        $this->assertSame(20, $this->student()->questionnaireResults()->first()->scores['I']);

        $rec = $this->student()->recommendations()->first();
        $this->assertLessThanOrEqual(5, count($rec->items));
        $ids = collect($rec->items)->pluck('major_id');
        $this->assertSame($ids->count(), $ids->unique()->count());

        // Every recommended major has an approved mapping. A completed eligibility check narrows
        // the list to majors whose checked requirements are met.
        $this->assertSame('full', $rec->basis);
        $this->assertSame(config('masari.admission.cycle'), $rec->rule_cycle);
        $this->assertEmpty($ids->diff(app(RecommendationService::class)->candidates($this->student())->keys()));
        $this->assertArrayHasKey('correlation', $rec->items[0]);
        $this->get('/recommendations')->assertSee('Chosen from the majors whose checked requirements you meet.')->assertSee('Why this major?');

        // The same inputs give the saved ranking back; a changed score gives a new one.
        $this->post('/recommendations')->assertRedirect('/recommendations');
        $this->assertSame($rec->id, $this->student()->recommendations()->first()->id);
        $this->post('/calculator', ['stage' => 'grade12', 'stream' => 'science', 'school_percentage' => 91.5, 'apt_english' => 78])->assertRedirect();
        $this->assertNotSame($rec->id, $this->student()->recommendations()->first()->id);
        $this->get('/recommendations')->assertOk()->assertSee('Interest alignment')->assertSee('Eligibility: Checked separately');
        $this->get('/dashboard')->assertOk();
    }

    public function test_ranker_output_is_verified_by_the_backend(): void
    {
        $service = app(RecommendationService::class);
        $this->assertSame([3, 1], $service->verify([3, 1, 3], [1, 2, 3]));
        $this->assertCount(5, $service->verify([1, 2, 3, 4, 5, 6, 7], [1, 2, 3, 4, 5, 6, 7]));
        $this->expectException(RuntimeException::class);
        $service->verify([1, 99], [1, 2, 3]);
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
        $this->post('/register', ['first_name' => 'Dana', 'last_name' => 'Al-Sabah', 'username' => 'dana'])->assertRedirect('/grade');
        $this->get('/onboarding')->assertOk()->assertSee('Are you in high school or at Kuwait University?')->assertSee('Which college and major are you in?')->assertSee('Choose a college');

        $major = Major::where('slug', 'finance')->first();
        $this->post('/onboarding', ['stage' => 'ku', 'current_major_id' => $major->id, 'stream' => 'science', 'apt_english' => 90])->assertRedirect('/onboarding/done');
        $user = User::where('username', 'dana')->first();
        $this->assertSame('ku', $user->profile->stage);
        $this->assertSame($major->id, $user->profile->current_major_id);
        $this->assertNull($user->profile->stream);
        $this->assertNull($user->record->apt_english);

        $this->get('/profile')->assertOk()->assertSee('Current college and major');
        $this->get('/dashboard')->assertOk()->assertSee('Finance')->assertSee('College of Business Administration')->assertSee('My major')->assertDontSee('High-school percentage');
        $this->get('/calculator')->assertOk()->assertSee('This calculator is for high-school applicants');
        $this->get('/majors/law')->assertOk()->assertSee('Transfer requirements');

        $answers = [];
        foreach (config('masari.questionnaire.items') as $item) {
            $answers[$item['id']] = $item['dim'] === 'I' ? 4 : 1;
        }
        $this->post('/questionnaire', ['answers' => $answers]);
        $this->post('/recommendations')->assertRedirect('/recommendations');
        $this->assertSame('full', $user->recommendations()->first()->basis);
        $this->get('/recommendations')->assertOk()->assertSee('Transfer: Not checked');
    }

    public function test_pearson_correlation_is_computed_by_laravel_and_never_fabricated(): void
    {
        $matcher = app(InterestMatcher::class);
        $up = ['R' => 1, 'I' => 2, 'A' => 3, 'S' => 4, 'E' => 5, 'C' => 6];

        $this->assertEqualsWithDelta(1.0, $matcher->correlation($up, ['R' => 10, 'I' => 20, 'A' => 30, 'S' => 40, 'E' => 50, 'C' => 60]), 0.0001);
        $this->assertEqualsWithDelta(-1.0, $matcher->correlation($up, ['R' => 6, 'I' => 5, 'A' => 4, 'S' => 3, 'E' => 2, 'C' => 1]), 0.0001);
        // Worked by hand: sum of products 14.5, sum of squares 17.5 each, so r = 14.5 / 17.5.
        $this->assertEqualsWithDelta(14.5 / 17.5, $matcher->correlation($up, ['R' => 2, 'I' => 1, 'A' => 4, 'S' => 3, 'E' => 6, 'C' => 5]), 0.0001);

        // A constant profile has no defined correlation: null, not zero.
        $flat = array_fill_keys(['R', 'I', 'A', 'S', 'E', 'C'], 3);
        $this->assertNull($matcher->correlation($flat, $up));
        $this->assertNull($matcher->correlation($up, $flat));
        $this->assertSame([9 => 1.0], array_map(fn ($v) => round($v, 4), $matcher->correlations($up, [7 => $flat, 9 => $up])));

        $this->assertSame([9, 7], (new DemoRanker)->rank([7 => -0.2, 9 => 0.8]));
    }

    public function test_recommendations_cover_every_major_when_no_checked_major_is_met(): void
    {
        // A graduate whose grades meet nothing still gets interest recommendations.
        $this->post('/register', ['first_name' => 'Low', 'last_name' => 'Score', 'username' => 'low']);
        $this->post('/onboarding', ['stage' => 'graduate', 'stream' => 'arts', 'school_percentage' => 55]);
        $user = User::where('username', 'low')->first();
        $answers = [];
        foreach (config('masari.questionnaire.items') as $item) {
            $answers[$item['id']] = $item['dim'] === 'I' ? 4 : ($item['dim'] === 'C' ? 3 : 1);
        }
        $this->post('/questionnaire', ['answers' => $answers]);
        $this->post('/recommendations')->assertRedirect('/recommendations');

        $rec = $user->recommendations()->first();
        $this->assertNotEmpty($rec->items);
        $this->get('/recommendations')->assertOk()->assertSee('Full RIASEC recommendations')
            ->assertSee('Does not meet checked requirements')->assertSee('Eligibility: Checked separately');
    }

    public function test_a_named_career_breaks_ties_in_quick_discovery_and_is_kept_on_the_profile(): void
    {
        $student = User::where('username', 'mariam')->firstOrFail();
        $this->actingAs($student);

        // Accounting and Finance carry the same tags, so the career decides which comes first.
        $career = Major::where('slug', 'finance')->first()->careers->first();
        $this->post('/discovery', ['interests' => ['Business'], 'subjects' => ['Economics'], 'career' => 'I want to be a '.$career->title_en])->assertRedirect('/recommendations');

        $rec = $student->recommendations()->first();
        $this->assertSame($career->id, $rec->items[0]['reasons']['career']);
        $this->assertTrue(Major::find($rec->items[0]['major_id'])->careers->contains($career));
        $this->assertStringContainsString($career->title_en, $student->profile()->first()->career_preferences);
        $this->get('/recommendations')->assertOk()->assertSee('Quick Discovery complete')->assertSee('Leads to a career you mentioned');
    }

    public function test_eligibility_results_explain_statuses_and_comparison_shows_the_students_own_status(): void
    {
        $this->actingAs(User::where('username', 'mariam')->firstOrFail());

        $this->post('/calculator', ['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => 74])->assertRedirect();
        $this->get('/calculator/results')->assertOk()
            ->assertSee('Still needed')->assertSee('Mathematics aptitude test')
            // Only English and mathematics are collected; a major that also counts another test is not judged.
            ->assertSee('which Masari does not collect yet')
            ->assertSee('Eligibility not yet determined')->assertSee('Masari still needs information from you to finish this check.');
        $this->get('/calculator')->assertOk()->assertSee('name="apt_math"', false)->assertDontSee('name="apt_arabic"', false)->assertDontSee('name="apt_chemistry"', false);
        $this->get('/compare?ids=1,2')->assertOk()->assertSee('Your eligibility');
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
        $this->actingAs(User::where('username', 'noura')->firstOrFail());
        $this->post('/admin/scholarships', ['title_en' => 'X', 'title_ar' => 'X'])->assertForbidden();
        $this->assertDatabaseMissing('scholarships', ['title_en' => 'X']);

        // An admin cannot mark a record as checked without the official page it was checked against.
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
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
            ->assertDontSee('Choose your companion')->assertDontSee('class="pet"', false)
            ->assertDontSee('x-data="companion', false)->assertDontSee('mascot-dock', false)->assertDontSee('Prototype');
        $this->get('/majors')->assertOk()->assertDontSee('mascot-dock', false);

        // A student sees every option at once, each with where it stands, and no step numbers.
        $this->actingAs(User::where('username', 'mariam')->firstOrFail());
        $this->get('/onboarding')->assertOk()->assertSee('agent-bubble', false);
        $this->get('/dashboard')->assertOk()->assertSeeInOrder(['My academic profile', 'High-school percentage', 'My eligibility', 'Not checked yet', 'My matches', 'Saved majors'])
            ->assertDontSee('Your next step')->assertDontSee('aria-current="step"', false);

        // Grade 10 plans ahead instead of checking; a KU student sees their major instead of admission.
        $this->actingAs(User::where('username', 'yousef')->firstOrFail());
        $this->get('/dashboard')->assertOk()->assertSee('Plan ahead for admission')->assertDontSee('My eligibility');
        $this->actingAs(User::where('username', 'fahad')->firstOrFail());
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
        $noura = User::where('username', 'noura')->firstOrFail();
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

        // After first name, last name and username, the next screen asks for the grade level, and nothing else opens first.
        $this->post('/register', ['first_name' => 'Lulwa', 'last_name' => 'Al-Fahad', 'username' => 'lulwa'])->assertRedirect('/grade');
        $this->get('/')->assertRedirect('/grade');
        $this->get('/chat')->assertRedirect('/grade');
        $this->get('/grade')->assertOk()->assertSee('Hi Lulwa. Are you in high school or at Kuwait University?')->assertDontSee('Grade 12');
        $this->get('/grade?level=school')->assertOk()->assertSee('Hi Lulwa. Which grade are you in?')->assertSee('Grade 12')->assertDontSee('Current KU student');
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

        $user = User::where('username', 'lulwa')->firstOrFail();
        $this->assertSame('grade12', $user->profile->stage);
        $this->assertNotNull($user->profile->onboarded_at);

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
        $this->post('/register', ['first_name' => 'Ali', 'last_name' => 'Saleh', 'username' => 'ali.s'])->assertRedirect('/grade');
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

        $user = User::where('username', 'ali.s')->firstOrFail();
        $this->assertSame(['Mathematics', 'Computer studies'], $user->profile->favorite_subjects);
        $this->assertSame('software developer', $user->profile->career_preferences);
        $this->assertEquals(91, $user->record->school_percentage);
        $this->assertNull($user->record->apt_math);
        $this->assertTrue($user->admissionResults()->exists());
        $this->assertTrue($user->recommendations()->exists());

        // A typed study question gets a scripted reply that ends in a question; nothing is sent anywhere.
        $this->postJson('/assistant', ['message' => 'I am stressed about my physics exam'])->assertOk()
            ->assertJsonPath('tag', 'prototype')->assertSee('When is the exam?');
    }

    public function test_a_student_can_add_open_and_remove_their_own_pdf_files(): void
    {
        Storage::fake('local');
        $noura = User::where('username', 'noura')->firstOrFail();
        $pdf = fn (string $name, int $kb = 200) => UploadedFile::fake()->create($name, $kb, 'application/pdf');

        // Visitors cannot upload.
        $this->postJson('/files', ['file' => $pdf('notes.pdf')])->assertUnauthorized();

        // A student adds a PDF from the companion; it is stored privately and linked in the reply.
        $this->actingAs($noura);
        $this->postJson('/files', ['file' => $pdf('physics-notes.pdf')])->assertCreated()->assertJsonPath('tag', 'file')->assertJsonPath('links.0.label', 'physics-notes.pdf');
        $document = $noura->documents()->firstOrFail();
        Storage::disk('local')->assertExists($document->path);
        $this->get('/dashboard')->assertOk()->assertSee('My files')->assertSee('physics-notes.pdf');
        $this->get("/files/{$document->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Only PDFs, and only up to 10 MB.
        $this->postJson('/files', ['file' => UploadedFile::fake()->create('photo.png', 50, 'image/png')])->assertStatus(422)->assertSee('Only PDF files can be added.');
        $this->postJson('/files', ['file' => $pdf('huge.pdf', 11000)])->assertStatus(422);

        // Another student can neither open nor remove it.
        $this->actingAs(User::where('username', 'mariam')->firstOrFail());
        $this->get("/files/{$document->id}")->assertForbidden();
        $this->delete("/files/{$document->id}")->assertForbidden();

        // The owner can remove it, and the stored file goes too.
        $this->actingAs($noura);
        $this->delete("/files/{$document->id}")->assertRedirect();
        $this->assertModelMissing($document);
        Storage::disk('local')->assertMissing($document->path);
    }

    public function test_chatting_with_masari_opens_a_page_of_its_own_and_keeps_the_conversation(): void
    {
        // Visitors have no chat page.
        $this->get('/chat')->assertRedirect('/login');

        $this->actingAs(User::where('username', 'mariam')->firstOrFail());

        // The search box sits under the six cards, not between Masari and them.
        $this->get('/')->assertSeeInOrder(['What can I help with?', 'Explore majors', 'Find scholarships', 'name="q" type="search"'], false);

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
        $this->actingAs(User::where('username', 'mariam')->firstOrFail());
        $this->get('/dashboard')->assertOk()->assertSee('How is studying going this week?');
        $step('study_stress')->assertSee('When is your next exam?')->assertJsonPath('options.0.answer', 'stress_week');
        $step('stress_week')->assertSee('past papers')->assertJsonPath('options.0.answer', 'restart');
        $step('good_grades')->assertJsonPath('options.0.answer', 'check');

        // Study planning leads to the same advice by another door.
        $step('planning')->assertSee('What are you planning for?')->assertJsonPath('options.0.answer', 'tip_time');

        // On a major's page the opening question is about that major.
        $this->get('/majors/law')->assertOk()->assertSee('Thinking about Law?');

        // A KU student gets the same check-in, and is never pushed back to admission.
        $this->actingAs(User::where('username', 'fahad')->firstOrFail());
        $step('good_grades')->assertJsonPath('options.0.url', route('majors.index'));
    }

    public function test_guide_offers_options_and_asks_a_follow_up_for_the_one_chosen(): void
    {
        $step = fn (?string $answer = null) => $this->postJson('/assistant/guide', ['answer' => $answer, 'label' => $answer ? 'My answer' : null])->assertOk();

        // A visitor is asked where they are; checking eligibility leads to an account first.
        $step()->assertJsonPath('tag', 'guide')->assertJsonPath('options.2.answer', 'check');
        $step('check')->assertJsonPath('options.0.url', route('register'));

        // A student is offered Masari's four functions; only the one picked gets a follow-up question.
        $this->actingAs(User::where('username', 'mariam')->firstOrFail());
        $step()->assertJsonMissingPath('step')->assertJsonCount(4, 'options')
            ->assertJsonPath('options.0.answer', 'checkin')->assertJsonPath('options.1.answer', 'match')
            ->assertJsonPath('options.2.answer', 'ku')->assertJsonPath('options.3.answer', 'planning');
        $step('match')->assertJsonPath('options.0.answer', 'long');
        $step('ku')->assertJsonPath('options.0.answer', 'check')->assertSee('Find scholarships');
        $step('check')->assertJsonPath('options.0.answer', 'have_scores');
        $step('no_scores')->assertSee('never counted as zero')->assertJsonPath('options.0.url', route('calculator'));
        $this->assertSame('My answer', session('assistant')[count(session('assistant')) - 2]['text']);

        // Grade 10 cannot run the check yet; a current KU student is not offered admission at all.
        $this->actingAs(User::where('username', 'yousef')->firstOrFail());
        $step('ku')->assertJsonPath('options.0.url', route('calculator'))->assertSee('See what I will need later');
        $this->actingAs(User::where('username', 'fahad')->firstOrFail());
        $step('ku')->assertSee('Mathematics')->assertDontSee('eligibility');
        $step('planning')->assertJsonPath('options.2.answer', 'plan');
    }

    public function test_assistant_guides_a_ku_student_and_asks_a_follow_up(): void
    {
        $this->actingAs(User::where('username', 'fahad')->firstOrFail());   // enrolled in Mathematics

        $this->postJson('/assistant', ['message' => 'Help me plan my next semester'])->assertOk()
            ->assertJsonPath('text', fn ($text) => str_contains($text, 'Mathematics') && str_contains($text, 'not in Masari yet') && str_ends_with($text, '?'));
    }

    public function test_equal_interest_scores_give_no_fabricated_ranking(): void
    {
        $student = $this->student();
        $this->actingAs($student);
        $answers = [];
        foreach (config('masari.questionnaire.items') as $item) {
            $answers[$item['id']] = 2;
        }
        $this->post('/questionnaire', ['answers' => $answers]);
        $this->post('/recommendations');
        $this->assertSame(0, $student->recommendations()->count());
        $this->get('/recommendations')->assertOk()->assertSee('all equal');
    }

    public function test_a_ku_students_own_major_can_be_recommended(): void
    {
        $ku = User::where('email', 'ku@masari.test')->firstOrFail();   // enrolled in Mathematics
        $this->actingAs($ku);
        $answers = [];
        foreach (config('masari.questionnaire.items') as $item) {
            $answers[$item['id']] = $item['dim'] === 'I' ? 4 : ($item['dim'] === 'C' ? 3 : 0);
        }
        $this->post('/questionnaire', ['answers' => $answers]);
        $this->post('/recommendations');
        $ids = collect($ku->recommendations()->first()->items)->pluck('major_id');
        $this->assertTrue($ids->contains($ku->profile->current_major_id));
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

    public function test_quick_discovery_suggests_majors_without_grades_or_scores(): void
    {
        $student = User::where('email', 'grade10@masari.test')->firstOrFail();
        $this->actingAs($student);
        $this->get('/discovery')->assertOk()->assertSee('Preliminary');

        // Nothing chosen: nothing to match, nothing saved.
        $this->post('/discovery', [])->assertSessionHasErrors('discovery');
        $this->assertSame(0, $student->recommendations()->count());

        $this->post('/discovery', ['interests' => ['Business'], 'subjects' => ['Economics'], 'activities' => ['C']])->assertRedirect('/recommendations');
        $rec = $student->recommendations()->first();
        $this->assertSame('quick', $rec->basis);
        $this->assertSame(['Business'], $rec->inputs['interests']);
        $this->assertLessThanOrEqual(5, count($rec->items));
        $top = Major::find($rec->items[0]['major_id']);
        $this->assertContains($top->slug, ['accounting', 'finance']);
        $this->assertSame(['Business'], $rec->items[0]['reasons']['interests']);

        // The follow-up answer decides between tied fields.
        $this->post('/discovery', ['subjects' => ['Mathematics'], 'field' => 'Engineering'])->assertRedirect('/recommendations');
        $first = Major::find($student->recommendations()->first()->items[0]['major_id']);
        $this->assertSame('Engineering', $first->field_en);

        $this->get('/recommendations')->assertOk()
            ->assertSee('Quick Discovery suggestions')->assertSee('Preliminary')
            ->assertDontSee('%  match')->assertSee('Admission: Not checked');
        $this->post('/discovery', ['activities' => ['R', 'I', 'A']])->assertSessionHasErrors('activities');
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
        $student = User::where('username', 'noura')->firstOrFail();
        $this->actingAs($student);

        // Nothing is kept until the student says something; then the chat is saved under their first message.
        $this->get('/chat')->assertOk()->assertSee('Nothing yet.')->assertSee(route('preferences'))->assertDontSee('Prototype');
        $this->postJson('/companion', ['answer' => 'checkin', 'label' => 'Study help'])->assertOk();
        $this->postJson('/companion', ['answer' => 'study_good', 'label' => 'Going well'])->assertOk();
        $chat = $student->chats()->sole();
        $this->assertSame('Study help', $chat->title);
        $this->assertCount(4, $chat->messages);

        // A new chat moves the finished one to the list, and opening it brings the conversation back.
        $this->delete('/assistant')->assertRedirect('/chat');
        $this->get('/chat')->assertOk()->assertSee('Previous chats')->assertSee('Study help');
        $this->get('/chat/'.$chat->id)->assertRedirect('/chat');
        $this->get('/chat')->assertOk()->assertSee('Going well')->assertSee('Nothing yet.');

        // Another student cannot open or delete it; the owner can delete it.
        $this->actingAs(User::where('username', 'yousef')->firstOrFail());
        $this->get('/chat/'.$chat->id)->assertNotFound();
        $this->delete('/chat/'.$chat->id)->assertNotFound();
        $this->actingAs($student)->delete('/chat/'.$chat->id)->assertRedirect('/chat');
        $this->assertSame(0, $student->chats()->count());
    }

    public function test_a_student_controls_what_masari_remembers_about_their_interests(): void
    {
        $student = User::where('username', 'noura')->firstOrFail();
        $this->actingAs($student);

        $this->get('/preferences')->assertOk()->assertSee('My interests and preferences')->assertSee('Mathematics');
        $this->put('/preferences', ['favorite_subjects' => ['Physics'], 'interests' => ['Health'], 'career_preferences' => 'Doctor'])->assertRedirect();
        $profile = $student->profile()->first();
        $this->assertSame(['Physics'], $profile->favorite_subjects);
        $this->assertSame(['Health'], $profile->interests);
        $this->assertSame('Doctor', $profile->career_preferences);
        // The grade level is not part of this screen and stays as it was.
        $this->assertSame($student->profile->stage, $profile->stage);

        $this->put('/preferences', ['interests' => ['Not an interest']])->assertSessionHasErrors('interests.0');

        $this->delete('/preferences')->assertRedirect();
        $profile->refresh();
        $this->assertSame([], $profile->favorite_subjects);
        $this->assertSame([], $profile->interests);
        $this->assertNull($profile->career_preferences);
    }
}
