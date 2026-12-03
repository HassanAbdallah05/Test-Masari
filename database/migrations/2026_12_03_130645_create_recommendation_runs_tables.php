<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A student's recommendations are kept as dated runs, with one row for each major in a run:
     * its rank, the reason it was suggested and the course evidence shown at the time.
     */
    public function up(): void
    {
        Schema::create('recommendation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('recommended_at');
        });

        Schema::create('recommendation_run_major', function (Blueprint $table) {
            $table->foreignId('recommendation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('major_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rank');
            $table->text('reason');
            $table->json('evidence_snapshot');
            $table->primary(['recommendation_run_id', 'major_id']);
        });

        $majors = DB::table('majors')->pluck('id')->all();
        foreach (DB::table('recommendations')->orderBy('id')->get() as $old) {
            $runId = DB::table('recommendation_runs')->insertGetId(['user_id' => $old->user_id, 'recommended_at' => $old->created_at ?? now()]);
            foreach (json_decode($old->items ?? '[]', true) ?: [] as $n => $item) {
                if (! in_array($item['major_id'] ?? null, $majors, true) || DB::table('recommendation_run_major')->where(['recommendation_run_id' => $runId, 'major_id' => $item['major_id']])->exists()) {
                    continue;
                }
                DB::table('recommendation_run_major')->insert([
                    'recommendation_run_id' => $runId, 'major_id' => $item['major_id'], 'rank' => $item['rank'] ?? $n + 1,
                    'reason' => 'Made with an earlier method.',
                    'evidence_snapshot' => json_encode(['evidence' => $item['evidence'] ?? []] + array_intersect_key($item, array_flip(['strong_required', 'possible_required', 'elective']))),
                ]);
            }
        }

        Schema::drop('recommendations');
    }

    public function down(): void
    {
        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('items');
            $table->json('inputs')->nullable();
            $table->string('basis', 30)->default('tags');
            $table->string('ranker', 60);
            $table->string('rule_cycle', 20)->nullable();
            $table->string('assessment_version', 40)->nullable();
            $table->boolean('is_demo')->default(true);
            $table->timestamps();
        });
        Schema::dropIfExists('recommendation_run_major');
        Schema::dropIfExists('recommendation_runs');
    }
};
