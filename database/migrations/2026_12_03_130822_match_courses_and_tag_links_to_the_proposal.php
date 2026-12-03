<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Courses, study plans and major-tag links take the shape the proposal gives them:
     *  - a Course stands on its own, with a code, credit hours and descriptions;
     *  - Major_Course places a course in a major's study plan as required or elective;
     *  - Major_Activity_Tag links a major to a tag once per catalogue version, and keeps the
     *    supporting course evidence with the approval details.
     * Codes and credit hours of the sample courses are placeholders, not Kuwait University values.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('course_code', 30)->default('');
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->unsignedTinyInteger('credit_hours')->default(3);
            $table->text('learning_outcomes_ar')->nullable();
            $table->text('learning_outcomes_en')->nullable();
        });

        Schema::create('major_course', function (Blueprint $table) {
            $table->foreignId('major_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('plan_version', 30);
            $table->string('course_category', 20);         // required | elective
            $table->text('source_reference');
            $table->primary(['major_id', 'course_id', 'plan_version']);
        });

        foreach (DB::table('courses')->orderBy('id')->get() as $course) {
            DB::table('courses')->where('id', $course->id)->update(['course_code' => sprintf('SAMPLE-%03d', $course->id), 'name_ar' => $course->name_ar ?: $course->name_en]);
            DB::table('major_course')->insert([
                'major_id' => $course->major_id, 'course_id' => $course->id, 'plan_version' => 'sample-1',
                'course_category' => 'required', 'source_reference' => 'Sample record. Not taken from a Kuwait University study plan.',
            ]);
        }

        Schema::create('major_activity_tag', function (Blueprint $table) {
            $table->foreignId('major_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('activity_tags')->cascadeOnDelete();
            $table->unsignedInteger('catalog_version')->default(1);
            $table->string('review_status', 30)->default('pending');   // pending | approved | rejected
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('supporting_course_evidence');
            $table->primary(['major_id', 'tag_id', 'catalog_version']);
        });

        // One link per major and tag; every course that supported it goes into the evidence.
        $links = DB::table('major_tag_links')->orderBy('id')->get()->groupBy(fn ($l) => $l->major_id.'-'.$l->activity_tag_id);
        foreach ($links as $group) {
            $first = $group->first();
            $evidence = $group->map(function ($link) {
                $course = DB::table('courses')->where('id', $link->course_id)->first();

                return ['course_id' => $link->course_id, 'course_code' => $course->course_code, 'name_en' => $course->name_en, 'name_ar' => $course->name_ar,
                    'category' => $link->course_category, 'source' => $link->source, 'is_sample' => (bool) $link->is_sample];
            })->values()->all();
            DB::table('major_activity_tag')->insert([
                'major_id' => $first->major_id, 'tag_id' => $first->activity_tag_id, 'catalog_version' => 1,
                'review_status' => $group->contains('status', 'approved') ? 'approved' : $first->status,
                'approved_at' => $first->approved_at, 'approved_by_user_id' => $first->approved_by, 'supporting_course_evidence' => json_encode($evidence),
            ]);
        }
        Schema::drop('major_tag_links');

        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('major_id');
        });
        Schema::table('activity_tags', function (Blueprint $table) {
            $table->renameColumn('name_en', 'tag_name');
        });
    }

    public function down(): void
    {
        Schema::table('activity_tags', function (Blueprint $table) {
            $table->renameColumn('tag_name', 'name_en');
        });
        Schema::dropIfExists('major_activity_tag');
        Schema::dropIfExists('major_course');
    }
};
