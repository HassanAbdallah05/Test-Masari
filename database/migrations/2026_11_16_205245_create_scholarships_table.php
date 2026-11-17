<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scholarships', function (Blueprint $t) {
            $t->id();
            $t->string('title_en');
            $t->string('title_ar');
            $t->string('provider_en')->nullable();
            $t->string('provider_ar')->nullable();
            $t->text('summary_en')->nullable();
            $t->text('summary_ar')->nullable();
            $t->json('eligibility_en')->nullable();    // who can apply, one condition per entry
            $t->json('eligibility_ar')->nullable();
            $t->json('stages')->nullable();            // academic stages it is open to; empty means any stage
            $t->date('deadline')->nullable();
            $t->string('url')->nullable();             // the provider's official page
            $t->boolean('is_sample')->default(true);   // true until an admin verifies it against the official page
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scholarships');
    }
};
