<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Khaled's schema gives each major a review status and a discontinued flag. Students see only
     * approved majors that Kuwait University still offers; the majors already here are approved.
     */
    public function up(): void
    {
        Schema::table('majors', function (Blueprint $table) {
            $table->string('review_status', 30)->default('approved')->after('college_id');
            $table->boolean('is_discontinued')->default(false)->after('review_status');
        });
    }

    public function down(): void
    {
        Schema::table('majors', function (Blueprint $table) {
            $table->dropColumn(['review_status', 'is_discontinued']);
        });
    }
};
