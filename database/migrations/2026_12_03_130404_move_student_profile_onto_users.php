<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The proposal keeps a student's stage, stream, gender and enrolled major on the User table, and
     * each interest, favourite subject, preference and goal as its own Student_Profile_Item row.
     * This moves what the student_profiles table held into those two places and removes it.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('education_stage', 30)->nullable();     // grade10 | grade11 | grade12 | graduate | ku
            $table->string('actual_stream', 30)->nullable();       // science | arts
            $table->string('preferred_stream', 30)->nullable();
            $table->string('gender', 30)->nullable();
            $table->foreignId('enrolled_major_id')->nullable()->constrained('majors')->nullOnDelete();
            $table->timestamp('onboarded_at')->nullable();         // when the student finished the first-time set-up
        });

        Schema::create('student_profile_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30);                        // interest | subject | preference | goal
            $table->string('option_code', 50)->nullable();         // a predefined option, when one was picked
            $table->text('custom_text')->nullable();               // the student's own wording
            $table->boolean('is_confirmed')->default(false);       // false while an inferred item waits for the student
            $table->string('interest_strength', 20)->nullable();   // strong | possible
            $table->string('interest_stance', 20)->nullable();     // like | avoid
            $table->foreignId('tag_id')->nullable()->constrained('activity_tags')->nullOnDelete();
            $table->timestamps();
        });

        foreach (DB::table('student_profiles')->orderBy('id')->get() as $profile) {
            DB::table('users')->where('id', $profile->user_id)->update([
                'education_stage' => $profile->stage, 'actual_stream' => $profile->stream,
                'enrolled_major_id' => DB::table('majors')->where('id', $profile->current_major_id)->exists() ? $profile->current_major_id : null,
                'onboarded_at' => $profile->onboarded_at,
            ]);
            $items = [];
            foreach (json_decode($profile->favorite_subjects ?? '[]', true) ?: [] as $subject) {
                $items[] = ['category' => 'subject', 'option_code' => $subject, 'custom_text' => null];
            }
            foreach (json_decode($profile->interests ?? '[]', true) ?: [] as $interest) {
                $items[] = ['category' => 'interest', 'option_code' => $interest, 'custom_text' => null];
            }
            if (filled($profile->career_preferences)) {
                $items[] = ['category' => 'goal', 'option_code' => null, 'custom_text' => $profile->career_preferences];
            }
            foreach ($items as $item) {
                DB::table('student_profile_items')->insert($item + ['user_id' => $profile->user_id, 'is_confirmed' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        Schema::drop('student_profiles');
    }

    public function down(): void
    {
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('stage', 20)->nullable();
            $table->unsignedBigInteger('current_major_id')->nullable();
            $table->string('stream', 20)->nullable();
            $table->json('favorite_subjects')->nullable();
            $table->json('interests')->nullable();
            $table->string('career_preferences', 500)->nullable();
            $table->timestamp('onboarded_at')->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('student_profile_items');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('enrolled_major_id');
            $table->dropColumn(['education_stage', 'actual_stream', 'preferred_stream', 'gender', 'onboarded_at']);
        });
    }
};
