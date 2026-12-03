<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A link between a major and an activity tag, with the course that supports it. A link counts
     * in the ranking only once an administrator has approved it and its tag is active.
     */
    public function up(): void
    {
        Schema::create('major_tag_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('major_id')->constrained()->cascadeOnDelete();
            $table->foreignId('activity_tag_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('course_category', 20);         // required | elective
            $table->text('source');                         // where the course's place in the study plan comes from
            $table->string('status', 20)->default('pending');   // pending | approved | rejected
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_sample')->default(true);
            $table->timestamps();
            $table->unique(['major_id', 'activity_tag_id', 'course_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('major_tag_links');
    }
};
