<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('stage', 20)->nullable();       // grade10 | grade11 | grade12 | graduate | ku
            $t->unsignedBigInteger('current_major_id')->nullable();   // enrolled major, current KU students only
            $t->string('stream', 20)->nullable();      // science | arts
            $t->json('favorite_subjects')->nullable();
            $t->json('interests')->nullable();
            $t->string('career_preferences', 500)->nullable();
            $t->timestamp('onboarded_at')->nullable();
            $t->timestamps();
        });

        // Grades and aptitude scores live apart from the profile so each update is dated.
        Schema::create('academic_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('school_percentage', 5, 2)->nullable();
            $t->decimal('apt_english', 5, 2)->nullable();
            $t->decimal('apt_math', 5, 2)->nullable();
            $t->decimal('apt_chemistry', 5, 2)->nullable();
            $t->decimal('apt_arabic', 5, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('colleges', function (Blueprint $t) {
            $t->id();
            $t->string('name_en');
            $t->string('name_ar');
            $t->text('description_en')->nullable();
            $t->text('description_ar')->nullable();
            $t->timestamps();
        });

        Schema::create('majors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('college_id')->constrained()->cascadeOnDelete();
            $t->string('slug')->unique();
            $t->string('name_en');
            $t->string('name_ar');
            $t->string('field_en')->nullable();
            $t->string('field_ar')->nullable();
            $t->text('summary_en')->nullable();
            $t->text('summary_ar')->nullable();
            $t->text('overview_en')->nullable();
            $t->text('overview_ar')->nullable();
            $t->text('transfer_en')->nullable();        // published KU transfer requirements, shown to everyone
            $t->text('transfer_ar')->nullable();
            $t->string('transfer_source')->nullable();
            $t->json('related_subjects')->nullable();   // school subjects this major builds on
            $t->json('related_interests')->nullable();  // interest areas this major belongs to
            $t->boolean('is_sample')->default(true);   // true until an administrator verifies the record
            $t->timestamps();
        });

        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('major_id')->constrained()->cascadeOnDelete();
            $t->string('name_en');
            $t->string('name_ar')->nullable();
        });

        Schema::create('skills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('major_id')->constrained()->cascadeOnDelete();
            $t->string('name_en');
            $t->string('name_ar')->nullable();
        });

        Schema::create('careers', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('title_en');
            $t->string('title_ar');
            $t->string('category_en')->nullable();
            $t->string('category_ar')->nullable();
            $t->text('overview_en')->nullable();
            $t->text('overview_ar')->nullable();
            $t->json('responsibilities_en')->nullable();
            $t->json('responsibilities_ar')->nullable();
            $t->json('skills_en')->nullable();
            $t->json('skills_ar')->nullable();
            $t->timestamps();
        });

        // Many-to-many: one major leads to several careers, one career is reached from several majors.
        Schema::create('career_major', function (Blueprint $t) {
            $t->foreignId('career_id')->constrained()->cascadeOnDelete();
            $t->foreignId('major_id')->constrained()->cascadeOnDelete();
            $t->primary(['career_id', 'major_id']);
        });

        Schema::create('admission_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('major_id')->constrained()->cascadeOnDelete();
            $t->string('cycle', 20);                   // admission year the rule applies to
            $t->json('weights');                       // equivalent average, e.g. {"school":0.65,"english":0.15,"math":0.2}
            $t->decimal('min_school', 5, 2)->nullable();   // college minimum for the high-school percentage
            $t->json('min_tests')->nullable();         // minimum aptitude scores, e.g. {"english":40}
            $t->json('placement_tests')->nullable();   // tests used for placement only, not in the average
            $t->string('notes_en', 500)->nullable();
            $t->string('notes_ar', 500)->nullable();
            $t->string('source')->nullable();
            $t->date('verified_at')->nullable();
            $t->boolean('is_demo')->default(true);     // demonstration rule, not official KU criteria
            $t->boolean('is_published')->default(true);
            $t->timestamps();
        });

        Schema::create('saved_majors', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('major_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->primary(['user_id', 'major_id']);
        });

        Schema::create('admission_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('inputs');                        // snapshot of what the student entered
            $t->json('summary');                       // counts per status at calculation time
            $t->timestamps();
        });

        Schema::create('questionnaire_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('answers');
            $t->json('scores');                        // {"R":..,"I":..,"A":..,"S":..,"E":..,"C":..}
            $t->string('version', 40);
            $t->timestamps();
        });

        Schema::create('riasec_mappings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('major_id')->unique()->constrained()->cascadeOnDelete();
            foreach (['r', 'i', 'a', 's', 'e', 'c'] as $d) {
                $t->unsignedTinyInteger($d)->default(0);   // weight 0-100
            }
            $t->string('status', 20)->default('pending');  // pending | approved | rejected
            $t->text('evidence_en')->nullable();
            $t->text('evidence_ar')->nullable();
            $t->string('generated_by')->nullable();        // model that proposed the mapping
            $t->timestamp('regeneration_requested_at')->nullable();   // admin asked for a new proposal; the approved one stays active meanwhile
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::create('recommendations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('items');                         // ordered [{major_id, rank, shared:[dims], reasons:{...}}]
            $t->json('inputs')->nullable();            // Quick Discovery answers the list was built from
            $t->string('basis', 30)->default('interest_eligibility');   // or 'interest' for Grade 10 and 11
            $t->string('ranker', 60);                  // model or ranker version used
            $t->string('rule_cycle', 20)->nullable();
            $t->string('assessment_version', 40)->nullable();
            $t->boolean('is_demo')->default(true);
            $t->timestamps();
        });

        Schema::create('data_updates', function (Blueprint $t) {
            $t->id();
            $t->string('title_en');
            $t->string('title_ar');
            $t->string('source');
            $t->string('file_ref')->nullable();
            $t->json('changes');                       // [{entity, field, old, new}]
            $t->string('status', 20)->default('pending');  // pending | approved | rejected
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['data_updates', 'recommendations', 'riasec_mappings', 'questionnaire_results', 'admission_results',
            'saved_majors', 'admission_rules', 'career_major', 'careers', 'skills', 'courses', 'majors', 'colleges',
            'academic_records', 'student_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
