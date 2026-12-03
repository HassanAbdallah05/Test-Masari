<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two linking tables take the names the proposal gives them.
     */
    public function up(): void
    {
        Schema::rename('saved_majors', 'favorite_majors');
        Schema::rename('career_major', 'major_career');
    }

    public function down(): void
    {
        Schema::rename('favorite_majors', 'saved_majors');
        Schema::rename('major_career', 'career_major');
    }
};
