<?php

namespace Tests\Feature;

use App\Models\AcademicResult;
use App\Models\ActivityTag;
use App\Models\AptitudeAttempt;
use App\Models\CalculatorResult;
use App\Models\ChatMessage;
use App\Models\College;
use App\Models\DataUpdate;
use App\Models\KuRule;
use App\Models\KuSource;
use App\Models\Major;
use App\Models\MajorTagLink;
use App\Models\User;
use App\Services\AdmissionEvaluator;
use App\Services\Assistant\AssistantTools;
use App\Services\Assistant\CatalogAssistant;
use App\Services\Assistant\ClaudeChat;
use App\Services\MajorTagRanker;
use App\Services\RiasecScorer;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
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
        foreach (['/', '/majors', '/majors/computer-science', '/majors/law', '/careers', '/careers/software-developer', '/compare?ids=1,2', '/about', '/data', '/login', '/register', '/admin/login'] as $url) {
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
        foreach (['/dashboard', '/calculator/results', '/recommendations', '/saved', '/profile'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/majors/computer-science/save')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/admin/login');
        // The admin area is reached by its address; the student site does not link to it.
        $this->get('/')->assertOk()->assertDontSee(route('admin.dashboard'));
        $this->get('/admin/login')->assertOk()->assertSee('name="email"', false)->assertSee('name="password"', false);
        $this->get('/scholarships')->assertNotFound();
    }

    public function test_a_student_signs_up_and_logs_in_with_an_email_and_password(): void
    {
        // This test signs in many times in a row, more than the rate limit allows a real visitor.
        $this->withoutMiddleware(ThrottleRequests::class);
        $sara = ['first_name' => 'Sara', 'last_name' => 'Al-Ali', 'email' => 'Sara@Example.test', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'terms' => 1];
        // An account needs a password of at least 8 characters, repeated, and the accepted Terms and Privacy Policy.
        $this->post('/register', ['password' => null, 'password_confirmation' => null] + $sara)->assertSessionHasErrors('password');
        $this->post('/register', ['password' => 'short', 'password_confirmation' => 'short'] + $sara)->assertSessionHasErrors('password');
        $this->post('/register', ['password_confirmation' => 'something-else'] + $sara)->assertSessionHasErrors('password');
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

        // An email belongs to one account, and only the right password opens it.
        $this->post('/register', $sara)->assertSessionHasErrors('email');
        $this->get('/login')->assertOk()->assertSee('name="password"', false);
        $this->post('/login', ['email' => 'sara@example.test'])->assertSessionHasErrors('password');
        $this->post('/login', ['email' => 'sara@example.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'Sara@Example.test', 'password' => 'a-long-password'])->assertRedirect('/dashboard');

        // The student can change their email, but not to one another account uses.
        $settings = ['first_name' => 'Sara', 'last_name' => 'Al-Ali'];
        $this->get('/settings')->assertOk()->assertSee('name="email"', false)->assertDontSee('Interface language');
        $this->put('/settings', $settings + ['email' => 'student@masari.test'])->assertSessionHasErrors('email');
        $this->put('/settings', $settings + ['email' => 'Sara.New@Example.test'])->assertRedirect();
        $this->post('/logout');
        $this->post('/login', ['email' => 'sara@example.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'sara.new@example.test', 'password' => 'a-long-password'])->assertRedirect('/dashboard');
        $this->post('/logout');

        // Interest profiling is optional and off unless the student ticks it; it can be changed in settings.
        $this->assertFalse((bool) User::where('email', 'sara.new@example.test')->value('profiling_enabled'));
        $this->post('/register', ['first_name' => 'Huda', 'last_name' => 'Al-Omar', 'email' => 'huda@example.test', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'terms' => 1, 'profiling' => 1])->assertRedirect('/grade');
        $huda = User::where('email', 'huda@example.test')->firstOrFail();
        $this->assertTrue($huda->profiling_enabled);
        $this->post('/grade', ['stage' => 'grade12'])->assertRedirect();
        $this->put('/preferences/profiling', ['profiling_enabled' => 0])->assertRedirect();
        $this->assertFalse($huda->fresh()->profiling_enabled);
        $this->put('/preferences/profiling', ['profiling_enabled' => 1])->assertRedirect();
        $this->assertTrue($huda->fresh()->profiling_enabled);

        // The profile hub links to each part of the profile; pages are read-only until the student edits.
        $this->get('/profile')->assertOk()->assertSeeInOrder(['Personal information', 'Academic information', 'My interests and preferences', 'Recommendation history', 'My eligibility results', 'Chat history', 'Settings']);
        $this->get('/profile/academic')->assertOk()->assertSee('Edit information')->assertSee('Save changes')->assertSee('Cancel');
        $this->get('/settings')->assertOk()->assertSee('Edit information')->assertSee('Delete account');

        // Deleting the account asks for the current password and removes everything the student owns.
        $huda->rememberLikes(['Physics'], ['Health'], 'Doctor');
        $huda->saveScores(['school_percentage' => 90, 'apt_english' => 70]);
        $huda->answers()->create(['item_id' => '1', 'response_value' => 3]);
        $this->postJson('/companion', ['answer' => 'checkin', 'label' => 'Study help'])->assertOk();
        $this->post('/majors/law/save')->assertRedirect();
        $this->post('/calculator', ['major_id' => Major::where('slug', 'law')->value('id'), 'stage' => 'grade12', 'stream' => 'science', 'school_percentage' => 90, 'save' => 1])->assertRedirect();
        $this->delete('/settings/account', ['current_password' => 'wrong-password'])->assertSessionHasErrors('current_password');
        $this->assertNotNull($huda->fresh());
        $majors = Major::count();
        $rules = KuRule::count();
        $this->delete('/settings/account', ['current_password' => 'a-long-password'])->assertRedirect('/');
        $this->assertGuest();
        $this->assertNull(User::find($huda->id));
        foreach (['student_profile_items', 'academic_results', 'aptitude_attempts', 'student_answers', 'conversations', 'calculator_results', 'favorite_majors'] as $table) {
            $this->assertDatabaseMissing($table, ['user_id' => $huda->id]);
        }
        // Shared KU data stays, and the deleted account can no longer log in.
        $this->assertSame([$majors, $rules], [Major::count(), KuRule::count()]);
        $this->post('/login', ['email' => 'huda@example.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_public_sign_up_only_creates_students(): void
    {
        $this->post('/register', ['first_name' => 'Test', 'last_name' => 'User', 'terms' => 1, 'email' => 'new@masari.test', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'role' => 'admin'])
            ->assertRedirect('/grade');
        $this->assertSame('student', User::where('email', 'new@masari.test')->value('role'));
        $this->get('/admin')->assertForbidden();
        $this->get('/dashboard')->assertRedirect('/grade');
    }

    public function test_an_admin_logs_in_with_a_password_and_lands_in_the_admin_area(): void
    {
        $admin = ['email' => 'admin@masari.test', 'password' => env('DEMO_ADMIN_PASSWORD')];

        // The admin log-in page asks for an email and password, and turns a student away.
        $this->get('/admin/login')->assertOk()->assertSee('Administrator log in')->assertSee('name="password"', false)->assertDontSee('Password check is off');
        $this->post('/admin/login')->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => 'admin@masari.test', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => 'student@masari.test', 'password' => env('DEMO_STUDENT_PASSWORD')])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/admin/login', $admin)->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $this->post('/logout');

        // An administrator can also enter from the ordinary log-in page; a student there goes to the student site.
        $this->post('/login', $admin)->assertRedirect('/admin');
        $this->assertTrue(auth()->user()->isAdmin());
        $this->post('/logout');
        $this->post('/login', ['email' => 'student@masari.test', 'password' => env('DEMO_STUDENT_PASSWORD')])->assertRedirect('/dashboard');
        $this->get('/admin')->assertForbidden();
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
        // Law, Arts, Sharia and Social Sciences hold science graduates to the arts minimum too.
        $this->assertSame('not_met', $evaluator->evaluate(['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 75], $major('law'))['status']);
        $this->assertSame('meets', $evaluator->evaluate(['stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 80], $major('law'))['status']);

        // Science-only colleges turn an arts graduate down whatever the scores; Business admits both streams.
        $arts = ['stage' => 'graduate', 'stream' => 'arts', 'school_percentage' => 95, 'apt_english' => 80, 'apt_math' => 90, 'apt_arabic' => 85];
        $r = $evaluator->evaluate($arts, $engineering);
        $this->assertSame('not_met', $r['status']);
        $this->assertContains('Admits Science stream graduates only.', array_column($r['checks'], 'detail'));
        $this->assertSame('meets', $evaluator->evaluate($arts, $major('accounting'))['status']);

        // Medicine: 75% school, 15% English, 10% mathematics, and 85% or higher in the certificate.
        $r = $evaluator->evaluate(['school_percentage' => 98] + $base + ['apt_english' => 90, 'apt_math' => 80], $major('medicine'));
        $this->assertSame('meets', $r['status']);
        $this->assertEqualsWithDelta(95.0, $r['equivalent'], 0.01);
        $this->assertSame('not_met', $evaluator->evaluate(['school_percentage' => 84] + $base + ['apt_english' => 90, 'apt_math' => 80], $major('medicine'))['status']);

        // Education, science majors: English and mathematics 7.5% each, Arabic 5%. Arts majors there take arts graduates only.
        $r = $evaluator->evaluate($base + ['apt_english' => 80, 'apt_math' => 60, 'apt_arabic' => 70], $major('primary-education-science'));
        $this->assertEqualsWithDelta($base['school_percentage'] * .80 + 80 * .075 + 60 * .075 + 70 * .05, $r['equivalent'], 0.01);
        $this->assertSame('not_met', $evaluator->evaluate($base + ['apt_english' => 80, 'apt_arabic' => 70], $major('kindergarten-education'))['status']);

        // Business Administration: English aptitude 40% or higher.
        $this->assertSame('not_met', $evaluator->evaluate($base + ['apt_english' => 35, 'apt_math' => 90], $major('accounting'))['status']);

        // Grade 10 and 11 cannot sit aptitude tests, so nothing is checked.
        $this->assertSame('not_checked', $evaluator->evaluate(['stage' => 'grade10'] + $base, $engineering)['status']);
        $this->assertSame('not_checked', $evaluator->evaluate(['stage' => 'grade11'] + $base, $engineering)['status']);
    }

    public function test_students_set_their_gender_on_the_academic_profile(): void
    {
        $student = User::where('email', 'grade10@masari.test')->firstOrFail();
        $this->actingAs($student);

        $this->get('/profile/academic')->assertOk()->assertSee('Gender')->assertSee('Prefer not to say');
        $this->put('/profile', ['stage' => 'grade10', 'gender' => 'female'])->assertRedirect();
        $this->assertSame('female', $student->fresh()->gender);

        // A form without the field, such as onboarding, leaves it alone; an unknown value is refused.
        $this->put('/profile', ['stage' => 'grade10'])->assertRedirect();
        $this->assertSame('female', $student->fresh()->gender);
        $this->put('/profile', ['stage' => 'grade10', 'gender' => 'other'])->assertSessionHasErrors('gender');
        $this->put('/profile', ['stage' => 'grade10', 'gender' => ''])->assertRedirect();
        $this->assertNull($student->fresh()->gender);
    }

    public function test_grade_10_gets_interest_only_recommendations_and_no_aptitude_scores(): void
    {
        $student = User::where('email', 'grade10@masari.test')->firstOrFail();
        $this->actingAs($student);

        // Aptitude scores sent for a Grade 10 student are not stored.
        $this->put('/profile', ['stage' => 'grade10', 'school_percentage' => 88, 'apt_english' => 90, 'apt_math' => 90])->assertRedirect();
        $this->assertNull($student->fresh()->record->apt_english);
        $this->assertSame(88.0, $student->fresh()->record->school_percentage);

        // Before Grade 12 the calculator works on the grades the student expects: the result is shown as expected and never saved.
        $this->get('/calculator')->assertOk()->assertSee('Calculate')->assertSee('Grade 10')->assertDontSee('opens in Grade 12')->assertDontSee('GPA calculator')->assertDontSee('What-if');
        $this->post('/calculator', ['major_id' => Major::where('slug', 'law')->value('id'), 'stage' => 'grade10', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => 80, 'save' => 1])->assertOk()
            ->assertSee('Expected grades')->assertSee('Not final')->assertSee('Meets checked requirements')->assertDontSee('Save this result');
        $this->assertSame(0, $student->calculatorResults()->count());
        $this->assertNull($student->fresh()->record->apt_english);
        // "Edit inputs" brings back what was typed.
        $this->get('/calculator?major=law&edit=1')->assertOk()->assertSee('apt_english\u0022:80', false);
        $this->get('/dashboard')->assertOk()->assertSee('Try the grades you expect')->assertDontSee('My eligibility')->assertDontSee('English aptitude test');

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
        $this->get('/recommendations')->assertOk()->assertSee('No recommendations yet')->assertDontSee('Interest suitability: Available');
    }

    public function test_student_journey_calculator_questionnaire_recommendations(): void
    {
        $this->actingAs($this->student());

        foreach (['/dashboard', '/profile', '/saved', '/settings', '/calculator', '/recommendations'] as $url) {
            $this->get($url)->assertOk();
        }

        // The student picks a major, checks it with actual scores, and lands on that major's result page.
        $cs = Major::where('slug', 'computer-science')->firstOrFail();
        $this->post('/calculator', ['stage' => 'grade12', 'stream' => 'science', 'school_percentage' => 91.5, 'apt_english' => 78, 'apt_math' => 84])->assertSessionHasErrors('major_id');
        $this->post('/calculator', ['major_id' => $cs->id, 'stage' => 'grade12', 'stream' => 'science', 'school_percentage' => 91.5, 'apt_english' => 78, 'apt_math' => 84, 'apt_chemistry' => '', 'save' => 1])
            ->assertRedirect('/calculator/results/computer-science');
        // A Grade 12 result is labelled as not final, and every result says it is no guarantee.
        $this->get('/calculator/results/computer-science')->assertOk()->assertSee('Meets checked requirements')->assertSee('Not final')
            ->assertSee('Meeting the published conditions is not a guarantee of admission.')->assertDontSee('Save this result')
            ->assertSee('Edit inputs')->assertSee('Check another major')->assertSee('Discuss with Masari')->assertSee('My eligibility results');
        // Opened from a major, the calculator has that major already chosen.
        $this->get('/majors/law')->assertOk()->assertSee('/calculator?major=law', false);
        $this->get('/calculator?major=law')->assertOk()->assertSee('<option value="'.Major::where('slug', 'law')->value('id').'" selected', false);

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
        // New suggestions can be made straight from the interests the student has saved, with no new conversation.
        $this->get('/recommendations')->assertOk()->assertSee('Use my saved interests')->assertSee('Update my interests')->assertSee('No recommendations yet');
        $this->post('/recommendations')->assertRedirect('/recommendations');
        $this->assertSame(1, $this->student()->recommendations()->count());
        $this->get('/recommendations')->assertOk()->assertSee('Your recommended majors')->assertSee('Mathematics')->assertDontSee('>Compare<', false);
        // When the saved interests point to no major, nothing is invented: the student is sent to change them.
        $this->student()->rememberLikes([], ['Health'], null);
        $this->actingAs($this->student())->post('/recommendations')->assertRedirect('/preferences');
        $this->assertSame(1, $this->student()->recommendations()->count());
        $this->get('/dashboard')->assertOk();
    }

    public function test_admin_can_manage_catalogue_and_review_queues(): void
    {
        $this->actingAs($this->admin());
        foreach (['/admin', '/admin/colleges', '/admin/majors', '/admin/majors/create', '/admin/majors/1/edit', '/admin/careers', '/admin/careers/create', '/admin/careers/1/edit', '/admin/tags', '/admin/reports', '/admin/updates', '/admin/updates/1'] as $url) {
            $this->get($url)->assertOk();
        }

        // Colleges are a fixed list: one can be corrected, none can be added or deleted.
        $college = College::firstOrFail();
        $this->get('/admin/colleges')->assertOk()->assertDontSee('Add college')->assertDontSee('Delete');
        $this->put("/admin/colleges/{$college->id}", ['name_en' => 'College of Renamed Studies', 'name_ar' => $college->name_ar])->assertRedirect('/admin/colleges');
        $this->assertSame('College of Renamed Studies', $college->fresh()->name_en);
        $this->post('/admin/colleges', ['name_en' => 'College of New Studies', 'name_ar' => 'كلية جديدة'])->assertStatus(405);
        $this->delete("/admin/colleges/{$college->id}")->assertStatus(405);
        $this->assertSame(15, College::count());

        // The admin menu no longer offers scholarships or RIASEC mappings, and the majors list has no sample or rule labels.
        $this->get('/admin/majors')->assertOk()->assertDontSee('Sample record')->assertDontSee('Verified rule')->assertDontSee('RIASEC mappings')->assertDontSee('Scholarships')->assertDontSee('View the student site');
        $this->get('/admin/riasec')->assertNotFound();
        $this->get('/admin/scholarships')->assertNotFound();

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
        $this->post('/register', ['first_name' => 'Dana', 'last_name' => 'Al-Sabah', 'email' => 'dana@example.test', 'terms' => 1, 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertRedirect('/grade');
        $this->get('/onboarding')->assertOk()->assertSee('Are you in high school or at Kuwait University?')->assertSee('Which college and major are you in?')->assertSee('Choose a college');

        $major = Major::where('slug', 'finance')->first();
        $this->post('/onboarding', ['stage' => 'ku', 'current_major_id' => $major->id, 'stream' => 'science', 'apt_english' => 90])->assertRedirect('/onboarding/done');
        $user = User::where('email', 'dana@example.test')->first();
        $this->assertSame('ku', $user->education_stage);
        $this->assertSame($major->id, $user->enrolled_major_id);
        $this->assertNull($user->actual_stream);
        $this->assertNull($user->record->apt_english);

        $this->get('/profile/academic')->assertOk()->assertSee('Current college and major');
        $this->get('/dashboard')->assertOk()->assertSee('Finance')->assertSee('College of Business Administration')->assertSee('My major')->assertDontSee('High-school percentage');
        // A KU student has no admission to check: the calculator takes them to the GPA calculator.
        $this->get('/calculator')->assertRedirect('/calculator/gpa');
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

        // A missing score gives Cannot determine, never a pass or a fail, and names what is missing.
        $ce = Major::where('slug', 'computer-engineering')->firstOrFail();
        $this->post('/calculator', ['major_id' => $ce->id, 'stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => 74, 'save' => 1])->assertRedirect('/calculator/results/computer-engineering');
        $this->get('/calculator/results/computer-engineering')->assertOk()
            ->assertSee('Cannot determine')->assertSee('Missing information:')->assertSee('Mathematics aptitude test')
            ->assertDontSee('Masari still needs information from you to finish this check.')->assertSee('Met')->assertDontSee('Not final');
        // The Arabic test counts for Social Sciences, so it is asked for; chemistry is placement only and is not.
        $this->post('/calculator', ['major_id' => Major::where('slug', 'psychology')->value('id'), 'stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'save' => 1])->assertRedirect();
        $this->get('/calculator/results/psychology')->assertOk()->assertSee('Cannot determine')->assertSee('Arabic aptitude test');
        $this->get('/calculator')->assertOk()->assertSee('name="apt_math"', false)->assertSee('name="apt_arabic"', false)->assertDontSee('name="apt_chemistry"', false);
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
        $this->get('/dashboard')->assertOk()->assertSeeInOrder(['My academic profile', 'High-school percentage', 'My eligibility', 'Not checked yet', 'My recommendations', 'Saved majors'])
            ->assertDontSee('Your next step')->assertDontSee('aria-current="step"', false);

        // Grade 10 plans ahead instead of checking; a KU student sees their major instead of admission.
        $this->actingAs(User::where('email', 'grade10@masari.test')->firstOrFail());
        $this->get('/dashboard')->assertOk()->assertSee('Try the grades you expect')->assertDontSee('My eligibility');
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

    public function test_a_question_that_only_shares_words_with_majors_goes_to_claude(): void
    {
        $question = 'explain DFA from theory of computation';
        $this->assertSame('search', app(CatalogAssistant::class)->reply($question, null)['tag']);

        config(['masari.ai.live' => true]);
        $this->mock(ClaudeChat::class, fn ($mock) => $mock->shouldReceive('reply')->once()->andReturn('A DFA reads one symbol at a time. Want an example?'));
        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail());

        $this->postJson('/assistant', ['message' => $question])->assertOk()
            ->assertJsonPath('tag', 'ai')->assertJsonPath('links', [])->assertSee('A DFA reads one symbol at a time.');
    }

    public function test_a_question_about_a_major_is_answered_from_its_facts(): void
    {
        // Aptitude tests for a named major are its admission weights, not its overview.
        $this->assertStringContainsString('English aptitude test 15%',
            app(CatalogAssistant::class)->reply('what aptitude tests do i need to do for pharmacy?', null)['text']);

        // Any other question about the major goes to Claude with Masari's checked facts, and keeps the link to the major.
        config(['masari.ai.live' => true]);
        $this->mock(ClaudeChat::class, fn ($mock) => $mock->shouldReceive('reply')->once()
            ->withArgs(fn (string $system) => str_contains($system, 'Major: Pharmacy') && str_contains($system, 'College minimum: 80%'))
            ->andReturn('Pharmacy is demanding but very doable.'));
        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail());

        $this->postJson('/assistant', ['message' => 'is pharmacy hard?'])->assertOk()
            ->assertJsonPath('tag', 'ai')->assertJsonPath('links.0.url', route('majors.show', 'pharmacy'))
            ->assertSee('Pharmacy is demanding but very doable.');
    }

    public function test_the_home_page_starts_a_new_chat_and_the_chat_page_keeps_the_current_one(): void
    {
        $student = User::where('email', 'student@masari.test')->firstOrFail();
        $this->actingAs($student)->postJson('/assistant', ['message' => 'What are the requirements for Computer Engineering?'])->assertOk();
        $chat = session('chat_id');

        // Going back to the chat page carries on with the same conversation.
        $this->get('/chat')->assertOk()->assertDontSee('companion({ history: [],', false);
        $this->assertSame($chat, session('chat_id'));

        // The home page ask bar and its suggestions start a new one; the earlier chat stays in the list.
        $this->get('/')->assertSee('name="new" value="1"', false)->assertSee('/chat?new=1&amp;answer=', false);
        $this->get('/chat?new=1&q=hello')->assertRedirect('/chat?q=hello');
        $this->get('/chat?q=hello')->assertOk()->assertSee('companion({ history: [],', false)->assertSee(route('chat.open', $chat), false);
        $this->assertNull(session('chat_id'));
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
        $this->post('/register', ['first_name' => 'Lulwa', 'last_name' => 'Al-Fahad', 'email' => 'lulwa@example.test', 'terms' => 1, 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertRedirect('/grade');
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
        $this->post('/register', ['first_name' => 'Ali', 'last_name' => 'Saleh', 'email' => 'ali@example.test', 'terms' => 1, 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertRedirect('/grade');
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
        // Start from a new chat rather than the sample conversation this student already has.
        $this->deleteJson('/assistant')->assertNoContent();

        // Masari's question comes first, then the four cards. Search, comparing, scholarships and files are not offered here.
        $this->get('/')->assertSeeInOrder(['What can I help with?', 'Explore majors', 'Explore careers'], false)
            ->assertDontSee('name="q" type="search"', false)->assertDontSee('Find scholarships')->assertDontSee('Compare majors')->assertDontSee('Sample data');
        $this->get('/dashboard')->assertOk()->assertDontSee('My files');
        $this->get('/discovery')->assertNotFound();

        // The home page shows Masari's opening line; every choice and the text field lead to the chat page.
        $this->get('/')->assertOk()->assertSee('Hi Mariam. What can I help with?')
            ->assertSee('answer=ku', false)->assertSee('action="'.route('chat').'"', false)->assertDontSee('x-data="companion', false);

        // There is no floating chat robot on other pages; the chat is opened from the home page.
        $this->get('/majors')->assertOk()->assertDontSee('mascot-dock', false);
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
        // The floating chat robot is gone; the dashboard carries no chat prompt of its own.
        $this->get('/dashboard')->assertOk()->assertDontSee('How is studying going this week?');
        $step('study_stress')->assertSee('When is your next exam?')->assertJsonPath('options.0.answer', 'stress_week');
        $step('stress_week')->assertSee('past papers')->assertJsonPath('options.0.answer', 'restart');
        $step('good_grades')->assertJsonPath('options.0.answer', 'check');

        // Study planning leads to the same advice by another door.
        $step('planning')->assertSee('What are you planning for?')->assertJsonPath('options.0.answer', 'tip_time');

        // A major's page shows the major in the page's language only, with no floating chat prompt.
        $this->get('/majors/law')->assertOk()->assertDontSee('Thinking about Law?')->assertDontSee('الحقوق');
        $this->get('/majors')->assertOk()->assertSee('Search by name')->assertDontSee('المحاسبة</p>', false);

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
        // Interest discovery is a conversation; with matches saved already it offers them or a fresh start.
        $step('match')->assertDontSee('Quick Discovery')->assertSee('discover_');
        $step('ku')->assertJsonPath('options.0.answer', 'check')->assertDontSee('Find scholarships');
        $step('check')->assertJsonPath('options.0.answer', 'have_scores');
        $step('no_scores')->assertSee('never counted as zero')->assertJsonPath('options.0.url', route('calculator'));
        $this->assertSame('My answer', session('assistant')[count(session('assistant')) - 2]['text']);

        // Grade 10 tries expected grades; a current KU student is offered the GPA calculator, not admission.
        $this->actingAs(User::where('email', 'grade10@masari.test')->firstOrFail());
        $step('ku')->assertJsonPath('options.0.url', route('calculator'))->assertSee('Try the grades I expect');
        $this->actingAs(User::where('email', 'ku@masari.test')->firstOrFail());
        $step('ku')->assertSee('Mathematics')->assertJsonPath('options.1.url', route('calculator.gpa'))->assertDontSee('eligibility');
        $step('planning')->assertJsonPath('options.2.answer', 'plan');
    }

    public function test_assistant_guides_a_ku_student_and_asks_a_follow_up(): void
    {
        $this->actingAs(User::where('email', 'ku@masari.test')->firstOrFail());   // enrolled in Mathematics

        $this->postJson('/assistant', ['message' => 'Help me plan my next semester'])->assertOk()
            ->assertJsonPath('text', fn ($text) => str_contains($text, 'Mathematics') && str_contains($text, 'not in Masari yet') && str_ends_with($text, '?'));
    }

    public function test_majors_are_ranked_by_strong_required_then_possible_required_then_elective_matches(): void
    {
        [$coding, $data, $maths] = collect(['Coding fixture', 'Data fixture', 'Maths fixture'])
            ->map(fn ($name) => ActivityTag::create(['tag_name' => $name, 'name_ar' => $name, 'keywords' => [], 'status' => 'active', 'added_reason' => 'Test', 'is_sample' => true])->id)->all();
        $pending = ActivityTag::create(['tag_name' => 'Pending fixture', 'name_ar' => 'x', 'keywords' => [], 'status' => 'pending', 'added_reason' => 'Test', 'is_sample' => true])->id;
        [$a, $b, $c] = Major::orderBy('id')->take(3)->pluck('id')->all();
        MajorTagLink::whereIn('major_id', [$a, $b, $c])->delete();
        $link = fn (int $major, int $tag, array $categories, string $status = 'approved') => MajorTagLink::insert(['major_id' => $major, 'tag_id' => $tag, 'catalog_version' => 1, 'review_status' => $status,
            'supporting_course_evidence' => json_encode(array_map(fn ($cat) => ['name_en' => "Course $tag $cat", 'category' => $cat, 'source' => 'Test'], $categories))]);
        // A: one Strong required match. B: two elective matches, plus a required course on a tag that is not approved yet.
        // C: the same tag on a required and an elective course counts once, as required, and its tag is only Possible.
        $link($a, $coding, ['required']);
        $link($b, $coding, ['elective']);
        $link($b, $data, ['elective']);
        $link($b, $maths, ['required'], 'proposed');
        $link($b, $pending, ['required']);
        $link($c, $maths, ['elective', 'required']);

        $ranked = collect(app(MajorTagRanker::class)->rank([
            $coding => ['strength' => 'strong', 'stance' => 'like'], $data => ['strength' => 'strong', 'stance' => 'like'],
            $maths => ['strength' => 'possible', 'stance' => 'like'], $pending => ['strength' => 'strong', 'stance' => 'like'],
        ]))->whereIn('major_id', [$a, $b, $c])->values();

        $this->assertSame([$a, $c, $b], $ranked->pluck('major_id')->all());
        $this->assertSame([1, 0, 0], [$ranked[0]['strong_required'], $ranked[0]['possible_required'], $ranked[0]['elective']]);
        $this->assertSame([0, 1, 0], [$ranked[1]['strong_required'], $ranked[1]['possible_required'], $ranked[1]['elective']]);
        $this->assertSame([0, 0, 2], [$ranked[2]['strong_required'], $ranked[2]['possible_required'], $ranked[2]['elective']]);
        $this->assertLessThanOrEqual(MajorTagRanker::MAX, count(app(MajorTagRanker::class)->rank([$coding => ['strength' => 'strong', 'stance' => 'like']])));
    }

    public function test_discovery_questions_stay_in_their_own_chat_and_a_greeting_is_not_an_answer(): void
    {
        $student = User::where('email', 'graduate@masari.test')->firstOrFail();
        $this->actingAs($student);
        $say = fn (array $body) => $this->postJson('/companion', $body);

        // A round is started and one interest is given.
        $say(['answer' => 'discover_start', 'label' => 'Start'])->assertOk()->assertJsonPath('at', 1);
        $say(['key' => 'discover', 'value' => 'I love reading novels', 'label' => 'I love reading novels'])->assertOk()->assertJsonPath('at', 2);
        $first = session('chat_id');
        // The question is saved as a question, so it is not offered for reporting.
        $this->assertTrue(last($student->chats()->findOrFail($first)->history(40))['question']);
        // Reloading the same chat carries on with the question that is waiting.
        $this->get('/chat')->assertOk()->assertSee('a different activity');

        // A new chat from the home page does not inherit that round: typed text is a free question again.
        $this->followingRedirects()->get('/chat?new=1&q=hello')->assertOk()->assertDontSee('a different activity')->assertSee('What can I help with?');
        // The old page may still post an answer; Masari says the questions ended instead of refusing or ranking.
        $say(['key' => 'discover', 'value' => 'hello', 'label' => 'hello'])->assertOk()->assertJsonPath('key', null)->assertSee('Those questions have ended');
        $this->assertSame(0, $student->recommendations()->count());

        // The round waits in its own chat: opening that chat again carries on from the same question.
        $this->get("/chat/{$first}")->assertRedirect('/chat');
        // A reopened chat reads oldest first, ending with the latest message.
        $this->assertSame(['Start', 'I love reading novels'], collect(session('assistant'))->where('role', 'user')->pluck('text')->all());
        $this->assertStringContainsString('a different activity', last(session('assistant'))['text']);
        $this->get('/chat')->assertOk()->assertSee('a different activity');
        $say(['key' => 'discover', 'value' => 'I enjoy writing stories', 'label' => 'I enjoy writing stories'])->assertOk()->assertJsonPath('at', 3);
        // Deleting the chat ends its round.
        $this->delete("/chat/{$first}")->assertRedirect('/chat');
        $this->assertNull(session('rounds.'.$first));

        // In a round, a greeting is not an answer: the question is asked again without using one up.
        $say(['answer' => 'discover_start', 'label' => 'Start'])->assertOk();
        $say(['key' => 'discover', 'value' => 'hello', 'label' => 'hello'])->assertOk()->assertJsonPath('at', 1)->assertSee('did not tell me what you enjoy');
        // A second one in a row ends the round, and nothing is recommended from it.
        $say(['key' => 'discover', 'value' => 'idk', 'label' => 'idk'])->assertOk()->assertJsonPath('type', 'done')->assertSee('do not know enough');
        $this->assertDatabaseMissing('activity_tags', ['tag_name' => 'hello']);
        $this->assertSame(0, $student->recommendations()->count());
    }

    public function test_students_delete_their_chat_and_recommendation_history(): void
    {
        $student = User::where('email', 'graduate@masari.test')->firstOrFail();
        $other = User::where('email', 'student@masari.test')->firstOrFail();
        $this->actingAs($other)->postJson('/assistant', ['message' => 'What are the requirements for Law?'])->assertOk();
        $this->flushSession();
        $this->actingAs($student)->postJson('/assistant', ['message' => 'What are the requirements for Law?'])->assertOk();
        $say = fn (array $body) => $this->postJson('/companion', $body);
        foreach (['discover_start', 'discover_again'] as $start) {
            $say(['answer' => $start])->assertOk();
            $say(['key' => 'discover', 'value' => 'I love programming'])->assertOk();
            $say(['key' => 'discover', 'value' => 'skip'])->assertOk();
        }
        $chats = $student->chats()->count();
        $this->assertGreaterThan(0, $chats);
        $this->assertSame(2, $student->recommendations()->count());

        // The profile links to a chat history page, where one chat or all of them can be deleted.
        $this->get('/profile')->assertSee(route('chat.history'), false);
        $page = $this->get('/chat/history')->assertOk()->assertSee('Delete all')->assertSee('What are the requirements for Law?');
        $one = $student->chats()->first();
        $this->delete("/chat/{$one->id}", ['from_history' => 1])->assertRedirect('/chat/history');
        $this->assertModelMissing($one);
        $this->assertSame(0, ChatMessage::where('conversation_id', $one->id)->count());
        // Another student's chat cannot be deleted, and deleting all only touches the student's own.
        $this->delete('/chat/'.$other->chats()->value('id'))->assertNotFound();
        $this->delete('/chat/history')->assertRedirect('/chat/history');
        $this->assertSame(0, $student->chats()->count());
        $this->assertSame(1, $other->chats()->count());
        $this->assertNull(session('chat_id'));
        $this->get('/chat/history')->assertOk()->assertSee('No chats yet')->assertDontSee('Delete all');

        // Clearing the recommendation history keeps the student's saved interests.
        $this->get('/recommendations/history')->assertOk()->assertSee('Delete all');
        $items = $student->profileItems()->count();
        $this->delete('/recommendations/history')->assertRedirect('/recommendations/history');
        $this->assertSame(0, $student->recommendations()->count());
        $this->assertSame($items, $student->profileItems()->count());
        $this->get('/recommendations/history')->assertOk()->assertDontSee('Delete all');
    }

    public function test_claude_proposes_interest_tags_and_school_work_stays_unscored(): void
    {
        $student = User::where('email', 'graduate@masari.test')->firstOrFail();
        $writing = ActivityTag::where('tag_name', 'Writing')->value('id');
        config(['masari.ai.live' => true]);
        $this->mock(ClaudeChat::class, fn ($mock) => $mock->shouldReceive('reply')->andReturnUsing(fn (string $system, array $messages) => match ($messages[0]['content']) {
            'I keep a diary and write short poems' => '{"tags": ['.$writing.', 999], "avoid": false, "passing": false, "new": ""}',
            'I had to code a website for homework' => '{"tags": [], "avoid": false, "passing": true, "new": ""}',
            default => '{"tags": [], "avoid": false, "passing": false, "new": "Beekeeping"}',
        }));
        $this->actingAs($student);
        $say = fn (array $body) => $this->postJson('/companion', $body);

        $say(['answer' => 'discover_start'])->assertOk();
        $say(['key' => 'discover', 'value' => 'I keep a diary and write short poems'])->assertOk();
        $say(['key' => 'discover', 'value' => 'I had to code a website for homework'])->assertOk();
        // The third question ends the round; an enjoyed activity with no tag becomes a pending tag under Claude's short name.
        $say(['key' => 'discover', 'value' => 'I look after bees with my grandfather'])->assertOk()->assertJsonPath('type', 'done');
        $this->assertDatabaseHas('activity_tags', ['tag_name' => 'Beekeeping', 'status' => 'pending']);

        // Only the listed, active tag counts; the made-up id and the homework topic do not.
        $levels = collect($student->recommendations()->latest('id')->firstOrFail()->interests())->pluck('strength', 'tag_en');
        $this->assertSame(['Writing' => 'strong'], $levels->all());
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
        $last->assertJsonPath('type', 'done')->assertSee('Investigative')->assertSee('does not change your major recommendations')
            ->assertJsonPath('options.0.url', route('questionnaire'))->assertJsonPath('options.1.answer', 'discover_start');
        $result = (object) ['answers' => $student->profilerAnswers(), 'scores' => $student->interestScores()];
        $this->assertSame(30, count($result->answers));
        $this->assertSame('I', RiasecScorer::top($result->scores, 1)[0]);
        // The profiler is optional self-discovery: it never creates or changes recommendations.
        $this->assertSame(0, $student->recommendations()->count());
        $this->assertNull(session('profiler'));
        $this->get('/questionnaire')->assertOk()->assertSee('Your six interest areas');
    }

    public function test_students_only_see_approved_majors_that_ku_still_offers(): void
    {
        $programming = [ActivityTag::where('tag_name', 'Programming')->value('id') => ['strength' => 'strong', 'stance' => 'like']];
        $cs = Major::where('slug', 'computer-science')->firstOrFail();
        $this->assertContains($cs->id, array_column(app(MajorTagRanker::class)->rank($programming), 'major_id'));

        // A discontinued major keeps its page, with a note, but is not listed, checked or recommended.
        $this->actingAs($this->admin());
        $this->put("/admin/majors/{$cs->id}", ['college_id' => $cs->college_id, 'name_en' => $cs->name_en, 'name_ar' => $cs->name_ar, 'is_discontinued' => '1'])->assertRedirect('/admin/majors');
        $this->get('/admin/majors')->assertSee('Discontinued');
        $this->post('/logout');
        $this->get('/majors')->assertDontSee($cs->name_en);
        $this->get('/majors/computer-science')->assertOk()->assertSee('Kuwait University no longer offers this major')->assertDontSee('Check my eligibility');
        $this->assertNotContains($cs->id, array_column(app(MajorTagRanker::class)->rank($programming), 'major_id'));
        $this->actingAs($this->student())->get('/calculator')->assertOk()->assertDontSee('value="'.$cs->id.'"', false);
        $this->post('/logout');

        // A major waiting for review is hidden from students and visitors but open to admins.
        $law = Major::where('slug', 'law')->firstOrFail();
        $this->actingAs($this->admin())->put("/admin/majors/{$law->id}", ['college_id' => $law->college_id, 'name_en' => 'Law', 'name_ar' => $law->name_ar, 'review_status' => 'pending']);
        $this->get('/majors/law')->assertOk();
        $this->post('/logout');
        $this->get('/majors/law')->assertNotFound();
        $this->get('/majors')->assertDontSee('/majors/law"', false);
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

    public function test_masari_discovers_interests_in_up_to_three_questions_and_suggests_majors_with_evidence(): void
    {
        $student = User::where('email', 'graduate@masari.test')->firstOrFail();
        $this->actingAs($student);
        $say = fn (array $body) => $this->postJson('/companion', $body);

        // The first question asks for an activity; a broad topic is narrowed down with one follow-up.
        $say(['answer' => 'discover_start', 'label' => 'Start'])->assertOk()->assertJsonPath('key', 'discover')->assertJsonPath('skip', true)->assertSee('an activity you enjoy');
        $say(['key' => 'discover', 'value' => 'I love programming and building apps'])->assertOk()->assertSee('a different activity');
        $say(['key' => 'discover', 'value' => 'Working with data and statistics'])->assertOk()->assertSee('favourite subject');
        // Two clear interests and a favourite subject end the round at the third question.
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

        $this->get('/recommendations')->assertOk()->assertSee('Your recommended majors')->assertSee('Preliminary')
            ->assertSee('Programming Fundamentals')->assertSee('Required')->assertSee('Sample record')->assertSee('Admission, checked separately');

        // An interest with no tag is saved as a pending suggestion and searched in the course titles.
        $say(['answer' => 'discover_again'])->assertOk();
        $say(['key' => 'discover', 'value' => 'counselling teenagers psychology'])->assertOk();
        $say(['key' => 'discover', 'value' => 'beekeeping'])->assertOk();
        $this->assertDatabaseHas('activity_tags', ['tag_name' => 'beekeeping', 'status' => 'pending']);
        // Skipping ends the round with what is known.
        $say(['key' => 'discover', 'value' => 'skip'])->assertOk()->assertJsonPath('type', 'done')->assertSee('Psychology');
        $this->assertSame(2, $student->recommendations()->count());

        // Recommendation history is its own page; an earlier run opens as it was, and only its owner can open or delete it.
        $this->get('/recommendations/history')->assertOk()->assertSee('Recommendation history')->assertSee('Latest')->assertSee('recommendations?run='.$run->id, false);
        $this->get('/recommendations?run='.$run->id)->assertOk()->assertSee('Programming Fundamentals')->assertSee('Open the latest');
        $this->get('/recommendations')->assertOk()->assertDontSee('Programming Fundamentals')->assertDontSee('Open the latest');
        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail());
        $this->get('/recommendations?run='.$run->id)->assertNotFound();
        $this->delete("/recommendations/{$run->id}")->assertNotFound();
        $this->actingAs($student)->delete("/recommendations/{$run->id}")->assertRedirect('/recommendations/history');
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
        // (A new request loads the student afresh; the test does the same.)
        $this->actingAs($student->fresh());
        $this->get('/preferences')->assertOk()->assertSeeInOrder(['Suggested by Masari', 'Writing', 'Provisional', 'Favourite subjects', 'Save changes', 'role="switch" aria-checked="true"'], false);
        $this->get('/chat')->assertOk()->assertSee('1 suggestion to review');
        $this->get('/profile')->assertOk()->assertSee('1 suggestion to review');
        $this->actingAs(User::where('email', 'student@masari.test')->firstOrFail())->put("/preferences/items/{$item->id}")->assertNotFound();
        $this->actingAs($student)->put("/preferences/items/{$item->id}")->assertRedirect();
        $this->assertContains('Writing', $student->fresh()->interests);
        $this->delete("/preferences/items/{$item->id}")->assertRedirect();
        $this->assertSame(0, $student->profileItems()->whereNotNull('tag_id')->count());
        $student->recommendations()->latest('id')->first()->delete();

        // With nothing to go on, Masari does not invent a list.
        $say(['answer' => 'discover_again'])->assertOk();
        // A broad topic is narrowed with one follow-up question.
        $say(['key' => 'discover', 'value' => 'I like technology'])->assertOk()->assertSee('within technology');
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
        // Tags and links are listed ten at a time, each with its own pages.
        $page = $this->get('/admin/tags')->viewData('tags');
        $this->assertCount(10, $page->items());
        $this->assertSame(ActivityTag::count() - 10, count($this->get('/admin/tags?tags_page=2')->viewData('tags')->items()));
        $this->assertCount(10, $this->get('/admin/tags')->viewData('links')->items());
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
        $check = ['major_id' => $law->id, 'stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 88, 'apt_english' => 80, 'apt_math' => 69, 'save' => 1];

        // One percentage per grade level; a changed aptitude score is a new attempt, and the latest one is used.
        $this->assertDatabaseHas('academic_results', ['user_id' => $student->id, 'grade_level' => 12, 'percentage' => 88]);
        $this->assertSame(1, $student->aptitudeAttempts()->where('test_type', 'english')->count());
        $this->post('/calculator', $check)->assertRedirect('/calculator/results/law');
        $this->assertSame([74.0, 80.0], $student->aptitudeAttempts()->where('test_type', 'english')->pluck('score')->all());
        $this->assertSame(80.0, $student->fresh()->record->apt_english);

        // The latest actual result is saved once for the checked major, with the rule versions it was checked against.
        $saved = $student->calculatorResults()->where('calculator_type', 'admission')->sole();
        $this->assertSame([$law->id, 'actual', 'meets', 1], [$saved->target_major_id, $saved->input_mode, $saved->output_snapshot['status'], $saved->output_snapshot['rule_version']]);
        $this->assertEqualsCanonicalizing([$law->rule->id, KuRule::generalMinimum()->id], $saved->rules->pluck('id')->all());
        // Checking the same major again refreshes its row; another major adds one.
        $this->post('/calculator', $check);
        $this->assertSame(1, $student->calculatorResults()->count());
        $this->post('/calculator', ['major_id' => Major::where('slug', 'finance')->value('id')] + $check);
        $this->assertSame(2, $student->calculatorResults()->count());
        $this->get('/calculator/results')->assertOk()->assertSee('My eligibility results')->assertSee('Law')->assertSee('Finance')->assertDontSee('Out of date');

        // Without asking to save, a calculation is worked out and shown; it saves no result and leaves the saved scores alone.
        $this->post('/calculator', ['school_percentage' => 60, 'apt_english' => 10, 'save' => 0] + $check)->assertOk()
            ->assertSee('Save this result')->assertSee('Does not meet checked requirements')->assertDontSee('Discuss with Masari');
        $this->assertSame(2, $student->calculatorResults()->count());
        $this->assertSame('meets', $student->calculatorResults()->where('target_major_id', $law->id)->sole()->output_snapshot['status']);
        $this->assertSame([88.0, 80.0], [$student->fresh()->record->school_percentage, $student->fresh()->record->apt_english]);

        // An administrator's change is a new rule version; the old one is kept and the saved result is flagged.
        $first = $law->rule;
        $this->assertSame([1, 'approved', 'major'], [$first->version_number, $first->status, $first->scope]);
        $this->assertNotNull($first->sources->first()->public_url);
        $second = KuRule::publishForMajor($law, $first->academic_year, ['weights' => ['school' => 1.0], 'min_school' => 95.0], $first->source, User::where('role', 'admin')->first());
        $this->assertSame([2, 'superseded'], [$second->version_number, $first->fresh()->status]);
        $this->assertSame($second->id, $law->fresh()->rule->id);
        $this->assertSame($second->id, KuRule::publishForMajor($law, $first->academic_year, ['weights' => ['school' => 1.0], 'min_school' => 95.0], $first->source)->id);
        $this->get('/calculator/results/law')->assertOk()->assertSee('This result is out of date')->assertSee('Meets checked requirements');
        $this->get('/calculator/results')->assertOk()->assertSee('Out of date');
        // Checking again refreshes it under the new rule.
        $this->post('/calculator', $check)->assertRedirect('/calculator/results/law');
        $this->get('/calculator/results/law')->assertOk()->assertDontSee('This result is out of date')->assertSee('Does not meet checked requirements');
        // A result is also out of date once the student changes the scores it used.
        $student->saveScores(['school_percentage' => 97]);
        $this->get('/calculator/results/law')->assertOk()->assertSee('This result is out of date');

        // The student can delete one saved result or all of them; another student's are untouched.
        $other = User::where('email', 'student@masari.test')->firstOrFail();
        app(AdmissionEvaluator::class)->saveResult($other, app(AdmissionEvaluator::class)->inputsFor($other), $law);
        $this->get('/calculator/results/psychology')->assertRedirect('/calculator?major=psychology');
        $this->delete('/calculator/results/finance')->assertRedirect('/calculator/results');
        $this->assertSame(1, $student->calculatorResults()->count());
        $this->delete('/calculator/results')->assertRedirect('/calculator');
        $this->assertSame(0, $student->calculatorResults()->count());
        $this->assertSame(1, $other->calculatorResults()->count());
        $this->get('/calculator/results')->assertOk()->assertSee('No saved results yet');

        // An emptied score is removed, never kept as zero.
        $this->post('/calculator', ['apt_english' => ''] + $check);
        $this->assertNull($student->fresh()->record->apt_english);
        $this->assertSame(0, $student->aptitudeAttempts()->where('test_type', 'english')->count());
    }

    public function test_a_guest_can_use_the_calculator_and_nothing_is_saved(): void
    {
        $law = Major::where('slug', 'law')->firstOrFail();
        $before = [CalculatorResult::count(), AcademicResult::count(), AptitudeAttempt::count()];

        $this->get('/calculator')->assertOk()->assertSee('Calculate')->assertSee('GPA calculator')->assertDontSee('What-if calculator')->assertDontSee('My eligibility results');
        $this->post('/calculator', ['major_id' => $law->id, 'stage' => 'graduate', 'stream' => 'science', 'school_percentage' => 90])->assertOk()
            ->assertSee('Law')->assertSee('Log in to save results')->assertSee('Meets checked requirements')
            ->assertSee('Meeting the published conditions is not a guarantee of admission.')
            ->assertSee('Check another major')->assertDontSee('Discuss with Masari')->assertDontSee('Back to chat');
        $this->assertSame($before, [CalculatorResult::count(), AcademicResult::count(), AptitudeAttempt::count()]);
        $this->get('/calculator/results')->assertRedirect('/login');
        $this->get('/calculator/results/law')->assertRedirect('/login');
    }

    public function test_a_ku_student_works_out_saves_and_deletes_gpa_results(): void
    {
        $student = User::where('email', 'ku@masari.test')->firstOrFail();
        // A (4) x 3 + B (3) x 3 + C (2) x 4 = 29 points over 10 credit hours; the empty row is ignored.
        $courses = [['grade' => 'A', 'credits' => 3], ['grade' => 'B', 'credits' => 3], ['grade' => 'C', 'credits' => 4], ['grade' => '', 'credits' => '']];

        // The page is open to everyone; saving needs an account.
        $this->get('/calculator/gpa')->assertOk()->assertSee('GPA calculator')->assertSee('A- · 3.67')->assertSee('Log in to save results')->assertSee('Calculate')->assertDontSee('not an official KU transcript')->assertDontSee('Saved GPA results');
        $this->post('/calculator/gpa', ['courses' => $courses])->assertRedirect('/login');
        $this->assertSame(0, CalculatorResult::where('calculator_type', 'gpa')->count());

        $this->actingAs($student);
        $this->get('/profile')->assertOk()->assertSee('Saved GPA results')->assertDontSee('My eligibility results');

        // With the GPA so far (3.50 over 20 hours) the new cumulative GPA is (70 + 29) / 30.
        $this->post('/calculator/gpa', ['courses' => $courses, 'previous_gpa' => 3.5, 'previous_credits' => 20])->assertRedirect(route('calculator.gpa'));
        // After saving, the page still holds what was entered, so it can be changed and calculated again.
        $this->get('/calculator/gpa')->assertOk()->assertSee('\\u0022grade\\u0022:\\u0022C\\u0022,\\u0022credits\\u0022:\\u00224\\u0022', false)->assertSee("prevGpa: '3.5'", false);
        $first = $student->calculatorResults()->where('calculator_type', 'gpa')->sole();
        $this->assertEquals([2.9, 3.3, 10, 3], [$first->output_snapshot['semester'], $first->output_snapshot['cumulative'], $first->output_snapshot['credits'], $first->output_snapshot['courses']]);
        $this->assertNull($first->target_major_id);

        // Each save is its own calculation; without the earlier record there is no cumulative GPA.
        $this->post('/calculator/gpa', ['courses' => [['grade' => 'D+', 'credits' => 2]]])->assertRedirect();
        $this->assertSame(2, $student->calculatorResults()->where('calculator_type', 'gpa')->count());
        $second = $student->calculatorResults()->where('calculator_type', 'gpa')->latest('id')->first();
        $this->assertEquals([1.33, null], [$second->output_snapshot['semester'], $second->output_snapshot['cumulative']]);
        $this->get('/calculator/gpa')->assertOk()->assertSeeInOrder(['Saved GPA results', 'Semester GPA 1.33', 'Semester GPA 2.90', 'Cumulative GPA 3.30']);

        // What cannot be worked out is refused with a plain message, and nothing is saved.
        $this->post('/calculator/gpa', ['courses' => [['grade' => '', 'credits' => '']]])->assertSessionHasErrors(['courses' => 'Add at least one course with its grade and credit hours.']);
        $this->post('/calculator/gpa', ['courses' => [['grade' => 'Z', 'credits' => 3]]])->assertSessionHasErrors(['courses.0.grade' => 'Choose a grade for each course.']);
        $this->post('/calculator/gpa', ['courses' => [['grade' => 'A', 'credits' => 40]]])->assertSessionHasErrors(['courses.0.credits' => 'Enter the credit hours for each course, from 0.5 to 12.']);
        $this->post('/calculator/gpa', ['courses' => $courses, 'previous_gpa' => 3.5])->assertSessionHasErrors(['previous_credits' => 'Enter both your current GPA and your completed credit hours, or leave both empty.']);
        $this->post('/calculator/gpa', ['courses' => $courses, 'previous_gpa' => 4.5, 'previous_credits' => 20])->assertSessionHasErrors('previous_gpa');
        $this->assertSame(2, $student->calculatorResults()->count());

        // Another student cannot delete it; the owner can.
        $this->actingAs(User::where('email', 'graduate@masari.test')->firstOrFail())->delete("/calculator/gpa/{$first->id}")->assertNotFound();
        $this->assertNotNull($first->fresh());
        $this->actingAs($student)->delete("/calculator/gpa/{$first->id}")->assertRedirect(route('calculator.gpa').'#saved');
        $this->assertNull($first->fresh());
        $this->assertSame(1, $student->calculatorResults()->count());
    }

    public function test_the_admin_area_opens_without_a_log_in_while_the_admin_log_in_is_switched_off(): void
    {
        // By default a guest is sent to the administrator log-in page.
        $this->get('/admin')->assertRedirect('/admin/login');

        config(['masari.admin.open' => true]);
        $this->get('/admin')->assertOk()->assertSee(User::where('role', 'admin')->value('name'));
        $this->get('/admin/login')->assertRedirect('/admin');
        // Nothing is written to the session, so the visitor is still a guest on the student site.
        $this->get('/admin/majors')->assertOk()->assertSessionMissing(auth()->guard('web')->getName());
        auth()->forgetGuards();
        $this->get('/dashboard')->assertRedirect('/login');

        // A logged-in student can open it too.
        $this->actingAs($this->student())->get('/admin/majors')->assertOk();
    }

    public function test_admin_lists_filter_by_college_and_review_status(): void
    {
        $this->actingAs($this->admin());

        $science = College::where('name_en', 'College of Science')->firstOrFail();
        $this->get("/admin/majors?college={$science->id}")->assertOk()->assertSee('Computer Science')->assertDontSee('Accounting');
        // An unknown college or status is ignored and the whole list is shown.
        $this->get('/admin/majors?college=9999')->assertOk()->assertSee('Accounting');

        $this->get('/admin/updates?status=rejected')->assertOk()->assertSee('Course names for engineering majors')->assertDontSee('Career list refresh');
        $this->get('/admin/updates?status=nonsense')->assertOk()->assertSee('Career list refresh');

        $this->get('/admin/reports?status=reviewed')->assertOk()->assertSee('Masari cannot compare majors.')->assertDontSee('Data Analyst is linked to Law in Masari.');
        $this->get('/admin/reports?status=pending')->assertOk()->assertSee('Data Analyst is linked to Law in Masari.')->assertDontSee('Masari cannot compare majors.');

        $pending = MajorTagLink::where('review_status', 'pending')->with('major')->firstOrFail();
        $this->get('/admin/tags?status=pending')->assertOk()->assertSee($pending->major->name_en);
        $this->get('/admin/tags?status=rejected')->assertOk()->assertSee('Introduction to Law')->assertDontSee('Developmental Psychology');
    }

    public function test_the_ku_update_agent_queues_a_review_when_a_source_changes(): void
    {
        $this->actingAs($this->admin());
        $sources = KuSource::whereNotNull('public_url')->orderBy('id')->get();
        $this->get('/admin/updates')->assertOk()->assertSee('Run KU Update Agent')->assertSee($sources[0]->title)->assertSee('Not checked yet');

        // The first run only notes what each document looks like; one source cannot be reached.
        $content = 'first version';
        $down = $sources[1]->public_url;
        Http::fake(function ($request) use (&$content, $down) {
            return $request->url() === $down ? Http::response('', 500) : Http::response($content);
        });
        $this->post('/admin/updates/run')->assertRedirect('/admin/updates');
        $this->assertDatabaseMissing('data_updates', ['source' => 'KU Update Agent']);
        $this->assertFalse($sources[1]->fresh()->last_check_ok);
        $this->get('/admin/updates')->assertSee('1 source not reached');

        // A later run finds different content and puts it in the queue; nothing is published.
        $content = 'second version';
        $this->post('/admin/updates/run')->assertSessionHas('status');
        $this->assertSame($sources->count() - 1, DataUpdate::where('source', 'KU Update Agent')->where('status', 'pending')->count());
        $this->assertDatabaseHas('data_updates', ['title_en' => 'Source changed: '.$sources[0]->title, 'status' => 'pending']);
        $this->assertDatabaseMissing('data_updates', ['title_en' => 'Source changed: '.$sources[1]->title]);

        // Students cannot run it.
        $this->actingAs($this->student())->post('/admin/updates/run')->assertForbidden();
    }

    public function test_an_admin_edits_their_account_and_password_in_settings(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->get('/admin/settings')->assertOk()->assertSeeInOrder(['My account', 'Security', 'Two-factor authentication', 'Appearance']);

        $this->put('/admin/settings', ['first_name' => 'Dana', 'last_name' => 'Al-Sabah', 'email' => 'student@masari.test'])->assertSessionHasErrors('email');
        $this->put('/admin/settings', ['first_name' => 'Dana', 'last_name' => 'Al-Sabah', 'email' => 'Dana@Masari.test'])->assertSessionHasNoErrors();
        $this->assertSame(['Dana Al-Sabah', 'dana@masari.test', 'admin'], [$admin->fresh()->name, $admin->fresh()->email, $admin->fresh()->role]);

        $new = ['password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password'];
        $this->put('/admin/settings/password', ['current_password' => 'wrong-password'] + $new)->assertSessionHasErrors('current_password');
        $this->put('/admin/settings/password', ['current_password' => env('DEMO_ADMIN_PASSWORD')] + $new)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('a-new-long-password', $admin->fresh()->password));

        // A student cannot reach the admin settings.
        $this->actingAs($this->student())->get('/admin/settings')->assertForbidden();
    }

    public function test_two_factor_authentication_adds_a_second_step_to_the_admin_log_in(): void
    {
        $admin = $this->admin();
        $login = ['email' => 'admin@masari.test', 'password' => env('DEMO_ADMIN_PASSWORD')];

        // Set-up: a wrong code leaves it off; the right code turns it on and shows the recovery codes once.
        $this->actingAs($admin)->post('/admin/settings/two-factor')->assertRedirect();
        $secret = $admin->fresh()->two_factor_secret;
        $this->get('/admin/settings')->assertSee(substr($secret, 0, 4));
        $this->put('/admin/settings/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertNull($admin->fresh()->two_factor_confirmed_at);
        $this->put('/admin/settings/two-factor', ['code' => Totp::code($secret)])->assertSessionHas('recovery_codes');
        $codes = $admin->fresh()->two_factor_recovery_codes;
        $this->assertCount(8, $codes);
        $this->assertStringNotContainsString($secret, (string) $admin->fresh()->getRawOriginal('two_factor_secret'));

        // Log-in: the password alone no longer opens the admin area.
        $this->post('/logout');
        $this->get('/two-factor')->assertRedirect('/login');
        $this->post('/admin/login', $login)->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor', ['code' => Totp::code($secret)])->assertRedirect('/admin');
        $this->assertTrue(auth()->user()->isAdmin());

        // A recovery code works once.
        $this->post('/logout');
        $this->post('/login', $login)->assertRedirect('/two-factor');
        $this->post('/two-factor', ['code' => $codes[0]])->assertRedirect('/admin');
        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);
        $this->post('/logout');
        $this->post('/admin/login', $login);
        $this->post('/two-factor', ['code' => $codes[0]])->assertSessionHasErrors('code');

        // Turning it off needs the password.
        $this->actingAs($admin->fresh());
        $this->delete('/admin/settings/two-factor', ['two_factor_password' => 'wrong-password'])->assertSessionHasErrors('two_factor_password');
        $this->delete('/admin/settings/two-factor', ['two_factor_password' => $login['password']])->assertSessionHasNoErrors();
        $this->assertNull($admin->fresh()->two_factor_secret);
        $this->post('/logout');
        $this->post('/admin/login', $login)->assertRedirect('/admin');
    }

    public function test_theme_and_language_are_in_the_top_bar_for_guests_and_in_settings_once_logged_in(): void
    {
        foreach (['/', '/login', '/register', '/admin/login'] as $url) {
            $this->get($url)->assertOk()->assertSee('title="Theme"', false)->assertSee('/locale/ar');
        }

        $this->actingAs($this->student());
        $this->get('/dashboard')->assertOk()->assertDontSee('title="Theme"', false)->assertDontSee('/locale/ar')->assertSee('Log out');
        $this->get('/settings')->assertOk()->assertSee('Appearance')->assertSee('role="radiogroup"', false)->assertSee('/locale/ar');

        $this->actingAs($this->admin());
        $this->get('/admin')->assertOk()->assertDontSee('title="Theme"', false)->assertDontSee('/locale/ar')->assertSee('Log out');
        $this->get('/admin/settings')->assertOk()->assertSee('Appearance')->assertSee('role="radiogroup"', false)->assertSee('/locale/ar');
    }

    public function test_an_admin_manages_the_sources_the_update_agent_watches(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/updates')->assertOk()->assertSee('Manage sources');
        $this->get('/admin/sources')->assertOk()->assertSee(KuSource::first()->title);

        $source = ['title' => 'College of Science study plan', 'publisher' => 'Kuwait University'];
        $this->post('/admin/sources', $source + ['public_url' => 'ftp://example.test/plan.pdf'])->assertSessionHasErrors('public_url');
        $this->post('/admin/sources', $source + ['public_url' => 'https://example.test/plan.pdf'])->assertRedirect('/admin/sources');
        $added = KuSource::where('title', $source['title'])->firstOrFail();

        // Pointing a source at a new address forgets what was seen at the old one.
        $added->update(['last_checked_at' => now(), 'last_check_ok' => true, 'content_hash' => 'abc']);
        $this->put("/admin/sources/{$added->id}", $source + ['public_url' => 'https://example.test/plan-2027.pdf'])->assertRedirect('/admin/sources');
        $this->assertNull($added->fresh()->content_hash);

        $this->delete("/admin/sources/{$added->id}")->assertRedirect('/admin/sources');
        $this->assertNull($added->fresh());
        // A source an admission rule cites cannot be removed.
        $cited = KuSource::has('rules')->firstOrFail();
        $this->delete("/admin/sources/{$cited->id}")->assertStatus(409);
        $this->assertNotNull($cited->fresh());

        $this->actingAs($this->student())->get('/admin/sources')->assertForbidden();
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
