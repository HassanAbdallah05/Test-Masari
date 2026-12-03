<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Answers to the optional interest questionnaire, one row per question, so a student can stop
     * and carry on later. The six interest scores are worked out from these rows when needed.
     */
    public function up(): void
    {
        Schema::create('student_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('item_id', 50);
            $table->unsignedTinyInteger('response_value');
            $table->unique(['user_id', 'item_id']);
        });

        // Each student's most recent set of answers is carried over.
        foreach (DB::table('questionnaire_results')->orderBy('id')->get() as $result) {
            foreach (json_decode($result->answers ?? '[]', true) ?: [] as $item => $value) {
                DB::table('student_answers')->updateOrInsert(['user_id' => $result->user_id, 'item_id' => (string) $item], ['response_value' => (int) $value]);
            }
        }

        Schema::drop('questionnaire_results');
    }

    public function down(): void
    {
        Schema::create('questionnaire_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('answers');
            $table->json('scores');
            $table->string('version', 40)->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('student_answers');
    }
};
