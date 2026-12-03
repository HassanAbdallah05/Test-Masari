<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The shared vocabulary of topics, skills and activities used to match students with majors.
     */
    public function up(): void
    {
        Schema::create('activity_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 100);
            $table->string('name_ar', 100)->nullable();
            $table->json('keywords')->nullable();          // words in English and Arabic that point to this tag
            $table->string('status', 20)->default('pending');   // pending | active | retired
            $table->text('added_reason');
            $table->text('retired_reason')->nullable();
            $table->boolean('is_sample')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_tags');
    }
};
