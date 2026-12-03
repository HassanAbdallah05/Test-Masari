<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The admission side takes the proposal's tables:
     *  - Academic_Result: one overall percentage per school grade level;
     *  - Aptitude_Attempt: every aptitude test attempt a student records;
     *  - KU_Rule and KU_Source, with their links to majors, colleges and sources: each rule is a
     *    version, so a saved result can name the exact rule it was checked against;
     *  - Calculator_Result: the latest saved result per student, major and check type.
     * Saved checks from before are not carried over: they had no rule version to point to, and the
     * grades they used are kept, so the student runs the check again.
     */
    public function up(): void
    {
        Schema::create('academic_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('grade_level');            // 10, 11 or 12
            $table->decimal('percentage', 5, 2);
            $table->unique(['user_id', 'grade_level']);
        });

        Schema::create('aptitude_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('test_type', 50);                       // english | math | chemistry | arabic
            $table->date('test_date')->nullable();                 // the site does not ask for the date yet
            $table->decimal('score', 5, 2);
        });

        Schema::create('ku_sources', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('publisher');
            $table->string('academic_year', 15)->nullable();
            $table->date('publication_date')->nullable();
            $table->text('public_url')->nullable();
        });

        Schema::create('ku_rules', function (Blueprint $table) {
            $table->id();
            $table->string('rule_key', 100);
            $table->string('rule_type', 30);                       // admission | grading | transfer
            $table->string('academic_year', 15);
            $table->unsignedInteger('version_number');
            $table->string('scope', 30);                           // ku | college | major
            $table->json('rule_definition');
            $table->string('status', 30);                          // pending | approved | superseded
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['rule_key', 'academic_year', 'version_number']);
        });

        Schema::create('ku_rule_major', function (Blueprint $table) {
            $table->foreignId('rule_id')->constrained('ku_rules')->cascadeOnDelete();
            $table->foreignId('major_id')->constrained()->cascadeOnDelete();
            $table->primary(['rule_id', 'major_id']);
        });

        Schema::create('ku_rule_college', function (Blueprint $table) {
            $table->foreignId('rule_id')->constrained('ku_rules')->cascadeOnDelete();
            $table->foreignId('college_id')->constrained()->cascadeOnDelete();
            $table->primary(['rule_id', 'college_id']);
        });

        Schema::create('ku_rule_source', function (Blueprint $table) {
            $table->foreignId('rule_id')->constrained('ku_rules')->cascadeOnDelete();
            $table->foreignId('source_id')->constrained('ku_sources')->cascadeOnDelete();
            $table->string('page_or_section', 100)->nullable();
            $table->primary(['rule_id', 'source_id']);
        });

        Schema::create('calculator_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_major_id')->nullable()->constrained('majors')->cascadeOnDelete();
            $table->string('calculator_type', 30);                 // admission | transfer | gpa
            $table->string('input_mode', 20);                      // actual | hypothetical
            $table->json('input_snapshot');
            $table->json('output_snapshot');
            $table->timestamp('saved_at');
            $table->unique(['user_id', 'target_major_id', 'calculator_type']);
        });

        Schema::create('calculator_result_ku_rule', function (Blueprint $table) {
            $table->foreignId('calculator_result_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_id')->constrained('ku_rules')->cascadeOnDelete();
            $table->primary(['calculator_result_id', 'rule_id']);
        });

        $this->carryOverGrades();
        $this->carryOverRules();

        Schema::drop('admission_results');
        Schema::drop('admission_rules');
        Schema::drop('academic_records');
    }

    /** Each student's saved percentage and aptitude scores. */
    private function carryOverGrades(): void
    {
        $levels = ['grade10' => 10, 'grade11' => 11];
        foreach (DB::table('academic_records')->orderBy('id')->get() as $record) {
            if ($record->school_percentage !== null) {
                $stage = DB::table('users')->where('id', $record->user_id)->value('education_stage');
                DB::table('academic_results')->insert(['user_id' => $record->user_id, 'grade_level' => $levels[$stage] ?? 12, 'percentage' => $record->school_percentage]);
            }
            foreach (['english', 'math', 'chemistry', 'arabic'] as $test) {
                if ($record->{'apt_'.$test} !== null) {
                    DB::table('aptitude_attempts')->insert(['user_id' => $record->user_id, 'test_type' => $test, 'score' => $record->{'apt_'.$test}]);
                }
            }
        }
    }

    /** Each major's published rule becomes version 1 of a KU rule, linked to the major and to its source. */
    private function carryOverRules(): void
    {
        foreach (DB::table('admission_rules')->orderBy('id')->get() as $rule) {
            $ruleId = DB::table('ku_rules')->insertGetId([
                'rule_key' => 'admission.major.'.$rule->major_id, 'rule_type' => 'admission', 'academic_year' => $rule->cycle,
                'version_number' => 1 + DB::table('ku_rules')->where('rule_key', 'admission.major.'.$rule->major_id)->where('academic_year', $rule->cycle)->count(),
                'scope' => 'major',
                'rule_definition' => json_encode([
                    'weights' => json_decode($rule->weights, true), 'min_school' => $rule->min_school === null ? null : (float) $rule->min_school,
                    'min_tests' => json_decode($rule->min_tests ?? 'null', true), 'placement_tests' => json_decode($rule->placement_tests ?? 'null', true),
                    'notes_en' => $rule->notes_en, 'notes_ar' => $rule->notes_ar, 'is_demo' => (bool) $rule->is_demo,
                ]),
                'status' => $rule->is_published ? 'approved' : 'pending',
                'approved_at' => $rule->is_published ? ($rule->verified_at ?? $rule->updated_at) : null,
            ]);
            DB::table('ku_rule_major')->insert(['rule_id' => $ruleId, 'major_id' => $rule->major_id]);
            if (filled($rule->source)) {
                $isUrl = str_starts_with($rule->source, 'http');
                $match = $isUrl ? ['public_url' => $rule->source] : ['title' => $rule->source];
                $sourceId = DB::table('ku_sources')->where($match)->value('id')
                    ?? DB::table('ku_sources')->insertGetId(['title' => $isUrl ? 'Kuwait University admission rules' : $rule->source, 'publisher' => 'Kuwait University', 'academic_year' => $rule->cycle] + ($isUrl ? $match : []));
                DB::table('ku_rule_source')->insert(['rule_id' => $ruleId, 'source_id' => $sourceId]);
            }
        }
    }

    public function down(): void
    {
        foreach (['calculator_result_ku_rule', 'calculator_results', 'ku_rule_source', 'ku_rule_college', 'ku_rule_major', 'ku_rules', 'ku_sources', 'aptitude_attempts', 'academic_results'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
